<?php

namespace Tests\Feature\Api;

use App\Models\Property;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPropertyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_public_properties(): void
    {
        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_ACTIVE,
            'address_line_1' => '12 Fox Street',
            'suburb' => 'Maboneng',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'headline' => 'Industrial loft living in the city.',
            'hero_image' => 'properties/maboneng/hero.jpg',
            'amenities' => ['Fibre-ready', 'Secure parking'],
            'agent_name' => 'Raulfex Leasing Desk',
            'agent_email' => 'leasing@example.test',
            'published_at' => now(),
        ]);

        Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'A101',
            'name' => 'Studio Loft',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'area_sqm' => 48,
            'monthly_rent' => 8900,
            'deposit_amount' => 8900,
            'status' => Unit::STATUS_VACANT,
        ]);

        $response = $this->getJson('/api/properties');

        $response
            ->assertOk()
            ->assertJsonPath('0.slug', 'maboneng-lofts')
            ->assertJsonPath('0.location', 'Johannesburg')
            ->assertJsonPath('0.status', 'Rent')
            ->assertJsonPath('0.headline', 'Industrial loft living in the city.')
            ->assertJsonPath('0.agentName', 'Raulfex Leasing Desk')
            ->assertJsonPath('0.amenities.0', 'Fibre-ready')
            ->assertJsonPath('0.heroImage', url('/api/uploads/properties/maboneng/hero.jpg'));
    }

    public function test_it_returns_detailed_property_payload(): void
    {
        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_ACTIVE,
            'address_line_1' => '12 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'card_image' => 'properties/maboneng/card.jpg',
            'gallery_images' => [
                'properties/maboneng/gallery-1.jpg',
                'https://example.test/gallery-2.jpg',
            ],
            'year_built' => 2018,
            'parking_bays' => 12,
            'published_at' => now(),
        ]);

        Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'A101',
            'name' => 'Studio Loft',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'area_sqm' => 48,
            'monthly_rent' => 8900,
            'deposit_amount' => 8900,
            'status' => Unit::STATUS_VACANT,
        ]);

        $response = $this->getJson('/api/properties/maboneng-lofts');

        $response
            ->assertOk()
            ->assertJsonPath('slug', 'maboneng-lofts')
            ->assertJsonPath('image', url('/api/uploads/properties/maboneng/card.jpg'))
            ->assertJsonPath('gallery.0', url('/api/uploads/properties/maboneng/gallery-1.jpg'))
            ->assertJsonPath('gallery.1', 'https://example.test/gallery-2.jpg')
            ->assertJsonPath('yearBuilt', 2018)
            ->assertJsonPath('parking', 12)
            ->assertJsonPath('units.0.available', true);
    }

    public function test_it_lists_units_for_a_property(): void
    {
        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '12 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'published_at' => now(),
        ]);

        Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'A101',
            'name' => 'Studio Loft',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'area_sqm' => 48,
            'monthly_rent' => 8900,
            'deposit_amount' => 8900,
            'status' => Unit::STATUS_VACANT,
        ]);

        $response = $this->getJson('/api/units?slug=maboneng-lofts&available=true');

        $response
            ->assertOk()
            ->assertJsonPath('0.propertySlug', 'maboneng-lofts')
            ->assertJsonPath('0.available', true);
    }
}
