<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyAdminCutoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_cutover_page_renders_for_unsupported_sections(): void
    {
        $this->withoutVite();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/legacy/admin-cutover?section=users&from=%2Fadmin%2Fusers');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('legacy/admin-cutover')
                ->where('sectionLabel', 'Users')
                ->where('sourcePath', '/admin/users')
                ->where('suggestedWorkspace.href', '/settings/profile')
            );
    }

    public function test_legacy_property_slug_route_redirects_to_the_new_edit_workspace(): void
    {
        $this->withoutVite();

        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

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
            'published_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/leasing/properties/slug/maboneng-lofts/edit');

        $response->assertRedirect(route('leasing.properties.edit', $property));
    }
}
