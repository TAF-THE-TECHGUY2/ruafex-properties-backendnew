<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Mail\PaymentRequestMail;
use App\Support\LeasingWorkflowMailer;
use App\Support\TenancyBillingProfileManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenancyController extends Controller
{
    public function __construct(
        private readonly LeasingWorkflowMailer $workflowMailer,
        private readonly TenancyBillingProfileManager $billingProfiles,
    ) {}

    /**
     * React expects "tenants" but our model is Tenancy. We expose them via /api/admin/tenants
     * so the existing React calls keep working.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = max(1, min(100, (int) $request->query('limit', 25)));
        $cursor = $request->query('cursor');
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $propertySlug = trim((string) $request->query('property', ''));
        $unitId = $request->query('unit');

        $query = Tenancy::query()
            ->with(['property:id,slug,name', 'unit:id,property_id,code', 'lease'])
            ->orderByDesc('id');

        if ($cursor !== null && $cursor !== '') {
            $query->where('id', '<', (int) $cursor);
        }

        if ($status !== '') {
            // React InactivesAdmin sends status=inactive — map to vacated/archived in Laravel.
            $statuses = $this->mapIncomingStatus($status);
            $query->whereIn('status', $statuses);
        }

        if ($propertySlug !== '') {
            $query->whereHas('property', fn ($q) => $q->where('slug', $propertySlug));
        }

        if ($unitId !== null && $unitId !== '') {
            $query->where('unit_id', (int) $unitId);
        }

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('resident_name', 'like', "%{$q}%")
                    ->orWhere('resident_email', 'like', "%{$q}%")
                    ->orWhere('resident_phone', 'like', "%{$q}%");
            });
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $items = $rows->take($limit)->map(fn (Tenancy $t) => $this->presentList($t))->values();
        $nextCursor = $hasMore ? (string) $rows->take($limit)->last()->id : null;

        return response()->json([
            'items' => $items,
            'nextCursor' => $nextCursor,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $tenancy = $this->findOrFail($id);

        return response()->json($this->presentDetail($tenancy));
    }

    public function markLeaseSigned(int $id): JsonResponse
    {
        DB::transaction(function () use ($id) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($id);
            $lease = $tenancy->lease_id
                ? Lease::query()->lockForUpdate()->findOrFail($tenancy->lease_id)
                : throw ValidationException::withMessages(['tenancy' => ['This tenant has no lease record linked.']]);
            $application = $this->relatedApplication($tenancy);

            if ($tenancy->status !== Tenancy::STATUS_UPCOMING) {
                throw ValidationException::withMessages([
                    'tenancy' => ['Only upcoming tenancies can be marked ready for move-in.'],
                ]);
            }

            if (! in_array($lease->status, [Lease::STATUS_DRAFT, Lease::STATUS_PENDING_SIGNATURE, Lease::STATUS_SIGNED], true)) {
                throw ValidationException::withMessages([
                    'tenancy' => ['That lease can no longer be marked signed.'],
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

        $tenancy = Tenancy::query()->with(['property', 'unit', 'lease'])->findOrFail($id);

        return response()->json($this->presentDetail($tenancy->fresh(['property', 'unit', 'lease'])));
    }

    public function completeMoveIn(int $id, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'moveInDate' => ['nullable', 'date'],
            'move_in_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($id, $validated) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($id);
            $lease = $tenancy->lease_id
                ? Lease::query()->lockForUpdate()->findOrFail($tenancy->lease_id)
                : throw ValidationException::withMessages(['move_in_date' => ['This tenant has no lease record linked.']]);
            $unit = Unit::query()->lockForUpdate()->findOrFail($tenancy->unit_id);
            $application = $this->relatedApplication($tenancy);

            if ($tenancy->status !== Tenancy::STATUS_UPCOMING) {
                throw ValidationException::withMessages([
                    'move_in_date' => ['That tenancy has already moved in or is no longer upcoming.'],
                ]);
            }

            if (! in_array($lease->status, [Lease::STATUS_SIGNED, Lease::STATUS_ACTIVE], true)) {
                throw ValidationException::withMessages([
                    'move_in_date' => ['Mark the lease signed before completing move-in.'],
                ]);
            }

            if (in_array($unit->status, [Unit::STATUS_MAINTENANCE, Unit::STATUS_OFFLINE], true)) {
                throw ValidationException::withMessages([
                    'move_in_date' => ['That unit is not currently available for a move-in.'],
                ]);
            }

            $moveInDate = $validated['moveInDate']
                ?? $validated['move_in_date']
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

        $tenancy = Tenancy::query()->with(['property', 'unit', 'lease'])->findOrFail($id);
        $this->billingProfiles->ensureFor($tenancy);
        $this->workflowMailer->sendMoveInCompleted($tenancy);

        return response()->json($this->presentDetail($tenancy->fresh(['property', 'unit', 'lease'])));
    }

    public function requestPayment(int $id, Request $request): JsonResponse
    {
        $tenancy = Tenancy::query()->with(['property', 'unit', 'lease'])->find($id);
        if (! $tenancy) {
            return response()->json(['message' => 'Tenant not found'], 404);
        }

        if (! $tenancy->resident_email) {
            throw ValidationException::withMessages([
                'tenant' => ['Tenant has no email address on file.'],
            ]);
        }

        $overrides = array_filter([
            'subject' => $request->input('subject'),
            'body' => $request->input('body'),
            'cc' => $request->input('cc'),
            'bcc' => $request->input('bcc'),
            'fromName' => $request->input('fromName'),
            'fromAddress' => $request->input('fromAddress'),
        ], fn ($v) => $v !== null && $v !== '');

        try {
            Mail::send(new PaymentRequestMail($tenancy, $overrides));
        } catch (\Throwable $e) {
            Log::error('PaymentRequestMail failed', ['tenant' => $tenancy->id, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['mail' => [$e->getMessage()]]);
        }

        $application = $this->relatedApplication($tenancy);
        if ($application) {
            $stamp = now()->toIso8601String();
            $note = "[{$stamp}] Payment request email sent to {$tenancy->resident_email}";
            $existing = trim((string) $application->internal_notes);
            $application->forceFill([
                'internal_notes' => $existing === '' ? $note : $existing."\n".$note,
            ])->save();
        }

        return response()->json([
            'message' => 'Payment request email sent',
            'sentTo' => $tenancy->resident_email,
            'subject' => (new PaymentRequestMail($tenancy, $overrides))->resolvedSubject,
        ]);
    }

    public function setStatus(Request $request): JsonResponse
    {
        $tenantId = (int) ($request->input('tenantId') ?? $request->input('tenant_id') ?? 0);
        $rawStatus = strtolower(trim((string) $request->input('status', '')));
        $reason = trim((string) $request->input('reason', ''));

        if ($tenantId <= 0) {
            throw ValidationException::withMessages(['tenantId' => ['tenantId is required.']]);
        }

        $allowed = [
            Tenancy::STATUS_UPCOMING,
            Tenancy::STATUS_ACTIVE,
            Tenancy::STATUS_NOTICE_GIVEN,
            Tenancy::STATUS_VACATED,
            Tenancy::STATUS_ARCHIVED,
        ];

        // React vocabulary → Laravel
        $alias = [
            'inactive' => Tenancy::STATUS_VACATED,
            'ended' => Tenancy::STATUS_VACATED,
            'notice' => Tenancy::STATUS_NOTICE_GIVEN,
        ];
        $newStatus = $alias[$rawStatus] ?? $rawStatus;

        if (! in_array($newStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => ['status must be one of: '.implode(', ', $allowed)],
            ]);
        }

        return DB::transaction(function () use ($tenantId, $newStatus, $reason) {
            $tenancy = Tenancy::query()->lockForUpdate()->findOrFail($tenantId);

            $previous = $tenancy->status;
            $update = ['status' => $newStatus];

            if ($newStatus === Tenancy::STATUS_NOTICE_GIVEN && ! $tenancy->notice_given_at) {
                $update['notice_given_at'] = now();
            }

            if ($newStatus === Tenancy::STATUS_VACATED && ! $tenancy->move_out_date) {
                $update['move_out_date'] = now()->toDateString();
            }

            $tenancy->forceFill($update)->save();

            // When a tenancy is vacated, free up the unit so it can be re-listed.
            if ($newStatus === Tenancy::STATUS_VACATED && $previous !== Tenancy::STATUS_VACATED) {
                $unit = Unit::query()->lockForUpdate()->find($tenancy->unit_id);
                if ($unit && in_array($unit->status, [Unit::STATUS_OCCUPIED, Unit::STATUS_RESERVED], true)) {
                    $unit->forceFill([
                        'status' => Unit::STATUS_VACANT,
                        'reserved_application_id' => null,
                    ])->save();
                }
            }

            // Optional reason note attached to the related application's internal_notes
            if ($reason !== '') {
                $application = $this->relatedApplication($tenancy);
                if ($application) {
                    $stamp = now()->toIso8601String();
                    $note = "[{$stamp}] Tenancy → {$newStatus}: {$reason}";
                    $existing = trim((string) $application->internal_notes);
                    $application->forceFill([
                        'internal_notes' => $existing === '' ? $note : $existing."\n".$note,
                    ])->save();
                }
            }

            return response()->json($this->presentDetail($tenancy->fresh(['property', 'unit', 'lease'])));
        });
    }

    /**
     * Tenant documents are stored on the related application's application_documents
     * table for now (single source of truth across the application → tenancy lifecycle).
     */
    public function addDocument(Request $request): JsonResponse
    {
        $tenantId = (int) ($request->input('tenantId') ?? $request->input('tenant_id') ?? 0);
        $doc = $request->input('document', []);

        if ($tenantId <= 0) {
            throw ValidationException::withMessages(['tenantId' => ['tenantId is required.']]);
        }

        $tenancy = Tenancy::query()->findOrFail($tenantId);
        $application = $this->relatedApplication($tenancy);

        if (! $application) {
            throw ValidationException::withMessages([
                'tenancy' => ['Cannot attach document — no application linked to this tenancy.'],
            ]);
        }

        $name = trim((string) ($doc['name'] ?? $doc['label'] ?? ''));
        $fileName = trim((string) ($doc['fileName'] ?? $doc['file_name'] ?? $doc['originalName'] ?? ''));
        $url = trim((string) ($doc['url'] ?? $doc['file_path'] ?? $doc['path'] ?? ''));

        if ($url === '') {
            throw ValidationException::withMessages(['document.url' => ['document.url is required.']]);
        }

        ApplicationDocument::query()->create([
            'application_id' => $application->id,
            'document_type' => $name !== '' ? Str::snake(Str::lower($name)) : 'document',
            'label' => $name !== '' ? $name : ($fileName !== '' ? $fileName : 'Document'),
            'file_path' => $url,
            'original_name' => $fileName !== '' ? $fileName : basename($url),
            'mime_type' => $doc['mime_type'] ?? $doc['mimeType'] ?? null,
            'verification_status' => ApplicationDocument::STATUS_PENDING,
        ]);

        return response()->json($this->presentDetail($tenancy->fresh(['property', 'unit', 'lease'])));
    }

    // ---- Helpers ----

    private function findOrFail(int $id): Tenancy
    {
        $tenancy = Tenancy::query()
            ->with(['property:id,slug,name', 'unit:id,property_id,code,name', 'lease'])
            ->find($id);

        if (! $tenancy) {
            abort(response()->json(['message' => 'Tenant not found'], 404));
        }

        return $tenancy;
    }

    /**
     * @return array<int, string>
     */
    private function mapIncomingStatus(string $status): array
    {
        return match ($status) {
            'inactive', 'ended', 'archived' => [Tenancy::STATUS_VACATED, Tenancy::STATUS_ARCHIVED],
            // "active" in the React admin means current residents across the
            // lease lifecycle, including approved/upcoming move-ins.
            'active', 'current' => [Tenancy::STATUS_UPCOMING, Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN],
            'notice' => [Tenancy::STATUS_NOTICE_GIVEN],
            'upcoming' => [Tenancy::STATUS_UPCOMING],
            default => [$status],
        };
    }

    private function relatedApplication(Tenancy $tenancy): ?Application
    {
        if (! $tenancy->lease_id) {
            return null;
        }
        $lease = $tenancy->lease ?? \App\Models\Lease::query()->find($tenancy->lease_id);
        if (! $lease || ! $lease->application_id) {
            return null;
        }

        return Application::query()->find($lease->application_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentList(Tenancy $t): array
    {
        return [
            'id' => $t->id,
            'name' => $t->resident_name,
            'fullName' => $t->resident_name,
            'email' => $t->resident_email,
            'phone' => $t->resident_phone,
            'status' => $t->status,
            'propertySlug' => $t->property?->slug,
            'propertyName' => $t->property?->name,
            'unitId' => $t->unit_id,
            'unitCode' => $t->unit?->code,
            'leaseId' => $t->lease_id,
            'lease' => $t->lease ? [
                'id' => $t->lease->id,
                'status' => $t->lease->status,
                'startsOn' => optional($t->lease->starts_on)->toDateString(),
                'rentAmount' => (float) ($t->lease->rent_amount ?? 0),
            ] : null,
            'monthlyRent' => (float) ($t->monthly_rent ?? 0),
            'depositHeld' => (float) ($t->deposit_held ?? 0),
            'balance' => (float) ($t->balance ?? 0),
            'moveInDate' => optional($t->move_in_date)->toDateString(),
            'moveOutDate' => optional($t->move_out_date)->toDateString(),
            'noticeGivenAt' => optional($t->notice_given_at)->toIso8601String(),
            'documents' => [],
            'profilePhoto' => null,
            'updatedAt' => optional($t->updated_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDetail(Tenancy $t): array
    {
        $payload = $this->presentList($t);
        $application = $this->relatedApplication($t);
        if ($application) {
            $payload['documents'] = $application->documents()->get()->map(function (ApplicationDocument $d) {
                $url = $d->file_path;
                if ($url && ! Str::startsWith($url, ['http://', 'https://', 'data:'])) {
                    $path = collect(explode('/', ltrim($url, '/')))
                        ->filter()
                        ->map(fn ($s) => rawurlencode($s))
                        ->implode('/');
                    $url = url("/api/uploads/{$path}");
                }

                return [
                    'id' => $d->id,
                    'name' => $d->label,
                    'fileName' => $d->original_name,
                    'url' => $url,
                    'verificationStatus' => $d->verification_status,
                ];
            })->values()->all();
        }

        return $payload;
    }
}
