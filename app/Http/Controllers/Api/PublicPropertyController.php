<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Unit;
use App\Support\PropertyPublicPayloadFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicPropertyController extends Controller
{
    public function __construct(
        private readonly PropertyPublicPayloadFactory $publicPayloads,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $location = trim((string) $request->query('location', ''));

        $properties = Property::query()
            ->with(['units:id,property_id,code,name,bedrooms,bathrooms,area_sqm,monthly_rent,status,available_from'])
            ->where('marketing_status', Property::MARKETING_STATUS_ACTIVE)
            ->whereNotNull('published_at')
            ->when($location !== '', fn ($query) => $query->where('city', $location))
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (Property $property) => $this->publicPayloads->make($property))
            ->values();

        return response()->json($properties);
    }

    public function show(string $slug): JsonResponse
    {
        $property = Property::query()
            ->with(['units:id,property_id,code,name,bedrooms,bathrooms,area_sqm,monthly_rent,status,available_from'])
            ->where('slug', $slug)
            ->where('marketing_status', Property::MARKETING_STATUS_ACTIVE)
            ->whereNotNull('published_at')
            ->first();

        if (! $property) {
            return response()->json([
                'message' => 'Property not found',
            ], 404);
        }

        return response()->json($this->publicPayloads->make($property, detailed: true));
    }

    public function units(Request $request): JsonResponse
    {
        $slug = trim((string) $request->query('slug', ''));

        if ($slug === '') {
            return response()->json([
                'message' => 'Missing slug',
            ], 400);
        }

        $availableQuery = strtolower((string) $request->query('available', 'true'));
        $availableOnly = $availableQuery !== 'false';

        $property = Property::query()
            ->select(['id', 'slug'])
            ->where('marketing_status', Property::MARKETING_STATUS_ACTIVE)
            ->whereNotNull('published_at')
            ->where('slug', $slug)
            ->first();

        if (! $property) {
            return response()->json([
                'message' => 'Property not found',
            ], 404);
        }

        $units = Unit::query()
            ->where('property_id', $property->id)
            ->when($availableOnly, fn ($query) => $query->where('status', Unit::STATUS_VACANT))
            ->orderBy('code')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'propertySlug' => $property->slug,
                'code' => $unit->code,
                'name' => $unit->name ?: $unit->code,
                'beds' => (int) $unit->bedrooms,
                'baths' => (int) $unit->bathrooms,
                'sqft' => $unit->area_sqm ? (int) round((float) $unit->area_sqm * 10.7639) : 0,
                'price' => (float) ($unit->monthly_rent ?? 0),
                'available' => $unit->status === Unit::STATUS_VACANT,
                'status' => $unit->status,
                'availableFrom' => optional($unit->available_from)->toDateString(),
            ])
            ->values();

        return response()->json($units);
    }
}
