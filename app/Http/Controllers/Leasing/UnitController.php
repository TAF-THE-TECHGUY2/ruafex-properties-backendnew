<?php

namespace App\Http\Controllers\Leasing;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Property;
use App\Models\RoomType;
use App\Models\Tenancy;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Unit::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $propertyId = isset($filters['property_id']) ? (int) $filters['property_id'] : null;

        $units = Unit::query()
            ->with([
                'property:id,name,city,province',
                'roomType:id,name',
                'reservedApplication:id,reference,full_name,status',
                'tenancies' => fn ($query) => $query
                    ->select('id', 'lease_id', 'unit_id', 'resident_name', 'status', 'move_in_date')
                    ->whereIn('status', [Tenancy::STATUS_UPCOMING, Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN])
                    ->orderBy('move_in_date'),
            ])
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('property', fn ($property) => $property->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('reservedApplication', function ($application) use ($search) {
                            $application
                                ->where('reference', 'like', "%{$search}%")
                                ->orWhere('full_name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('tenancies', function ($tenancy) use ($search) {
                            $tenancy->where('resident_name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('status')
            ->orderBy('code')
            ->get();

        return Inertia::render('leasing/units/index', [
            'filters' => [
                'search' => $search,
                'propertyId' => $propertyId ? (string) $propertyId : '',
            ],
            'propertyOptions' => $this->propertyOptions(),
            'summary' => [
                'vacant' => $units->where('status', Unit::STATUS_VACANT)->count(),
                'reserved' => $units->where('status', Unit::STATUS_RESERVED)->count(),
                'occupied' => $units->where('status', Unit::STATUS_OCCUPIED)->count(),
                'maintenance' => $units->where('status', Unit::STATUS_MAINTENANCE)->count(),
                'offline' => $units->where('status', Unit::STATUS_OFFLINE)->count(),
            ],
            'board' => [
                'vacant' => $units->where('status', Unit::STATUS_VACANT)->values()->map(fn (Unit $unit) => $this->serializeUnitCard($unit)),
                'reserved' => $units->where('status', Unit::STATUS_RESERVED)->values()->map(fn (Unit $unit) => $this->serializeUnitCard($unit)),
                'occupied' => $units->where('status', Unit::STATUS_OCCUPIED)->values()->map(fn (Unit $unit) => $this->serializeUnitCard($unit)),
                'maintenance' => $units->where('status', Unit::STATUS_MAINTENANCE)->values()->map(fn (Unit $unit) => $this->serializeUnitCard($unit)),
                'offline' => $units->where('status', Unit::STATUS_OFFLINE)->values()->map(fn (Unit $unit) => $this->serializeUnitCard($unit)),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Unit::class);

        return Inertia::render('leasing/units/form', [
            'mode' => 'create',
            'unit' => $this->serializeForm(new Unit([
                'status' => Unit::STATUS_VACANT,
            ])),
            'propertyOptions' => $this->propertyOptions(),
            'roomTypeOptions' => $this->roomTypeOptions(),
            'statusOptions' => $this->statusOptions(),
            'usage' => null,
        ]);
    }

    public function edit(Unit $unit): Response
    {
        $this->authorize('view', $unit);

        $unit->load([
            'property:id,name',
            'roomType:id,name',
            'reservedApplication:id,reference,full_name',
            'tenancies:id,unit_id,resident_name,status',
        ]);

        return Inertia::render('leasing/units/form', [
            'mode' => 'edit',
            'unit' => $this->serializeForm($unit),
            'propertyOptions' => $this->propertyOptions(),
            'roomTypeOptions' => $this->roomTypeOptions(),
            'statusOptions' => $this->statusOptions(),
            'usage' => [
                'reservedApplication' => $unit->reservedApplication
                    ? [
                        'reference' => $unit->reservedApplication->reference,
                        'fullName' => $unit->reservedApplication->full_name,
                    ]
                    : null,
                'tenancies' => $unit->tenancies->map(fn (Tenancy $tenancy) => [
                    'id' => $tenancy->id,
                    'residentName' => $tenancy->resident_name,
                    'status' => $tenancy->status,
                    'href' => "/leasing/tenancies/{$tenancy->id}",
                ])->values(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Unit::class);

        $validated = $request->validate($this->rules());

        $unit = Unit::query()->create($this->payload($validated));

        return to_route('leasing.units.edit', $unit)->with('toast', [
            'type' => 'success',
            'message' => 'Unit created.',
        ]);
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $this->authorize('update', $unit);

        $validated = $request->validate($this->rules($unit));

        $unit->forceFill($this->payload($validated))->save();

        return to_route('leasing.units.edit', $unit)->with('toast', [
            'type' => 'success',
            'message' => 'Unit updated.',
        ]);
    }

    public function updateStatus(Request $request, Unit $unit): RedirectResponse
    {
        $this->authorize('update', $unit);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                Unit::STATUS_VACANT,
                Unit::STATUS_MAINTENANCE,
                Unit::STATUS_OFFLINE,
            ])],
        ]);

        DB::transaction(function () use ($unit, $validated) {
            $unit = Unit::query()
                ->with([
                    'tenancies' => fn ($query) => $query->whereIn('status', [Tenancy::STATUS_UPCOMING, Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN]),
                ])
                ->lockForUpdate()
                ->findOrFail($unit->id);

            if ($unit->reserved_application_id) {
                throw ValidationException::withMessages([
                    'status' => 'Release the application reservation before changing this unit manually.',
                ]);
            }

            if ($unit->tenancies->contains('status', Tenancy::STATUS_UPCOMING)) {
                throw ValidationException::withMessages([
                    'status' => 'That unit is already tied to an upcoming move-in. Use the lease workspace instead.',
                ]);
            }

            if ($unit->tenancies->contains('status', Tenancy::STATUS_ACTIVE) || $unit->status === Unit::STATUS_OCCUPIED) {
                throw ValidationException::withMessages([
                    'status' => 'Occupied units are managed through active tenancies, not manual board changes.',
                ]);
            }

            $unit->forceFill([
                'status' => $validated['status'],
            ])->save();
        });

        return to_route('leasing.units.index')->with('toast', [
            'type' => 'success',
            'message' => 'Unit inventory status updated.',
        ]);
    }

    public function releaseReservation(Unit $unit): RedirectResponse
    {
        $this->authorize('update', $unit);

        DB::transaction(function () use ($unit) {
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->id);

            if (! $unit->reserved_application_id) {
                throw ValidationException::withMessages([
                    'unit' => 'That unit is not held by an application reservation.',
                ]);
            }

            $application = Application::query()->lockForUpdate()->findOrFail($unit->reserved_application_id);

            $unit->forceFill([
                'status' => Unit::STATUS_VACANT,
                'reserved_application_id' => null,
            ])->save();

            if ((int) $application->unit_id === (int) $unit->id) {
                $application->forceFill([
                    'unit_id' => null,
                ])->save();
            }
        });

        return to_route('leasing.units.index')->with('toast', [
            'type' => 'warning',
            'message' => 'Reservation released and the unit returned to vacant inventory.',
        ]);
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $this->authorize('delete', $unit);

        $unit->loadCount(['applications', 'leases', 'tenancies', 'invoices']);

        if (
            $unit->reserved_application_id
            || $unit->applications_count > 0
            || $unit->leases_count > 0
            || $unit->tenancies_count > 0
            || $unit->invoices_count > 0
        ) {
            throw ValidationException::withMessages([
                'unit' => 'This unit already has linked leasing history. Mark it inactive instead of deleting it.',
            ]);
        }

        $unit->delete();

        return to_route('leasing.units.index')->with('toast', [
            'type' => 'warning',
            'message' => 'Unit deleted.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUnitCard(Unit $unit): array
    {
        $activeTenancy = $unit->tenancies->firstWhere('status', Tenancy::STATUS_ACTIVE)
            ?? $unit->tenancies->firstWhere('status', Tenancy::STATUS_NOTICE_GIVEN);
        $upcomingTenancy = $unit->tenancies->firstWhere('status', Tenancy::STATUS_UPCOMING);

        $workspaceLink = null;
        $context = null;

        if ($unit->reservedApplication) {
            $workspaceLink = "/leasing/applications/{$unit->reservedApplication->id}";
            $context = [
                'label' => 'Held for application',
                'detail' => "{$unit->reservedApplication->reference} · {$unit->reservedApplication->full_name}",
            ];
        } elseif ($upcomingTenancy) {
            $workspaceLink = "/leasing/tenancies/{$upcomingTenancy->id}";
            $context = [
                'label' => 'Upcoming move-in',
                'detail' => $upcomingTenancy->resident_name,
            ];
        } elseif ($activeTenancy) {
            $workspaceLink = "/leasing/tenancies/{$activeTenancy->id}";
            $context = [
                'label' => 'Current resident',
                'detail' => $activeTenancy->resident_name,
            ];
        }

        return [
            'id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'status' => $unit->status,
            'property' => $unit->property
                ? [
                    'id' => $unit->property->id,
                    'name' => $unit->property->name,
                    'city' => $unit->property->city,
                    'province' => $unit->property->province,
                ]
                : null,
            'roomType' => $unit->roomType?->name,
            'bedrooms' => (int) ($unit->bedrooms ?? 0),
            'bathrooms' => (int) ($unit->bathrooms ?? 0),
            'monthlyRent' => (float) ($unit->monthly_rent ?? 0),
            'depositAmount' => (float) ($unit->deposit_amount ?? 0),
            'availableFrom' => optional($unit->available_from)->toDateString(),
            'context' => $context,
            'linkedTenantName' => $activeTenancy?->resident_name
                ?? $upcomingTenancy?->resident_name
                ?? $unit->reservedApplication?->full_name,
            'workspaceLink' => $workspaceLink,
            'canManageInventory' => in_array($unit->status, [Unit::STATUS_VACANT, Unit::STATUS_MAINTENANCE, Unit::STATUS_OFFLINE], true),
            'canReleaseReservation' => $unit->status === Unit::STATUS_RESERVED && ! is_null($unit->reserved_application_id),
            'editLink' => "/leasing/units/{$unit->id}/edit",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeForm(Unit $unit): array
    {
        return [
            'id' => $unit->exists ? $unit->id : null,
            'propertyId' => $unit->property_id ? (string) $unit->property_id : '',
            'code' => $unit->code ?? '',
            'name' => $unit->name ?? '',
            'roomTypeId' => $unit->room_type_id ? (string) $unit->room_type_id : '',
            'bedrooms' => (string) ($unit->bedrooms ?? 0),
            'bathrooms' => (string) ($unit->bathrooms ?? 0),
            'areaSqm' => $unit->area_sqm ? (string) (float) $unit->area_sqm : '',
            'floor' => $unit->floor ?? '',
            'monthlyRent' => $unit->monthly_rent ? (string) (float) $unit->monthly_rent : '',
            'depositAmount' => $unit->deposit_amount ? (string) (float) $unit->deposit_amount : '',
            'status' => $unit->status ?? Unit::STATUS_VACANT,
            'availableFrom' => optional($unit->available_from)->format('Y-m-d') ?? '',
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function propertyOptions(): array
    {
        return Property::query()
            ->orderBy('name')
            ->get(['id', 'name', 'city'])
            ->map(fn (Property $property) => [
                'value' => (string) $property->id,
                'label' => $property->city ? "{$property->name} · {$property->city}" : $property->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function roomTypeOptions(): array
    {
        return RoomType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (RoomType $roomType) => [
                'value' => (string) $roomType->id,
                'label' => $roomType->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return [
            ['value' => Unit::STATUS_VACANT, 'label' => 'Available'],
            ['value' => Unit::STATUS_RESERVED, 'label' => 'Reserved'],
            ['value' => Unit::STATUS_OCCUPIED, 'label' => 'Occupied'],
            ['value' => Unit::STATUS_MAINTENANCE, 'label' => 'Maintenance'],
            ['value' => Unit::STATUS_OFFLINE, 'label' => 'Inactive'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $validated): array
    {
        return [
            'property_id' => (int) $validated['property_id'],
            'code' => trim($validated['code']),
            'name' => $this->nullableString($validated['name'] ?? null),
            'room_type_id' => isset($validated['room_type_id']) ? (int) $validated['room_type_id'] : null,
            'bedrooms' => (int) $validated['bedrooms'],
            'bathrooms' => (int) $validated['bathrooms'],
            'area_sqm' => $validated['area_sqm'] ?? null,
            'floor' => $this->nullableString($validated['floor'] ?? null),
            'monthly_rent' => $validated['monthly_rent'],
            'deposit_amount' => $validated['deposit_amount'] ?? 0,
            'status' => $validated['status'],
            'available_from' => $validated['available_from'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?Unit $unit = null): array
    {
        return [
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('units', 'code')
                    ->where(fn ($query) => $query->where('property_id', request('property_id')))
                    ->ignore($unit?->id),
            ],
            'name' => ['nullable', 'string', 'max:120'],
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'bedrooms' => ['required', 'integer', 'min:0', 'max:20'],
            'bathrooms' => ['required', 'integer', 'min:0', 'max:20'],
            'area_sqm' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'floor' => ['nullable', 'string', 'max:40'],
            'monthly_rent' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'status' => ['required', Rule::in([
                Unit::STATUS_VACANT,
                Unit::STATUS_RESERVED,
                Unit::STATUS_OCCUPIED,
                Unit::STATUS_MAINTENANCE,
                Unit::STATUS_OFFLINE,
            ])],
            'available_from' => ['nullable', 'date'],
        ];
    }

    private function nullableString(?string $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }
}
