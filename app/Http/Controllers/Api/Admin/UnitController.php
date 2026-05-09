<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UnitController extends Controller
{
    public function show(Unit $unit): JsonResponse
    {
        $unit->load('property:id,slug,name');

        return response()->json($this->present($unit));
    }

    public function index(Request $request): JsonResponse
    {
        $slug = trim((string) $request->query('slug', ''));

        $query = Unit::query()
            ->with(['property:id,slug,name'])
            ->orderBy('property_id')
            ->orderBy('code');

        if ($slug !== '') {
            $property = Property::query()->select('id', 'slug')->where('slug', $slug)->first();
            if (! $property) {
                return response()->json([], 200);
            }
            $query->where('property_id', $property->id);
        }

        $units = $query->get()->map(fn (Unit $u) => $this->present($u))->values();

        return response()->json($units);
    }

    public function store(Request $request): JsonResponse
    {
        $body = $request->all();

        $property = $this->resolveProperty($body);
        $body['property_id'] = $property->id;

        // Upsert: React POST /units with payload.id triggers update
        $existingId = $body['id'] ?? null;
        $unit = $existingId ? Unit::query()->find($existingId) : null;

        if ($existingId && ! $unit) {
            return response()->json(['message' => 'Unit not found'], 404);
        }

        $payload = $this->translatePayload($body, $unit, $property);
        $rules = $this->rules($unit);
        $validated = validator($payload, $rules)->validate();

        if ($unit) {
            $unit->forceFill($this->normalize($validated))->save();
        } else {
            $unit = Unit::query()->create($this->normalize($validated));
        }

        return response()->json($this->present($unit->fresh(['property:id,slug,name'])), $existingId ? 200 : 201);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        $body = $request->all();
        $body['property_id'] = $body['property_id'] ?? $unit->property_id;

        $payload = $this->translatePayload($body, $unit, $unit->property);
        $rules = $this->rules($unit);
        $validated = validator($payload, $rules)->validate();

        $unit->forceFill($this->normalize($validated))->save();

        return response()->json($this->present($unit->fresh(['property:id,slug,name'])));
    }

    public function destroy(Unit $unit): JsonResponse
    {
        $unit->loadCount(['applications', 'leases', 'tenancies', 'invoices']);

        if (
            $unit->reserved_application_id
            || $unit->applications_count > 0
            || $unit->leases_count > 0
            || $unit->tenancies_count > 0
            || $unit->invoices_count > 0
        ) {
            throw ValidationException::withMessages([
                'unit' => ['This unit has linked leasing history. Mark it inactive instead of deleting.'],
            ]);
        }

        $unit->delete();

        return response()->json(['message' => 'Unit deleted']);
    }

    public function releaseReservation(Request $request): JsonResponse
    {
        $unitId = $request->input('unitId') ?? $request->input('unit_id') ?? $request->route('unit');

        if (! $unitId) {
            return response()->json(['message' => 'unitId is required'], 422);
        }

        DB::transaction(function () use ($unitId) {
            $unit = Unit::query()->lockForUpdate()->findOrFail((int) $unitId);

            if (! $unit->reserved_application_id) {
                throw ValidationException::withMessages([
                    'unit' => ['That unit is not held by an application reservation.'],
                ]);
            }

            $application = Application::query()->lockForUpdate()->find($unit->reserved_application_id);

            $unit->forceFill([
                'status' => Unit::STATUS_VACANT,
                'reserved_application_id' => null,
            ])->save();

            if ($application && (int) $application->unit_id === (int) $unit->id) {
                $application->forceFill(['unit_id' => null])->save();
            }
        });

        return response()->json(['message' => 'Reservation released']);
    }

    private function resolveProperty(array $body): Property
    {
        if (! empty($body['property_id'])) {
            $property = Property::query()->find((int) $body['property_id']);
            if ($property) {
                return $property;
            }
        }

        $slug = trim((string) ($body['slug'] ?? $body['propertySlug'] ?? ''));
        if ($slug === '') {
            abort(response()->json(['message' => 'property_id or slug is required'], 422));
        }

        $property = Property::query()->where('slug', $slug)->first();
        if (! $property) {
            abort(response()->json(['message' => 'Property not found for slug'], 404));
        }

        return $property;
    }

    /**
     * @return array<string, mixed>
     */
    private function translatePayload(array $body, ?Unit $unit, Property $property): array
    {
        $available = $body['available'] ?? null;
        $derivedStatus = $body['status'] ?? ($available === null ? null : ($available ? Unit::STATUS_VACANT : Unit::STATUS_OCCUPIED));

        $sqft = $body['sqft'] ?? null;
        $sqm = $body['area_sqm'] ?? ($sqft !== null ? round(((float) $sqft) * 0.092903, 2) : null);

        $code = $body['code'] ?? null;
        if ($code === null && $unit) {
            $code = $unit->code;
        }
        if ($code === null) {
            $code = 'U-'.strtoupper(Str::random(4));
        }

        return [
            'property_id' => (int) $property->id,
            'code' => trim((string) $code),
            'name' => $body['name'] ?? null,
            'room_type_id' => $body['room_type_id'] ?? $body['roomTypeId'] ?? null,
            'bedrooms' => $body['bedrooms'] ?? $body['beds'] ?? 0,
            'bathrooms' => $body['bathrooms'] ?? $body['baths'] ?? 0,
            'area_sqm' => $sqm,
            'floor' => isset($body['floor']) && $body['floor'] !== '' ? (string) $body['floor'] : null,
            'monthly_rent' => $body['monthly_rent'] ?? $body['price'] ?? 0,
            'deposit_amount' => $body['deposit_amount'] ?? $body['monthly_rent'] ?? $body['price'] ?? 0,
            'status' => $derivedStatus ?? ($unit?->status ?? Unit::STATUS_VACANT),
            'available_from' => $body['available_from'] ?? null,
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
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
                    ->where(fn ($q) => $q->where('property_id', request('property_id')))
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

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalize(array $validated): array
    {
        $nullOrTrim = fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;

        return [
            'property_id' => (int) $validated['property_id'],
            'code' => trim($validated['code']),
            'name' => $nullOrTrim($validated['name'] ?? null),
            'room_type_id' => isset($validated['room_type_id']) ? (int) $validated['room_type_id'] : null,
            'bedrooms' => (int) $validated['bedrooms'],
            'bathrooms' => (int) $validated['bathrooms'],
            'area_sqm' => $validated['area_sqm'] ?? null,
            'floor' => $nullOrTrim($validated['floor'] ?? null),
            'monthly_rent' => $validated['monthly_rent'],
            'deposit_amount' => $validated['deposit_amount'] ?? 0,
            'status' => $validated['status'],
            'available_from' => $validated['available_from'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Unit $unit): array
    {
        return [
            'id' => $unit->id,
            'propertySlug' => $unit->property?->slug,
            'propertyName' => $unit->property?->name,
            'code' => $unit->code,
            'name' => $unit->name ?: $unit->code,
            'beds' => (int) $unit->bedrooms,
            'baths' => (int) $unit->bathrooms,
            'sqft' => $unit->area_sqm ? (int) round((float) $unit->area_sqm * 10.7639) : 0,
            'price' => (float) ($unit->monthly_rent ?? 0),
            'depositAmount' => (float) ($unit->deposit_amount ?? 0),
            'available' => $unit->status === Unit::STATUS_VACANT,
            'status' => $unit->status,
            'roomTypeId' => $unit->room_type_id,
            'reservedApplicationId' => $unit->reserved_application_id,
            'reservedByAppId' => $unit->reserved_application_id,
            'availableFrom' => optional($unit->available_from)->toDateString(),
            'floor' => $unit->floor,
        ];
    }
}
