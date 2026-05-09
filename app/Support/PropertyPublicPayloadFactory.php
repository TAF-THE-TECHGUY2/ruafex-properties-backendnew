<?php

namespace App\Support;

use App\Models\Property;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PropertyPublicPayloadFactory
{
    /**
     * @return array<string, mixed>
     */
    public function make(Property $property, bool $detailed = false): array
    {
        /** @var Collection<int, Unit> $allUnits */
        $allUnits = $property->units
            ->sortBy(fn (Unit $unit) => sprintf(
                '%d-%012.2f-%s',
                $unit->status === Unit::STATUS_VACANT ? 0 : 1,
                (float) ($unit->monthly_rent ?? 999999999),
                $unit->code,
            ))
            ->values();

        /** @var Collection<int, Unit> $units */
        $units = $allUnits
            ->where('status', Unit::STATUS_VACANT)
            ->values();

        $primaryUnit = $units->first();
        $category = $this->categoryLabel($property);
        $status = $property->listing_type === Property::LISTING_TYPE_SALE ? 'Sale' : 'Rent';
        $gallery = collect($property->gallery_images ?? [])
            ->map(fn (mixed $item) => $this->mediaUrl($item))
            ->filter()
            ->values()
            ->all();
        $heroImage = $this->mediaUrl($property->hero_image);
        $image = $this->mediaUrl($property->card_image) ?? $heroImage ?? ($gallery[0] ?? null);
        $headline = $property->headline ?: Str::limit((string) $property->description, 140);
        $amenities = collect($property->amenities ?? [])
            ->map(fn (mixed $item) => is_string($item) ? trim($item) : '')
            ->filter()
            ->values()
            ->all();

        $addressParts = array_values(array_filter([
            $property->address_line_1,
            $property->suburb,
            $property->city,
            $property->province,
        ]));

        $payload = [
            'id' => $property->id,
            'slug' => $property->slug,
            'name' => $property->name,
            'headline' => $headline !== '' ? $headline : null,
            'category' => $category,
            'status' => $status,
            'location' => $property->city,
            'address' => implode(', ', $addressParts),
            'description' => $property->description,
            'agentName' => $property->agent_name ?: config('leasing.support.name'),
            'agentEmail' => $property->agent_email ?: config('leasing.support.email'),
            'agentPhone' => $property->agent_phone ?: config('leasing.support.phone'),
            'agentWhatsapp' => $property->agent_whatsapp ?: config('leasing.support.whatsapp'),
            'featured' => (bool) $property->is_featured,
            'price' => $primaryUnit ? (float) ($primaryUnit->monthly_rent ?? 0) : 0,
            'beds' => $primaryUnit ? (int) $primaryUnit->bedrooms : 0,
            'baths' => $primaryUnit ? (int) $primaryUnit->bathrooms : 0,
            'sqft' => $primaryUnit && $primaryUnit->area_sqm ? (int) round((float) $primaryUnit->area_sqm * 10.7639) : 0,
            'image' => $image,
            'heroImage' => $heroImage ?? $image,
            'gallery' => $gallery,
            'amenities' => $amenities,
            'yearBuilt' => $property->year_built,
            'parking' => $property->parking_bays,
            'parkingBays' => $property->parking_bays,
            'publishedAt' => optional($property->published_at)->toDateString(),
            'unitsAvailable' => $units->count(),
        ];

        if ($detailed) {
            $payload['units'] = $units
                ->map(fn (Unit $unit) => $this->serializeUnit($unit))
                ->values();
        }

        return $payload;
    }

    private function categoryLabel(Property $property): string
    {
        return match (strtolower($property->property_type)) {
            'commercial', 'office', 'retail' => 'Commercial',
            'industrial', 'warehouse' => 'Industrial',
            default => 'Residential',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUnit(Unit $unit): array
    {
        return [
            'id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name ?: $unit->code,
            'beds' => (int) $unit->bedrooms,
            'baths' => (int) $unit->bathrooms,
            'sqft' => $unit->area_sqm ? (int) round((float) $unit->area_sqm * 10.7639) : 0,
            'price' => (float) ($unit->monthly_rent ?? 0),
            'status' => $unit->status,
            'available' => $unit->status === Unit::STATUS_VACANT,
            'availableFrom' => optional($unit->available_from)->toDateString(),
        ];
    }

    private function mediaUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://', 'data:'])) {
            return $trimmed;
        }

        $path = collect(explode('/', ltrim($trimmed, '/')))
            ->filter()
            ->map(fn (string $segment) => rawurlencode($segment))
            ->implode('/');

        return url("/api/uploads/{$path}");
    }
}
