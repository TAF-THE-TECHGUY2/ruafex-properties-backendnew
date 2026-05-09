<?php

namespace Tests\Feature\Leasing;

use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PropertyWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_property_marketing_details(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_DRAFT,
            'address_line_1' => '12 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $response = $this->actingAs($admin)->patch(route('leasing.properties.update', $property), [
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'listing_type' => 'rent',
            'marketing_status' => 'active',
            'address_line_1' => '12 Fox Street',
            'address_line_2' => 'Arts District',
            'suburb' => 'Maboneng',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'postal_code' => '2094',
            'country' => 'South Africa',
            'description' => 'Adaptive loft apartments for young professionals.',
            'headline' => 'Loft apartments with secure access and strong transit links.',
            'card_image' => 'properties/maboneng/card.jpg',
            'hero_image' => 'properties/maboneng/hero.jpg',
            'gallery_images' => [
                'properties/maboneng/gallery-1.jpg',
                'properties/maboneng/gallery-2.jpg',
            ],
            'amenities' => ['Fibre-ready', 'Secure parking', 'Secure parking'],
            'year_built' => 2018,
            'parking_bays' => 12,
            'agent_name' => 'Raulfex Leasing Desk',
            'agent_email' => 'leasing@example.test',
            'agent_phone' => '+27 10 000 0000',
            'agent_whatsapp' => '+27 82 000 0000',
            'published_at' => '',
        ]);

        $response->assertRedirect(route('leasing.properties.edit', $property));

        $property->refresh();

        $this->assertSame(Property::MARKETING_STATUS_ACTIVE, $property->marketing_status);
        $this->assertSame('Loft apartments with secure access and strong transit links.', $property->headline);
        $this->assertSame(['Fibre-ready', 'Secure parking'], $property->amenities);
        $this->assertSame([
            'properties/maboneng/gallery-1.jpg',
            'properties/maboneng/gallery-2.jpg',
        ], $property->gallery_images);
        $this->assertNotNull($property->published_at);
    }

    public function test_admin_can_preview_property_workspace_before_publish(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

        $property = Property::query()->create([
            'name' => 'Newtown Exchange',
            'slug' => 'newtown-exchange',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_DRAFT,
            'address_line_1' => '99 Carr Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'headline' => 'Creative lofts in the city core.',
        ]);

        $this->actingAs($admin)
            ->get(route('leasing.properties.preview', $property))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('leasing/properties/preview')
                ->where('property.id', $property->id)
                ->where('publicPreview.slug', 'newtown-exchange')
            );
    }

    public function test_admin_cannot_publish_property_with_missing_blockers(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

        $property = Property::query()->create([
            'name' => 'Braam Heights',
            'slug' => 'braam-heights',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_DRAFT,
            'address_line_1' => '10 De Beer Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $this->actingAs($admin)
            ->from(route('leasing.properties.edit', $property))
            ->patch(route('leasing.properties.publish', $property))
            ->assertRedirect(route('leasing.properties.edit', $property))
            ->assertSessionHasErrors('property');

        $property->refresh();

        $this->assertSame(Property::MARKETING_STATUS_DRAFT, $property->marketing_status);
        $this->assertNull($property->published_at);
    }

    public function test_admin_can_publish_publish_ready_property(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

        $property = Property::query()->create([
            'name' => 'The Onyx',
            'slug' => 'the-onyx',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_DRAFT,
            'address_line_1' => '15 West Street',
            'suburb' => 'Sandton',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'headline' => 'Hotel-style living with flexible lease options.',
            'description' => 'A polished furnished rental option for professionals who need a smoother move.',
            'hero_image' => 'properties/the-onyx/hero.jpg',
            'amenities' => ['Backup power', 'Concierge', 'Gym'],
            'agent_name' => 'Raulfex Leasing Desk',
            'agent_email' => 'leasing@example.test',
        ]);

        Unit::query()->create([
            'property_id' => $property->id,
            'code' => '1806',
            'name' => 'Tower Suite',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'monthly_rent' => 21500,
            'deposit_amount' => 21500,
            'status' => Unit::STATUS_VACANT,
        ]);

        $this->actingAs($admin)
            ->patch(route('leasing.properties.publish', $property))
            ->assertRedirect(route('leasing.properties.edit', $property))
            ->assertSessionHasNoErrors();

        $property->refresh();

        $this->assertSame(Property::MARKETING_STATUS_ACTIVE, $property->marketing_status);
        $this->assertNotNull($property->published_at);
    }
}
