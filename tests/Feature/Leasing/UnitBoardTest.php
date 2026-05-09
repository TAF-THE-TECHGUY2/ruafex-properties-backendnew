<?php

namespace Tests\Feature\Leasing;

use App\Models\Application;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_move_a_vacant_unit_into_maintenance(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $property = Property::query()->create([
            'name' => 'Fox Street Living',
            'slug' => 'fox-street-living',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '8 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'D101',
            'monthly_rent' => 8200,
            'deposit_amount' => 8200,
            'status' => Unit::STATUS_VACANT,
        ]);

        $response = $this->actingAs($admin)->patch(
            route('leasing.units.update-status', $unit),
            ['status' => Unit::STATUS_MAINTENANCE],
        );

        $response->assertRedirect(route('leasing.units.index', absolute: false));

        $unit->refresh();

        $this->assertSame(Unit::STATUS_MAINTENANCE, $unit->status);
    }

    public function test_admin_can_release_an_application_reservation_from_the_units_board(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $property = Property::query()->create([
            'name' => 'Smit Street Studios',
            'slug' => 'smit-street-studios',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '42 Smit Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'D202',
            'monthly_rent' => 8600,
            'deposit_amount' => 8600,
            'status' => Unit::STATUS_RESERVED,
        ]);

        $application = Application::query()->create([
            'reference' => 'APP-UNIT-0001',
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'full_name' => 'Reservation Test',
            'email' => 'reservation@example.com',
            'phone' => '+27 82 888 0101',
            'status' => Application::STATUS_UNDER_REVIEW,
        ]);

        $unit->forceFill([
            'reserved_application_id' => $application->id,
        ])->save();

        $response = $this->actingAs($admin)->patch(
            route('leasing.units.release-reservation', $unit),
        );

        $response->assertRedirect(route('leasing.units.index', absolute: false));

        $unit->refresh();
        $application->refresh();

        $this->assertSame(Unit::STATUS_VACANT, $unit->status);
        $this->assertNull($unit->reserved_application_id);
        $this->assertNull($application->unit_id);
    }
}
