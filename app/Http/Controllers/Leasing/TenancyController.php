<?php

namespace App\Http\Controllers\Leasing;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Support\TenancyBillingProfileManager;
use App\Support\LeasingWorkflowMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TenancyController extends Controller
{
    public function __construct(
        private readonly LeasingWorkflowMailer $workflowMailer,
        private readonly TenancyBillingProfileManager $billingProfiles,
    ) {}

    public function index(Request $request): Response
    {
        return $this->renderIndex($request, 'workflow');
    }

    public function leases(Request $request): Response
    {
        return $this->renderIndex($request, 'leases');
    }

    public function tenants(Request $request): Response
    {
        return $this->renderIndex($request, 'tenants');
    }

    private function renderIndex(Request $request, string $view): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));

        $tenancies = Tenancy::query()
            ->with([
                'property:id,name,city,province',
                'unit:id,property_id,code,name,status,monthly_rent,deposit_amount',
                'lease:id,application_id,unit_id,status,rent_amount,deposit_amount,starts_on,ends_on,sent_at,signed_at,countersigned_at',
                'lease.application:id,reference,status',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('resident_name', 'like', "%{$search}%")
                        ->orWhere('resident_email', 'like', "%{$search}%")
                        ->orWhereHas('property', fn ($property) => $property->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('unit', function ($unit) use ($search) {
                            $unit
                                ->where('code', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('lease.application', fn ($application) => $application->where('reference', 'like', "%{$search}%"));
                });
            })
            ->orderBy('move_in_date')
            ->get();

        return Inertia::render('leasing/tenancies/index', [
            'view' => $view,
            'filters' => [
                'search' => $search,
            ],
            'summary' => [
                'draftLeases' => $tenancies->filter(fn (Tenancy $tenancy) => $tenancy->lease?->status === Lease::STATUS_DRAFT)->count(),
                'awaitingSignature' => $tenancies->filter(fn (Tenancy $tenancy) => $tenancy->lease?->status === Lease::STATUS_PENDING_SIGNATURE)->count(),
                'moveInsReady' => $tenancies->filter(fn (Tenancy $tenancy) => $this->isMoveInReady($tenancy))->count(),
                'activeTenancies' => $tenancies->filter(fn (Tenancy $tenancy) => in_array($tenancy->status, [Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN], true))->count(),
            ],
            'sections' => [
                'leasePreparation' => $tenancies
                    ->filter(fn (Tenancy $tenancy) => in_array($tenancy->lease?->status, [Lease::STATUS_DRAFT, Lease::STATUS_PENDING_SIGNATURE], true))
                    ->values()
                    ->map(fn (Tenancy $tenancy) => $this->serializeTenancyCard($tenancy)),
                'moveInsReady' => $tenancies
                    ->filter(fn (Tenancy $tenancy) => $this->isMoveInReady($tenancy))
                    ->values()
                    ->map(fn (Tenancy $tenancy) => $this->serializeTenancyCard($tenancy)),
                'activeTenancies' => $tenancies
                    ->filter(fn (Tenancy $tenancy) => in_array($tenancy->status, [Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN], true))
                    ->values()
                    ->map(fn (Tenancy $tenancy) => $this->serializeTenancyCard($tenancy)),
            ],
        ]);
    }

    public function show(Tenancy $tenancy): Response
    {
        $tenancy->load([
            'property:id,name,slug,city,province,suburb,address_line_1',
            'unit:id,property_id,code,name,status,monthly_rent,deposit_amount,available_from',
            'lease:id,application_id,property_id,unit_id,status,rent_amount,deposit_amount,starts_on,ends_on,sent_at,signed_at,countersigned_at,document_path',
            'lease.application:id,reference,status,approved_at,desired_move_in_date',
            'lease.application.documents:id,application_id,document_type,label,file_path,original_name,mime_type,verification_status,verified_at',
        ]);

        return Inertia::render('leasing/tenancies/show', [
            'tenancy' => $this->serializeTenancyDetail($tenancy),
        ]);
    }

    public function sendLease(Request $request, Tenancy $tenancy): RedirectResponse
    {
        DB::transaction(function () use ($tenancy) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($tenancy->id);
            $lease = $this->lockLease($tenancy);
            $application = $lease->application_id
                ? Application::query()->lockForUpdate()->find($lease->application_id)
                : null;

            if ($tenancy->status !== Tenancy::STATUS_UPCOMING) {
                throw ValidationException::withMessages([
                    'tenancy' => 'Only upcoming tenancies can send a lease packet.',
                ]);
            }

            if (! in_array($lease->status, [Lease::STATUS_DRAFT, Lease::STATUS_PENDING_SIGNATURE], true)) {
                throw ValidationException::withMessages([
                    'tenancy' => 'That lease is no longer in a sendable state.',
                ]);
            }

            $lease->forceFill([
                'status' => Lease::STATUS_PENDING_SIGNATURE,
                'sent_at' => now(),
            ])->save();

            if ($application && in_array($application->status, [Application::STATUS_APPROVED, Application::STATUS_UNDER_REVIEW], true)) {
                $application->forceFill([
                    'status' => Application::STATUS_LEASE_PENDING,
                ])->save();
            }
        });

        $tenancy->refresh();

        $this->workflowMailer->sendLeasePacketSent($tenancy);

        return to_route('leasing.tenancies.show', $tenancy)->with('toast', [
            'type' => 'success',
            'message' => 'Lease packet sent and moved into signature tracking.',
        ]);
    }

    public function markLeaseSigned(Request $request, Tenancy $tenancy): RedirectResponse
    {
        DB::transaction(function () use ($tenancy) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($tenancy->id);
            $lease = $this->lockLease($tenancy);
            $application = $lease->application_id
                ? Application::query()->lockForUpdate()->find($lease->application_id)
                : null;

            if ($tenancy->status !== Tenancy::STATUS_UPCOMING) {
                throw ValidationException::withMessages([
                    'tenancy' => 'Only upcoming tenancies can be marked ready for move-in.',
                ]);
            }

            if (! in_array($lease->status, [Lease::STATUS_DRAFT, Lease::STATUS_PENDING_SIGNATURE, Lease::STATUS_SIGNED], true)) {
                throw ValidationException::withMessages([
                    'tenancy' => 'That lease can no longer be marked signed.',
                ]);
            }

            $lease->forceFill([
                'status' => Lease::STATUS_SIGNED,
                'signed_at' => $lease->signed_at ?? now(),
            ])->save();

            if ($application && in_array($application->status, [Application::STATUS_APPROVED, Application::STATUS_LEASE_PENDING], true)) {
                $application->forceFill([
                    'status' => Application::STATUS_READY_FOR_MOVE_IN,
                ])->save();
            }
        });

        return to_route('leasing.tenancies.show', $tenancy)->with('toast', [
            'type' => 'success',
            'message' => 'Lease marked signed. The resident is now ready for move-in scheduling.',
        ]);
    }

    public function completeMoveIn(Request $request, Tenancy $tenancy): RedirectResponse
    {
        $validated = $request->validate([
            'move_in_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($tenancy, $validated) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($tenancy->id);
            $lease = $this->lockLease($tenancy);
            $unit = Unit::query()->lockForUpdate()->findOrFail($tenancy->unit_id);
            $application = $lease->application_id
                ? Application::query()->lockForUpdate()->find($lease->application_id)
                : null;

            if ($tenancy->status !== Tenancy::STATUS_UPCOMING) {
                throw ValidationException::withMessages([
                    'move_in_date' => 'That tenancy has already moved in or is no longer upcoming.',
                ]);
            }

            if (! in_array($lease->status, [Lease::STATUS_SIGNED, Lease::STATUS_ACTIVE], true)) {
                throw ValidationException::withMessages([
                    'move_in_date' => 'Mark the lease signed before completing move-in.',
                ]);
            }

            if (in_array($unit->status, [Unit::STATUS_MAINTENANCE, Unit::STATUS_OFFLINE], true)) {
                throw ValidationException::withMessages([
                    'move_in_date' => 'That unit is not currently available for a move-in.',
                ]);
            }

            $moveInDate = $validated['move_in_date']
                ?? optional($tenancy->move_in_date)->toDateString()
                ?? now()->toDateString();

            $lease->forceFill([
                'status' => Lease::STATUS_ACTIVE,
                'signed_at' => $lease->signed_at ?? now(),
                'countersigned_at' => $lease->countersigned_at ?? now(),
            ])->save();

            $tenancy->forceFill([
                'status' => Tenancy::STATUS_ACTIVE,
                'move_in_date' => $moveInDate,
            ])->save();

            $unit->forceFill([
                'status' => Unit::STATUS_OCCUPIED,
                'reserved_application_id' => null,
            ])->save();

            if ($application) {
                $application->forceFill([
                    'status' => Application::STATUS_CONVERTED,
                ])->save();
            }
        });

        $tenancy->refresh();
        $this->billingProfiles->ensureFor($tenancy);

        $this->workflowMailer->sendMoveInCompleted($tenancy);

        return to_route('leasing.tenancies.show', $tenancy)->with('toast', [
            'type' => 'success',
            'message' => 'Move-in completed and the tenancy is now active.',
        ]);
    }

    public function updateLease(Request $request, Tenancy $tenancy): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:draft,pending_signature,signed,cancelled,active'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'document_path' => ['nullable', 'string', 'max:2048'],
        ]);

        DB::transaction(function () use ($tenancy, $validated) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($tenancy->id);
            $lease = $this->lockLease($tenancy);

            if ($tenancy->status === Tenancy::STATUS_ACTIVE && $validated['status'] !== Lease::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'status' => 'Active tenancies keep their lease in the completed state.',
                ]);
            }

            if ($validated['status'] === Lease::STATUS_CANCELLED && $tenancy->status !== Tenancy::STATUS_UPCOMING) {
                throw ValidationException::withMessages([
                    'status' => 'Only upcoming lease files can be cancelled from this workspace.',
                ]);
            }

            $lease->forceFill([
                'status' => $validated['status'],
                'starts_on' => $validated['starts_on'] ?? $lease->starts_on,
                'ends_on' => $validated['ends_on'] ?? null,
                'document_path' => $this->nullableString($validated['document_path'] ?? null),
                'sent_at' => $validated['status'] === Lease::STATUS_PENDING_SIGNATURE
                    ? ($lease->sent_at ?? now())
                    : ($validated['status'] === Lease::STATUS_DRAFT ? null : $lease->sent_at),
                'signed_at' => $validated['status'] === Lease::STATUS_SIGNED || $validated['status'] === Lease::STATUS_ACTIVE
                    ? ($lease->signed_at ?? now())
                    : ($validated['status'] === Lease::STATUS_DRAFT ? null : $lease->signed_at),
                'countersigned_at' => $validated['status'] === Lease::STATUS_ACTIVE
                    ? ($lease->countersigned_at ?? now())
                    : ($validated['status'] === Lease::STATUS_DRAFT ? null : $lease->countersigned_at),
            ])->save();
        });

        return to_route('leasing.tenancies.show', $tenancy)->with('toast', [
            'type' => 'success',
            'message' => 'Lease record updated.',
        ]);
    }

    private function lockLease(Tenancy $tenancy): Lease
    {
        if (! $tenancy->lease_id) {
            throw ValidationException::withMessages([
                'tenancy' => 'A lease is required before this tenancy can continue.',
            ]);
        }

        return Lease::query()->lockForUpdate()->findOrFail($tenancy->lease_id);
    }

    private function isMoveInReady(Tenancy $tenancy): bool
    {
        return $tenancy->status === Tenancy::STATUS_UPCOMING
            && $tenancy->lease?->status === Lease::STATUS_SIGNED;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTenancyCard(Tenancy $tenancy): array
    {
        return [
            'id' => $tenancy->id,
            'residentName' => $tenancy->resident_name,
            'residentEmail' => $tenancy->resident_email,
            'residentPhone' => $tenancy->resident_phone,
            'tenancyStatus' => $tenancy->status,
            'tenancyStatusLabel' => $this->tenancyStatusLabel($tenancy->status),
            'leaseStatus' => $tenancy->lease?->status,
            'leaseStatusLabel' => $this->leaseStatusLabel($tenancy->lease?->status),
            'moveInDate' => optional($tenancy->move_in_date)->toDateString(),
            'property' => $tenancy->property
                ? [
                    'name' => $tenancy->property->name,
                    'city' => $tenancy->property->city,
                    'province' => $tenancy->property->province,
                ]
                : null,
            'unit' => $tenancy->unit
                ? [
                    'code' => $tenancy->unit->code,
                    'name' => $tenancy->unit->name,
                ]
                : null,
            'rentAmount' => (float) ($tenancy->lease?->rent_amount ?? $tenancy->monthly_rent ?? 0),
            'applicationReference' => $tenancy->lease?->application?->reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTenancyDetail(Tenancy $tenancy): array
    {
        return [
            ...$this->serializeTenancyCard($tenancy),
            'depositHeld' => (float) ($tenancy->deposit_held ?? 0),
            'balance' => (float) ($tenancy->balance ?? 0),
            'noticeGivenAt' => optional($tenancy->notice_given_at)->toDateTimeString(),
            'property' => $tenancy->property
                ? [
                    'id' => $tenancy->property->id,
                    'name' => $tenancy->property->name,
                    'city' => $tenancy->property->city,
                    'province' => $tenancy->property->province,
                    'suburb' => $tenancy->property->suburb,
                    'addressLine1' => $tenancy->property->address_line_1,
                ]
                : null,
            'unit' => $tenancy->unit
                ? [
                    'id' => $tenancy->unit->id,
                    'code' => $tenancy->unit->code,
                    'name' => $tenancy->unit->name,
                    'status' => $tenancy->unit->status,
                    'monthlyRent' => (float) ($tenancy->unit->monthly_rent ?? 0),
                    'depositAmount' => (float) ($tenancy->unit->deposit_amount ?? 0),
                    'availableFrom' => optional($tenancy->unit->available_from)->toDateString(),
                ]
                : null,
            'lease' => $tenancy->lease
                ? [
                    'id' => $tenancy->lease->id,
                    'status' => $tenancy->lease->status,
                    'statusLabel' => $this->leaseStatusLabel($tenancy->lease->status),
                    'startsOn' => optional($tenancy->lease->starts_on)->toDateString(),
                    'endsOn' => optional($tenancy->lease->ends_on)->toDateString(),
                    'sentAt' => optional($tenancy->lease->sent_at)->toDateTimeString(),
                    'signedAt' => optional($tenancy->lease->signed_at)->toDateTimeString(),
                    'countersignedAt' => optional($tenancy->lease->countersigned_at)->toDateTimeString(),
                    'rentAmount' => (float) ($tenancy->lease->rent_amount ?? 0),
                    'depositAmount' => (float) ($tenancy->lease->deposit_amount ?? 0),
                    'applicationReference' => $tenancy->lease->application?->reference,
                    'applicationStatus' => $tenancy->lease->application?->status,
                    'documentPath' => $tenancy->lease->document_path,
                    'documentUrl' => $this->fileUrl($tenancy->lease->document_path),
                ]
                : null,
            'application' => $tenancy->lease?->application
                ? [
                    'reference' => $tenancy->lease->application->reference,
                    'status' => $tenancy->lease->application->status,
                    'approvedAt' => optional($tenancy->lease->application->approved_at)->toDateTimeString(),
                    'desiredMoveInDate' => optional($tenancy->lease->application->desired_move_in_date)->toDateString(),
                ]
                : null,
            'documents' => [
                'leaseDocument' => $tenancy->lease && $tenancy->lease->document_path
                    ? [
                        'label' => 'Lease document',
                        'filePath' => $tenancy->lease->document_path,
                        'fileUrl' => $this->fileUrl($tenancy->lease->document_path),
                    ]
                    : null,
                'applicationDocuments' => $tenancy->lease?->application?->documents
                    ? $tenancy->lease->application->documents->map(fn (ApplicationDocument $document) => [
                        'id' => $document->id,
                        'label' => $document->label,
                        'type' => $document->document_type,
                        'fileName' => $document->original_name,
                        'filePath' => $document->file_path,
                        'fileUrl' => $this->fileUrl($document->file_path),
                        'verificationStatus' => $document->verification_status,
                        'verifiedAt' => optional($document->verified_at)->toDateTimeString(),
                    ])->values()
                    : [],
            ],
            'actions' => [
                'canSendLease' => in_array($tenancy->lease?->status, [Lease::STATUS_DRAFT, Lease::STATUS_PENDING_SIGNATURE], true)
                    && $tenancy->status === Tenancy::STATUS_UPCOMING,
                'canMarkSigned' => in_array($tenancy->lease?->status, [Lease::STATUS_DRAFT, Lease::STATUS_PENDING_SIGNATURE, Lease::STATUS_SIGNED], true)
                    && $tenancy->status === Tenancy::STATUS_UPCOMING,
                'canCompleteMoveIn' => $this->isMoveInReady($tenancy),
                'canEditLease' => ! is_null($tenancy->lease_id),
            ],
        ];
    }

    private function leaseStatusLabel(?string $status): string
    {
        return match ($status) {
            Lease::STATUS_DRAFT => 'Draft',
            Lease::STATUS_PENDING_SIGNATURE => 'Sent',
            Lease::STATUS_SIGNED => 'Signed',
            Lease::STATUS_ACTIVE => 'Completed',
            Lease::STATUS_ENDED => 'Ended',
            Lease::STATUS_CANCELLED => 'Cancelled',
            default => 'No Lease',
        };
    }

    private function tenancyStatusLabel(?string $status): string
    {
        return match ($status) {
            Tenancy::STATUS_UPCOMING => 'Upcoming',
            Tenancy::STATUS_ACTIVE => 'Active',
            Tenancy::STATUS_NOTICE_GIVEN => 'Notice Given',
            Tenancy::STATUS_VACATED => 'Vacated',
            Tenancy::STATUS_ARCHIVED => 'Archived',
            default => 'Unknown',
        };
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
}
