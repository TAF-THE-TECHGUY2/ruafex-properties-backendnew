<?php

namespace App\Http\Controllers\Leasing;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Support\LeasingWorkflowMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationController extends Controller
{
    public function __construct(
        private readonly LeasingWorkflowMailer $workflowMailer,
    ) {}

    public function index(Request $request): Response
    {
        $statusValues = $this->statusValues();

        $filters = $request->validate([
            'status' => ['nullable', Rule::in($statusValues)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $applications = Application::query()
            ->with([
                'property:id,name,city,province',
                'unit:id,property_id,code,name,status,monthly_rent,reserved_application_id',
                'assignedAgent:id,name',
            ])
            ->withCount('documents')
            ->when(
                filled($filters['status'] ?? null),
                fn ($query) => $query->where('status', $filters['status'])
            )
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters) {
                $search = trim((string) $filters['search']);

                $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('reference', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Application $application) => $this->serializeApplication($application));

        return Inertia::render('leasing/applications/index', [
            'filters' => [
                'status' => $filters['status'] ?? null,
                'search' => $filters['search'] ?? '',
            ],
            'statusOptions' => Application::statusOptions(),
            'applications' => $applications,
            'summary' => [
                'submitted' => Application::query()->where('status', Application::STATUS_SUBMITTED)->count(),
                'docsRequired' => Application::query()->where('status', Application::STATUS_DOCS_REQUIRED)->count(),
                'underReview' => Application::query()->where('status', Application::STATUS_UNDER_REVIEW)->count(),
                'approved' => Application::query()->where('status', Application::STATUS_APPROVED)->count(),
            ],
        ]);
    }

    public function show(Application $application): Response
    {
        $application->load([
            'property:id,name,slug,city,province,suburb,address_line_1',
            'unit:id,property_id,code,name,status,monthly_rent,deposit_amount,reserved_application_id,available_from',
            'assignedAgent:id,name',
            'reviewer:id,name',
            'approver:id,name',
            'documents:id,application_id,document_type,label,verification_status,original_name,expires_at,verified_at,verified_by',
            'documents.verifiedBy:id,name',
            'lease:id,application_id,status',
            'lease.tenancy:id,lease_id,status',
        ]);

        $units = Unit::query()
            ->where('property_id', $application->property_id)
            ->orderBy('code')
            ->get()
            ->map(fn (Unit $unit) => $this->serializeUnit($unit, $application->id))
            ->values();

        return Inertia::render('leasing/applications/show', [
            'application' => [
                ...$this->serializeApplication($application),
                'message' => $application->message,
                'internalNotes' => $application->internal_notes,
                'assignedAgent' => $application->assignedAgent?->only(['id', 'name']),
                'reviewer' => $application->reviewer?->only(['id', 'name']),
                'approver' => $application->approver?->only(['id', 'name']),
                'documents' => $application->documents->map(function ($document) {
                    return [
                        'id' => $document->id,
                        'type' => $document->document_type,
                        'label' => $document->label,
                        'fileName' => $document->original_name,
                        'filePath' => $document->file_path,
                        'fileUrl' => $this->fileUrl($document->file_path),
                        'verificationStatus' => $document->verification_status,
                        'expiresAt' => optional($document->expires_at)->toDateString(),
                        'verifiedAt' => optional($document->verified_at)->toDateTimeString(),
                        'verifiedByName' => $document->verifiedBy?->name,
                    ];
                })->values(),
                'documentSummary' => [
                    'total' => $application->documents->count(),
                    'verified' => $application->documents->where('verification_status', ApplicationDocument::STATUS_VERIFIED)->count(),
                    'needsUpdate' => $application->documents->where('verification_status', ApplicationDocument::STATUS_NEEDS_UPDATE)->count(),
                    'pending' => $application->documents->where('verification_status', ApplicationDocument::STATUS_PENDING)->count(),
                ],
                'leaseWorkspace' => $application->lease && $application->lease->tenancy
                    ? [
                        'href' => "/leasing/tenancies/{$application->lease->tenancy->id}",
                        'leaseStatus' => $application->lease->status,
                        'tenancyStatus' => $application->lease->tenancy->status,
                    ]
                    : null,
            ],
            'unitOptions' => $units,
            'statusOptions' => [
                ['value' => Application::STATUS_SUBMITTED, 'label' => 'Submitted'],
                ['value' => Application::STATUS_DOCS_REQUIRED, 'label' => 'Docs Required'],
                ['value' => Application::STATUS_UNDER_REVIEW, 'label' => 'Under Review'],
            ],
        ]);
    }

    public function update(Request $request, Application $application): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([
                Application::STATUS_SUBMITTED,
                Application::STATUS_DOCS_REQUIRED,
                Application::STATUS_UNDER_REVIEW,
            ])],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if (in_array($application->status, [
            Application::STATUS_APPROVED,
            Application::STATUS_LEASE_PENDING,
            Application::STATUS_READY_FOR_MOVE_IN,
            Application::STATUS_DECLINED,
            Application::STATUS_CONVERTED,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'Finalized applications can no longer be moved back into the review queue.',
            ]);
        }

        $application->forceFill([
            'status' => $validated['status'],
            'internal_notes' => $this->nullableString($validated['internal_notes'] ?? null),
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
        ])->save();

        return to_route('leasing.applications.show', $application)->with('toast', [
            'type' => 'success',
            'message' => 'Application review details updated.',
        ]);
    }

    public function reserveUnit(Request $request, Application $application): RedirectResponse
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
        ]);

        DB::transaction(function () use ($application, $validated, $request) {
            $application = Application::query()->lockForUpdate()->findOrFail($application->id);

            if (in_array($application->status, [
                Application::STATUS_DECLINED,
                Application::STATUS_APPROVED,
                Application::STATUS_CONVERTED,
            ], true)) {
                throw ValidationException::withMessages([
                    'unit_id' => 'Only active applications can reserve a unit.',
                ]);
            }

            $unit = Unit::query()->lockForUpdate()->findOrFail($validated['unit_id']);

            if ($unit->property_id !== $application->property_id) {
                throw ValidationException::withMessages([
                    'unit_id' => 'Choose a unit from the same property as the application.',
                ]);
            }

            $unitHeldByApplication = $unit->status === Unit::STATUS_RESERVED
                && (int) $unit->reserved_application_id === (int) $application->id;

            if ($unit->status !== Unit::STATUS_VACANT && ! $unitHeldByApplication) {
                throw ValidationException::withMessages([
                    'unit_id' => 'That unit is not available to reserve.',
                ]);
            }

            $this->releaseApplicationReservation($application->id);

            $unit->forceFill([
                'status' => Unit::STATUS_RESERVED,
                'reserved_application_id' => $application->id,
            ])->save();

            $application->forceFill([
                'unit_id' => $unit->id,
                'status' => in_array($application->status, [
                    Application::STATUS_SUBMITTED,
                    Application::STATUS_DOCS_REQUIRED,
                ], true)
                    ? Application::STATUS_UNDER_REVIEW
                    : $application->status,
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
            ])->save();
        });

        return to_route('leasing.applications.show', $application)->with('toast', [
            'type' => 'success',
            'message' => 'Unit reserved and the application moved into review.',
        ]);
    }

    public function approve(Request $request, Application $application): RedirectResponse
    {
        DB::transaction(function () use ($application, $request) {
            $application = Application::query()->lockForUpdate()->findOrFail($application->id);
            $documents = $application->documents()->lockForUpdate()->get();

            if ($application->status === Application::STATUS_DECLINED || $application->status === Application::STATUS_CONVERTED) {
                throw ValidationException::withMessages([
                    'application' => 'This application can no longer be approved.',
                ]);
            }

            if (! $application->unit_id) {
                throw ValidationException::withMessages([
                    'application' => 'Reserve a unit before approving this application.',
                ]);
            }

            if (
                $documents->isNotEmpty()
                && $documents->contains(
                    fn (ApplicationDocument $document) => $document->verification_status !== ApplicationDocument::STATUS_VERIFIED
                )
            ) {
                throw ValidationException::withMessages([
                    'application' => 'Resolve document verification before approving the application.',
                ]);
            }

            $unit = Unit::query()->lockForUpdate()->findOrFail($application->unit_id);

            if ((int) $unit->reserved_application_id !== (int) $application->id || $unit->status !== Unit::STATUS_RESERVED) {
                throw ValidationException::withMessages([
                    'application' => 'The selected unit must be reserved for this application before approval.',
                ]);
            }

            $application->forceFill([
                'status' => Application::STATUS_APPROVED,
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
                'approved_by' => $request->user()?->id,
                'approved_at' => now(),
                'declined_at' => null,
                'decline_reason' => null,
            ])->save();

            $lease = Lease::query()->updateOrCreate([
                'application_id' => $application->id,
            ], [
                'property_id' => $application->property_id,
                'unit_id' => $unit->id,
                'resident_name' => $application->full_name,
                'resident_email' => $application->email,
                'resident_phone' => $application->phone,
                'status' => Lease::STATUS_DRAFT,
                'rent_amount' => $unit->monthly_rent,
                'deposit_amount' => $unit->deposit_amount,
                'starts_on' => $application->desired_move_in_date ?? now()->addDays(14)->toDateString(),
            ]);

            Tenancy::query()->updateOrCreate([
                'lease_id' => $lease->id,
            ], [
                'property_id' => $application->property_id,
                'unit_id' => $unit->id,
                'resident_name' => $application->full_name,
                'resident_email' => $application->email,
                'resident_phone' => $application->phone,
                'status' => Tenancy::STATUS_UPCOMING,
                'move_in_date' => $application->desired_move_in_date ?? now()->addDays(14)->toDateString(),
                'monthly_rent' => $unit->monthly_rent,
                'deposit_held' => $unit->deposit_amount,
                'balance' => 0,
            ]);

            $unit->forceFill([
                'status' => Unit::STATUS_RESERVED,
                'reserved_application_id' => null,
            ])->save();
        });

        $application->refresh();

        $this->workflowMailer->sendApplicationApproved($application);

        return to_route('leasing.applications.show', $application)->with('toast', [
            'type' => 'success',
            'message' => 'Application approved and a draft lease package has been created.',
        ]);
    }

    public function decline(Request $request, Application $application): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($application, $request, $validated) {
            $application = Application::query()->lockForUpdate()->findOrFail($application->id);

            if ($application->status === Application::STATUS_APPROVED || $application->status === Application::STATUS_CONVERTED) {
                throw ValidationException::withMessages([
                    'reason' => 'Approved applications should be handled through lease or tenancy actions instead.',
                ]);
            }

            $this->releaseApplicationReservation($application->id);

            $application->forceFill([
                'unit_id' => null,
                'status' => Application::STATUS_DECLINED,
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
                'approved_by' => null,
                'approved_at' => null,
                'declined_at' => now(),
                'decline_reason' => $validated['reason'] ?? null,
            ])->save();
        });

        $application->refresh();

        $this->workflowMailer->sendApplicationDeclined($application);

        return to_route('leasing.applications.show', $application)->with('toast', [
            'type' => 'warning',
            'message' => 'Application declined and any held unit was released.',
        ]);
    }

    public function verifyDocument(Request $request, Application $application, ApplicationDocument $document): RedirectResponse
    {
        return $this->updateDocumentStatus(
            $request,
            $application,
            $document,
            ApplicationDocument::STATUS_VERIFIED,
            'Document verified.',
        );
    }

    public function requestDocumentUpdate(Request $request, Application $application, ApplicationDocument $document): RedirectResponse
    {
        $response = $this->updateDocumentStatus(
            $request,
            $application,
            $document,
            ApplicationDocument::STATUS_NEEDS_UPDATE,
            'Document flagged for update and the application moved back to docs required.',
        );

        $application->refresh();
        $document->refresh();

        $this->workflowMailer->sendDocumentUpdateRequested($application, $document);

        return $response;
    }

    public function resetDocumentVerification(Request $request, Application $application, ApplicationDocument $document): RedirectResponse
    {
        return $this->updateDocumentStatus(
            $request,
            $application,
            $document,
            ApplicationDocument::STATUS_PENDING,
            'Document returned to pending review.',
        );
    }

    /**
     * @return list<string>
     */
    private function statusValues(): array
    {
        return array_column(Application::statusOptions(), 'value');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeApplication(Application $application): array
    {
        return [
            'id' => $application->id,
            'reference' => $application->reference,
            'status' => $application->status,
            'statusLabel' => $this->statusLabel($application->status),
            'fullName' => $application->full_name,
            'email' => $application->email,
            'phone' => $application->phone,
            'source' => $application->source,
            'desiredMoveInDate' => optional($application->desired_move_in_date)->toDateString(),
            'reviewedAt' => optional($application->reviewed_at)->toDateTimeString(),
            'approvedAt' => optional($application->approved_at)->toDateTimeString(),
            'declinedAt' => optional($application->declined_at)->toDateTimeString(),
            'declineReason' => $application->decline_reason,
            'documentsCount' => $application->documents_count ?? $application->documents->count(),
            'property' => $application->property
                ? [
                    'id' => $application->property->id,
                    'name' => $application->property->name,
                    'city' => $application->property->city,
                    'province' => $application->property->province,
                    'suburb' => $application->property->suburb ?? null,
                    'addressLine1' => $application->property->address_line_1 ?? null,
                    'slug' => $application->property->slug ?? null,
                ]
                : null,
            'unit' => $application->unit
                ? $this->serializeUnit($application->unit, $application->id)
                : null,
            'assignedAgent' => $application->assignedAgent
                ? $application->assignedAgent->only(['id', 'name'])
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUnit(Unit $unit, ?int $applicationId = null): array
    {
        $reservedByCurrentApplication = $applicationId !== null
            && (int) $unit->reserved_application_id === $applicationId;

        return [
            'id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'status' => $unit->status,
            'monthlyRent' => (float) ($unit->monthly_rent ?? 0),
            'depositAmount' => (float) ($unit->deposit_amount ?? 0),
            'availableFrom' => optional($unit->available_from)->toDateString(),
            'reservedApplicationId' => $unit->reserved_application_id,
            'isSelectable' => $unit->status === Unit::STATUS_VACANT || $reservedByCurrentApplication,
            'reservedByCurrentApplication' => $reservedByCurrentApplication,
        ];
    }

    private function statusLabel(string $status): string
    {
        return collect(Application::statusOptions())
            ->firstWhere('value', $status)['label'] ?? ucfirst(str_replace('_', ' ', $status));
    }

    private function fileUrl(?string $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        $trimmed = trim($path);

        if ($trimmed === '') {
            return null;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://', 'data:'])) {
            return $trimmed;
        }

        $encoded = collect(explode('/', ltrim($trimmed, '/')))
            ->filter()
            ->map(fn (string $segment) => rawurlencode($segment))
            ->implode('/');

        return url("/api/uploads/{$encoded}");
    }

    private function nullableString(?string $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }

    private function updateDocumentStatus(
        Request $request,
        Application $application,
        ApplicationDocument $document,
        string $status,
        string $successMessage,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $application, $document, $status) {
            $application = Application::query()->lockForUpdate()->findOrFail($application->id);
            $document = ApplicationDocument::query()->lockForUpdate()->findOrFail($document->id);

            $this->ensureDocumentBelongsToApplication($application, $document);

            if (in_array($application->status, [
                Application::STATUS_DECLINED,
                Application::STATUS_APPROVED,
                Application::STATUS_LEASE_PENDING,
                Application::STATUS_READY_FOR_MOVE_IN,
                Application::STATUS_CONVERTED,
            ], true)) {
                throw ValidationException::withMessages([
                    'document' => 'Document review is only available while the application is still being evaluated.',
                ]);
            }

            $document->forceFill([
                'verification_status' => $status,
                'verified_by' => $status === ApplicationDocument::STATUS_PENDING
                    ? null
                    : $request->user()?->id,
                'verified_at' => $status === ApplicationDocument::STATUS_PENDING
                    ? null
                    : now(),
            ])->save();

            $this->syncApplicationStatusFromDocumentReview($application, $request->user()?->id);
        });

        return to_route('leasing.applications.show', $application)->with('toast', [
            'type' => $status === ApplicationDocument::STATUS_NEEDS_UPDATE ? 'warning' : 'success',
            'message' => $successMessage,
        ]);
    }

    private function releaseApplicationReservation(int $applicationId): void
    {
        Unit::query()
            ->where('reserved_application_id', $applicationId)
            ->lockForUpdate()
            ->get()
            ->each(function (Unit $unit) {
                $unit->forceFill([
                    'status' => Unit::STATUS_VACANT,
                    'reserved_application_id' => null,
                ])->save();
            });
    }

    private function ensureDocumentBelongsToApplication(Application $application, ApplicationDocument $document): void
    {
        if ((int) $document->application_id !== (int) $application->id) {
            throw ValidationException::withMessages([
                'document' => 'That document does not belong to this application.',
            ]);
        }
    }

    private function syncApplicationStatusFromDocumentReview(Application $application, ?int $reviewerId): void
    {
        $documents = $application->documents()->lockForUpdate()->get();

        if ($documents->isEmpty()) {
            return;
        }

        if ($documents->contains('verification_status', ApplicationDocument::STATUS_NEEDS_UPDATE)) {
            $application->forceFill([
                'status' => Application::STATUS_DOCS_REQUIRED,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
            ])->save();

            return;
        }

        if (
            $documents->every(
                fn (ApplicationDocument $document) => $document->verification_status === ApplicationDocument::STATUS_VERIFIED
            )
            && in_array($application->status, [
                Application::STATUS_SUBMITTED,
                Application::STATUS_DOCS_REQUIRED,
                Application::STATUS_UNDER_REVIEW,
            ], true)
        ) {
            $application->forceFill([
                'status' => Application::STATUS_UNDER_REVIEW,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
            ])->save();
        }
    }
}
