<?php

namespace Tests\Feature\Leasing;

use App\Models\Application;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_send_sign_and_complete_move_in_for_an_upcoming_tenancy(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $lease, $tenancy, $unit] = $this->makeFixture();

        $this->actingAs($admin)->patch(route('leasing.tenancies.send-lease', $tenancy));
        $lease->refresh();
        $application->refresh();

        $this->assertSame(Lease::STATUS_PENDING_SIGNATURE, $lease->status);
        $this->assertSame(Application::STATUS_LEASE_PENDING, $application->status);

        $this->actingAs($admin)->patch(route('leasing.tenancies.mark-signed', $tenancy));
        $lease->refresh();
        $application->refresh();

        $this->assertSame(Lease::STATUS_SIGNED, $lease->status);
        $this->assertSame(Application::STATUS_READY_FOR_MOVE_IN, $application->status);

        $moveInResponse = $this->actingAs($admin)->patch(
            route('leasing.tenancies.complete-move-in', $tenancy),
            ['move_in_date' => now()->toDateString()],
        );

        $moveInResponse->assertRedirect(
            route('leasing.tenancies.show', $tenancy, absolute: false),
        );

        $lease->refresh();
        $tenancy->refresh();
        $unit->refresh();
        $application->refresh();

        $this->assertSame(Lease::STATUS_ACTIVE, $lease->status);
        $this->assertSame(Tenancy::STATUS_ACTIVE, $tenancy->status);
        $this->assertSame(Unit::STATUS_OCCUPIED, $unit->status);
        $this->assertSame(Application::STATUS_CONVERTED, $application->status);
    }

    /**
     * @return array{0: Application, 1: Lease, 2: Tenancy, 3: Unit}
     */
    private function makeFixture(): array
    {
        $property = Property::query()->create([
            'name' => 'Rissik Exchange',
            'slug' => 'rissik-exchange',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '99 Rissik Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'C301',
            'name' => 'Penthouse Loft',
            'monthly_rent' => 13500,
            'deposit_amount' => 13500,
            'status' => Unit::STATUS_RESERVED,
        ]);

        $application = Application::query()->create([
            'reference' => 'APP-TEN-0001',
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'full_name' => 'Lifecycle Test',
            'email' => 'lifecycle@example.com',
            'phone' => '+27 82 777 0101',
            'desired_move_in_date' => now()->addDays(3),
            'status' => Application::STATUS_APPROVED,
        ]);

        $lease = Lease::query()->create([
            'application_id' => $application->id,
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'resident_name' => $application->full_name,
            'resident_email' => $application->email,
            'resident_phone' => $application->phone,
            'status' => Lease::STATUS_DRAFT,
            'rent_amount' => $unit->monthly_rent,
            'deposit_amount' => $unit->deposit_amount,
            'starts_on' => $application->desired_move_in_date,
        ]);

        $tenancy = Tenancy::query()->create([
            'lease_id' => $lease->id,
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'resident_name' => $application->full_name,
            'resident_email' => $application->email,
            'resident_phone' => $application->phone,
            'status' => Tenancy::STATUS_UPCOMING,
            'move_in_date' => $application->desired_move_in_date,
            'monthly_rent' => $unit->monthly_rent,
            'deposit_held' => $unit->deposit_amount,
            'balance' => 0,
        ]);

        return [$application, $lease, $tenancy, $unit];
    }
}
