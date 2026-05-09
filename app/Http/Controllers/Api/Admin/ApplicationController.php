<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Mail\LeaseApprovalMail;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApplicationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'propertySlug' => ['required', 'string', 'max:120'],
            'fullName' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'moveInDate' => ['nullable', 'date'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $property = Property::query()
            ->select(['id', 'slug'])
            ->where('slug', $validated['propertySlug'])
            ->first();

        if (! $property) {
            throw ValidationException::withMessages([
                'propertySlug' => ['Property not found for that slug.'],
            ]);
        }

        $application = Application::query()->create([
            'reference' => $this->nextReference(),
            'property_id' => $property->id,
            'unit_id' => null,
            'full_name' => $validated['fullName'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'desired_move_in_date' => $validated['moveInDate'] ?? null,
            'source' => 'admin_manual',
            'message' => $validated['message'] ?? null,
            'status' => Application::STATUS_SUBMITTED,
        ]);

        return response()->json($this->presentDetail($this->findOrFail($application->id)), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = max(1, min(100, (int) $request->query('limit', 25)));
        $cursor = $request->query('cursor');
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $propertySlug = trim((string) $request->query('property', ''));

        $query = Application::query()
            ->with(['property:id,slug,name', 'unit:id,property_id,code,name', 'documents'])
            ->orderByDesc('id');

        if ($cursor !== null && $cursor !== '') {
            $query->where('id', '<', (int) $cursor);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($propertySlug !== '') {
            $query->whereHas('property', fn ($q) => $q->where('slug', $propertySlug));
        }

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('full_name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('reference', 'like', "%{$q}%");
            });
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $items = $rows->take($limit)->map(fn (Application $a) => $this->presentList($a))->values();
        $nextCursor = $hasMore ? (string) $rows->take($limit)->last()->id : null;

        return response()->json([
            'items' => $items,
            'nextCursor' => $nextCursor,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $app = $this->findOrFail($id);

        return response()->json($this->presentDetail($app));
    }

    public function approve(Request $request): JsonResponse
    {
        $appId = $this->requireAppId($request);
        $unitId = $request->input('unitId');

        // Optional lease overrides — if not supplied we fall back to unit defaults.
        $rentInput = $request->input('rentAmount', $request->input('monthlyPrice'));
        $depositInput = $request->input('depositAmount');
        $startsOnInput = $request->input('startsOn');
        $endsOnInput = $request->input('endsOn');
        $notesInput = trim((string) $request->input('notes', ''));

        return DB::transaction(function () use ($appId, $unitId, $rentInput, $depositInput, $startsOnInput, $endsOnInput, $notesInput) {
            $app = Application::query()->lockForUpdate()->findOrFail($appId);

            if (in_array($app->status, [Application::STATUS_DECLINED, Application::STATUS_CONVERTED], true)) {
                throw ValidationException::withMessages([
                    'application' => ['Cannot approve a declined or converted application.'],
                ]);
            }

            if ($unitId !== null && (int) $unitId !== (int) $app->unit_id) {
                $this->assignUnitInner($app, (int) $unitId);
                $app->refresh();
            }

            if (! $app->unit_id) {
                throw ValidationException::withMessages([
                    'unit' => ['Assign a unit before approving.'],
                ]);
            }

            $unit = Unit::query()->lockForUpdate()->findOrFail($app->unit_id);

            if ($unit->status !== Unit::STATUS_RESERVED || (int) $unit->reserved_application_id !== (int) $app->id) {
                throw ValidationException::withMessages([
                    'unit' => ['The selected unit is not reserved for this application.'],
                ]);
            }

            $rent = $rentInput !== null && $rentInput !== '' ? (float) $rentInput : (float) $unit->monthly_rent;
            $deposit = $depositInput !== null && $depositInput !== '' ? (float) $depositInput : (float) $unit->deposit_amount;
            $startsOn = $startsOnInput ? \Illuminate\Support\Carbon::parse($startsOnInput) : ($app->desired_move_in_date ?: now());
            $endsOn = $endsOnInput ? \Illuminate\Support\Carbon::parse($endsOnInput) : null;

            if ($rent < 0) {
                throw ValidationException::withMessages(['rentAmount' => ['Rent must be zero or greater.']]);
            }
            if ($deposit < 0) {
                throw ValidationException::withMessages(['depositAmount' => ['Deposit must be zero or greater.']]);
            }
            if ($endsOn && $endsOn->lessThanOrEqualTo($startsOn)) {
                throw ValidationException::withMessages(['endsOn' => ['Lease end date must be after start date.']]);
            }

            $app->forceFill([
                'status' => Application::STATUS_APPROVED,
                'reviewed_by' => optional(auth()->user())->id ?? $app->reviewed_by,
                'reviewed_at' => $app->reviewed_at ?? now(),
                'approved_by' => optional(auth()->user())->id ?? $app->approved_by,
                'approved_at' => now(),
            ])->save();

            if ($notesInput !== '') {
                $stamp = now()->toIso8601String();
                $note = "[{$stamp}] Approved with custom lease terms: {$notesInput}";
                $existing = trim((string) $app->internal_notes);
                $app->forceFill([
                    'internal_notes' => $existing === '' ? $note : $existing."\n".$note,
                ])->save();
            }

            $lease = Lease::query()->updateOrCreate([
                'application_id' => $app->id,
            ], [
                'property_id' => $app->property_id,
                'unit_id' => $app->unit_id,
                'resident_name' => $app->full_name,
                'resident_email' => $app->email,
                'resident_phone' => $app->phone,
                'status' => Lease::STATUS_DRAFT,
                'rent_amount' => $rent,
                'deposit_amount' => $deposit,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);

            Tenancy::query()->updateOrCreate([
                'lease_id' => $lease->id,
            ], [
                'property_id' => $app->property_id,
                'unit_id' => $app->unit_id,
                'resident_name' => $app->full_name,
                'resident_email' => $app->email,
                'resident_phone' => $app->phone,
                'status' => Tenancy::STATUS_UPCOMING,
                'move_in_date' => $startsOn,
                'monthly_rent' => $rent,
                'deposit_held' => $deposit,
                'balance' => 0,
            ]);

            $this->dispatchLeaseEmail($app, $lease);

            return response()->json($this->presentDetail($app->fresh(['property', 'unit', 'documents'])));
        });
    }

    /**
     * Manual resend (or first send if auto-send failed). Accepts optional
     * subject/body overrides and an attachmentUrl that points to a previously
     * uploaded lease document (e.g. via /api/uploads).
     */
    public function sendLease(int $id, Request $request): JsonResponse
    {
        $app = Application::query()->with(['property', 'unit'])->find($id);
        if (! $app) {
            return response()->json(['message' => 'Application not found'], 404);
        }

        if (! $app->email) {
            throw ValidationException::withMessages(['application' => ['Applicant has no email address on file.']]);
        }

        $lease = Lease::query()->where('application_id', $app->id)->first();

        $overrides = array_filter([
            'subject' => $request->input('subject'),
            'body' => $request->input('body'),
            'cc' => $request->input('cc'),
            'bcc' => $request->input('bcc'),
            'fromName' => $request->input('fromName'),
            'fromAddress' => $request->input('fromAddress'),
        ], fn ($v) => $v !== null && $v !== '');

        $attachments = [];
        $attachmentUrl = trim((string) $request->input('attachmentUrl', ''));
        $attachmentName = trim((string) $request->input('attachmentName', ''));
        if ($attachmentUrl !== '') {
            $attachments[] = [
                'path' => $attachmentUrl,
                'name' => $attachmentName !== '' ? $attachmentName : null,
            ];
        }

        try {
            Mail::send(new LeaseApprovalMail($app, $lease, $overrides, $attachments));
        } catch (\Throwable $e) {
            Log::error('LeaseApprovalMail failed', ['app' => $app->id, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['mail' => [$e->getMessage()]]);
        }

        return response()->json([
            'message' => 'Lease email sent',
            'sentTo' => $app->email,
            'subject' => (new LeaseApprovalMail($app, $lease, $overrides, $attachments))->resolvedSubject,
        ]);
    }

    private function dispatchLeaseEmail(Application $app, Lease $lease): void
    {
        if (! $app->email) {
            return;
        }
        try {
            Mail::send(new LeaseApprovalMail($app, $lease));
        } catch (\Throwable $e) {
            // Do not roll the approval back — log so admins can resend manually.
            Log::error('Auto lease email failed', ['app' => $app->id, 'error' => $e->getMessage()]);
        }
    }

    public function reject(Request $request): JsonResponse
    {
        $appId = $this->requireAppId($request);
        $reason = trim((string) $request->input('reason', ''));

        return DB::transaction(function () use ($appId, $reason) {
            $app = Application::query()->lockForUpdate()->findOrFail($appId);

            if (in_array($app->status, [Application::STATUS_APPROVED, Application::STATUS_CONVERTED], true)) {
                throw ValidationException::withMessages([
                    'application' => ['Cannot decline an already approved or converted application.'],
                ]);
            }

            $this->releaseReservationFor($app);

            $app->forceFill([
                'status' => Application::STATUS_DECLINED,
                'reviewed_by' => optional(auth()->user())->id ?? $app->reviewed_by,
                'reviewed_at' => $app->reviewed_at ?? now(),
                'declined_at' => now(),
                'decline_reason' => $reason !== '' ? $reason : null,
                'unit_id' => null,
            ])->save();

            return response()->json($this->presentDetail($app->fresh(['property', 'unit', 'documents'])));
        });
    }

    public function assignUnit(Request $request): JsonResponse
    {
        $appId = $this->requireAppId($request);
        $unitId = (int) ($request->input('unitId') ?? 0);

        if ($unitId <= 0) {
            throw ValidationException::withMessages(['unitId' => ['unitId is required.']]);
        }

        return DB::transaction(function () use ($appId, $unitId) {
            $app = Application::query()->lockForUpdate()->findOrFail($appId);
            $this->assignUnitInner($app, $unitId);

            return response()->json($this->presentDetail($app->fresh(['property', 'unit', 'documents'])));
        });
    }

    public function unassignUnit(Request $request): JsonResponse
    {
        $appId = $this->requireAppId($request);

        return DB::transaction(function () use ($appId) {
            $app = Application::query()->lockForUpdate()->findOrFail($appId);
            $this->releaseReservationFor($app);
            $app->forceFill(['unit_id' => null])->save();

            return response()->json($this->presentDetail($app->fresh(['property', 'unit', 'documents'])));
        });
    }

    public function addDocument(Request $request): JsonResponse
    {
        $appId = $this->requireAppId($request);
        $doc = $request->input('document', []);

        $name = trim((string) ($doc['name'] ?? $doc['label'] ?? ''));
        $fileName = trim((string) ($doc['fileName'] ?? $doc['file_name'] ?? $doc['originalName'] ?? ''));
        $url = trim((string) ($doc['url'] ?? $doc['file_path'] ?? $doc['path'] ?? ''));

        if ($url === '') {
            throw ValidationException::withMessages(['document.url' => ['document.url is required.']]);
        }

        $app = Application::query()->findOrFail($appId);

        $type = $name !== '' ? Str::snake(Str::lower($name)) : 'document';

        ApplicationDocument::query()->create([
            'application_id' => $app->id,
            'document_type' => $type,
            'label' => $name !== '' ? $name : ($fileName !== '' ? $fileName : 'Document'),
            'file_path' => $url,
            'original_name' => $fileName !== '' ? $fileName : basename($url),
            'mime_type' => $doc['mime_type'] ?? $doc['mimeType'] ?? null,
            'verification_status' => ApplicationDocument::STATUS_PENDING,
        ]);

        return response()->json($this->presentDetail($app->fresh(['property', 'unit', 'documents'])));
    }

    // ---- Helpers ----

    private function findOrFail(int $id): Application
    {
        $app = Application::query()
            ->with(['property:id,slug,name', 'unit:id,property_id,code,name', 'documents', 'reviewer:id,name', 'approver:id,name', 'assignedAgent:id,name'])
            ->find($id);

        if (! $app) {
            abort(response()->json(['message' => 'Application not found'], 404));
        }

        return $app;
    }

    private function requireAppId(Request $request): int
    {
        $appId = (int) ($request->input('appId') ?? $request->input('app_id') ?? $request->input('id') ?? 0);
        if ($appId <= 0) {
            throw ValidationException::withMessages(['appId' => ['appId is required.']]);
        }

        return $appId;
    }

    private function nextReference(): string
    {
        return 'APP-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
    }

    private function assignUnitInner(Application $app, int $unitId): void
    {
        if (in_array($app->status, [Application::STATUS_DECLINED, Application::STATUS_APPROVED, Application::STATUS_CONVERTED], true)) {
            throw ValidationException::withMessages([
                'application' => ['Cannot reassign a unit on a finalized application.'],
            ]);
        }

        $unit = Unit::query()->lockForUpdate()->findOrFail($unitId);

        if ((int) $unit->property_id !== (int) $app->property_id) {
            throw ValidationException::withMessages([
                'unit' => ['Unit must belong to the same property as the application.'],
            ]);
        }

        if ($unit->status !== Unit::STATUS_VACANT && (int) $unit->reserved_application_id !== (int) $app->id) {
            throw ValidationException::withMessages([
                'unit' => ['That unit is not vacant.'],
            ]);
        }

        $this->releaseReservationFor($app);

        $unit->forceFill([
            'status' => Unit::STATUS_RESERVED,
            'reserved_application_id' => $app->id,
        ])->save();

        $app->forceFill([
            'unit_id' => $unit->id,
            'status' => in_array($app->status, [Application::STATUS_SUBMITTED, Application::STATUS_DOCS_REQUIRED], true)
                ? Application::STATUS_UNDER_REVIEW
                : $app->status,
        ])->save();
    }

    private function releaseReservationFor(Application $app): void
    {
        if (! $app->unit_id) {
            return;
        }

        $unit = Unit::query()->lockForUpdate()->find($app->unit_id);
        if (! $unit) {
            return;
        }

        if ((int) $unit->reserved_application_id === (int) $app->id) {
            $unit->forceFill([
                'status' => Unit::STATUS_VACANT,
                'reserved_application_id' => null,
            ])->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentList(Application $a): array
    {
        return [
            'id' => $a->id,
            'reference' => $a->reference,
            'fullName' => $a->full_name,
            'email' => $a->email,
            'phone' => $a->phone,
            'status' => $a->status,
            'propertySlug' => $a->property?->slug,
            'propertyName' => $a->property?->name,
            'unitId' => $a->unit_id,
            'unitCode' => $a->unit?->code,
            'documents' => $a->documents->map(fn (ApplicationDocument $d) => $this->presentDocument($d))->values(),
            'profilePhoto' => null,
            'desiredMoveInDate' => optional($a->desired_move_in_date)->toDateString(),
            'updatedAt' => optional($a->updated_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDetail(Application $a): array
    {
        return array_merge($this->presentList($a), [
            'message' => $a->message,
            'source' => $a->source,
            'internalNotes' => $a->internal_notes,
            'reviewedAt' => optional($a->reviewed_at)->toIso8601String(),
            'approvedAt' => optional($a->approved_at)->toIso8601String(),
            'declinedAt' => optional($a->declined_at)->toIso8601String(),
            'declineReason' => $a->decline_reason,
            'events' => $this->buildEvents($a),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildEvents(Application $a): array
    {
        $events = [];

        $events[] = [
            'id' => 'submitted',
            'at' => optional($a->created_at)->toIso8601String(),
            'label' => 'Application submitted',
        ];

        if ($a->reviewed_at) {
            $events[] = [
                'id' => 'reviewed',
                'at' => optional($a->reviewed_at)->toIso8601String(),
                'label' => $a->reviewer ? "Reviewed by {$a->reviewer->name}" : 'Reviewed',
            ];
        }

        if ($a->approved_at) {
            $events[] = [
                'id' => 'approved',
                'at' => optional($a->approved_at)->toIso8601String(),
                'label' => $a->approver ? "Approved by {$a->approver->name}" : 'Approved',
            ];
        }

        if ($a->declined_at) {
            $events[] = [
                'id' => 'declined',
                'at' => optional($a->declined_at)->toIso8601String(),
                'label' => $a->decline_reason ? "Declined: {$a->decline_reason}" : 'Declined',
            ];
        }

        usort($events, fn ($x, $y) => strcmp((string) $x['at'], (string) $y['at']));

        return $events;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDocument(ApplicationDocument $d): array
    {
        $url = $d->file_path;
        if ($url && ! Str::startsWith($url, ['http://', 'https://', 'data:'])) {
            $path = collect(explode('/', ltrim($url, '/')))
                ->filter()
                ->map(fn ($segment) => rawurlencode($segment))
                ->implode('/');
            $url = url("/api/uploads/{$path}");
        }

        return [
            'id' => $d->id,
            'name' => $d->label,
            'fileName' => $d->original_name,
            'url' => $url,
            'documentType' => $d->document_type,
            'verificationStatus' => $d->verification_status,
            'verifiedAt' => optional($d->verified_at)->toIso8601String(),
        ];
    }
}
