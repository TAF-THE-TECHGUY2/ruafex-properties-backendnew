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

class ApplicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_reserve_and_approve_an_application(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $unit] = $this->makeFixture();

        $reserveResponse = $this->actingAs($admin)->patch(
            route('leasing.applications.reserve-unit', $application),
            ['unit_id' => $unit->id],
        );

        $reserveResponse->assertRedirect(
            route('leasing.applications.show', $application, absolute: false),
        );

        $application->refresh();
        $unit->refresh();

        $this->assertSame(Application::STATUS_UNDER_REVIEW, $application->status);
        $this->assertSame($unit->id, $application->unit_id);
        $this->assertSame($admin->id, $application->reviewed_by);
        $this->assertSame(Unit::STATUS_RESERVED, $unit->status);
        $this->assertSame($application->id, $unit->reserved_application_id);

        $approveResponse = $this->actingAs($admin)->patch(
            route('leasing.applications.approve', $application),
        );

        $approveResponse->assertRedirect(
            route('leasing.applications.show', $application, absolute: false),
        );

        $application->refresh();
        $unit->refresh();

        $this->assertSame(Application::STATUS_APPROVED, $application->status);
        $this->assertSame($admin->id, $application->approved_by);
        $this->assertSame(Unit::STATUS_RESERVED, $unit->status);
        $this->assertNull($unit->reserved_application_id);

        $this->assertDatabaseHas('leases', [
            'application_id' => $application->id,
            'unit_id' => $unit->id,
            'status' => Lease::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('tenancies', [
            'unit_id' => $unit->id,
            'status' => Tenancy::STATUS_UPCOMING,
        ]);
    }

    public function test_declining_an_application_releases_its_reserved_unit(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $unit] = $this->makeFixture();

        $this->actingAs($admin)->patch(
            route('leasing.applications.reserve-unit', $application),
            ['unit_id' => $unit->id],
        );

        $declineResponse = $this->actingAs($admin)->patch(
            route('leasing.applications.decline', $application),
            ['reason' => 'Income documents were not supplied in time.'],
        );

        $declineResponse->assertRedirect(
            route('leasing.applications.show', $application, absolute: false),
        );

        $application->refresh();
        $unit->refresh();

        $this->assertSame(Application::STATUS_DECLINED, $application->status);
        $this->assertNull($application->unit_id);
        $this->assertSame(Unit::STATUS_VACANT, $unit->status);
        $this->assertNull($unit->reserved_application_id);
    }

    /**
     * @return array{0: Application, 1: Unit}
     */
    private function makeFixture(): array
    {
        $property = Property::query()->create([
            'name' => 'Newtown Exchange',
            'slug' => 'newtown-exchange',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '45 Miriam Makeba Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'code' => 'B204',
            'name' => 'Courtyard Loft',
            'monthly_rent' => 9800,
            'deposit_amount' => 9800,
            'status' => Unit::STATUS_VACANT,
        ]);

        $application = Application::query()->create([
            'reference' => 'APP-TEST-0001',
            'property_id' => $property->id,
            'full_name' => 'Test Applicant',
            'email' => 'applicant@example.com',
            'phone' => '+27 82 111 2222',
            'desired_move_in_date' => now()->addDays(14),
            'status' => Application::STATUS_SUBMITTED,
        ]);

        return [$application, $unit];
    }
}
