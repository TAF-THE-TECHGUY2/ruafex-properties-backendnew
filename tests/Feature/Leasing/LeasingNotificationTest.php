<?php

namespace Tests\Feature\Leasing;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\Leasing\ApplicationApprovedNotification;
use App\Notifications\Leasing\ApplicationDeclinedNotification;
use App\Notifications\Leasing\DocumentUpdateRequestedNotification;
use App\Notifications\Leasing\LeasePacketSentNotification;
use App\Notifications\Leasing\MoveInCompletedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LeasingNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_requesting_a_document_update_emails_the_applicant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $document] = $this->makeApplicationFixture();

        Notification::fake();

        $this->actingAs($admin)->patch(
            route('leasing.applications.documents.needs-update', [$application, $document]),
        );

        Notification::assertSentOnDemand(
            DocumentUpdateRequestedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $application->email,
        );
    }

    public function test_approving_an_application_emails_the_applicant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $document] = $this->makeApplicationFixture();
        $unit = Unit::query()->create([
            'property_id' => $application->property_id,
            'code' => 'B105',
            'name' => 'Review Loft B105',
            'monthly_rent' => 9300,
            'deposit_amount' => 9300,
            'status' => Unit::STATUS_VACANT,
        ]);

        $document->forceFill([
            'verification_status' => ApplicationDocument::STATUS_VERIFIED,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ])->save();

        $this->actingAs($admin)->patch(
            route('leasing.applications.reserve-unit', $application),
            ['unit_id' => $unit->id],
        );

        Notification::fake();

        $this->actingAs($admin)->patch(route('leasing.applications.approve', $application));

        Notification::assertSentOnDemand(
            ApplicationApprovedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $application->email,
        );
    }

    public function test_declining_an_application_emails_the_applicant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application] = $this->makeApplicationFixture();

        Notification::fake();

        $this->actingAs($admin)->patch(
            route('leasing.applications.decline', $application),
            ['reason' => 'The file was incomplete and timed out.'],
        );

        Notification::assertSentOnDemand(
            ApplicationDeclinedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $application->email,
        );
    }

    public function test_sending_a_lease_packet_emails_the_resident(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [, , $tenancy] = $this->makeTenancyFixture();

        Notification::fake();

        $this->actingAs($admin)->patch(route('leasing.tenancies.send-lease', $tenancy));

        Notification::assertSentOnDemand(
            LeasePacketSentNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $tenancy->resident_email,
        );
    }

    public function test_completing_move_in_emails_the_resident(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [, $lease, $tenancy] = $this->makeTenancyFixture();

        $this->actingAs($admin)->patch(route('leasing.tenancies.send-lease', $tenancy));
        $this->actingAs($admin)->patch(route('leasing.tenancies.mark-signed', $tenancy));

        $lease->refresh();
        $this->assertSame(Lease::STATUS_SIGNED, $lease->status);

        Notification::fake();

        $this->actingAs($admin)->patch(
            route('leasing.tenancies.complete-move-in', $tenancy),
            ['move_in_date' => now()->toDateString()],
        );

        Notification::assertSentOnDemand(
            MoveInCompletedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $tenancy->resident_email,
        );
    }

    /**
     * @return array{0: Application, 1: ApplicationDocument}
     */
    private function makeApplicationFixture(): array
    {
        $property = Property::query()->create([
            'name' => 'Braam Campus Living',
            'slug' => 'braam-campus-living',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '18 Jorissen Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $application = Application::query()->create([
            'reference' => 'APP-MAIL-0001',
            'property_id' => $property->id,
            'full_name' => 'Notification Test',
            'email' => 'notifications@example.com',
            'phone' => '+27 82 555 0101',
            'status' => Application::STATUS_UNDER_REVIEW,
        ]);

        $document = ApplicationDocument::query()->create([
            'application_id' => $application->id,
            'document_type' => 'proof_of_income',
            'label' => 'Proof of Income',
            'file_path' => 'demo/proof-of-income.pdf',
            'original_name' => 'proof-of-income.pdf',
            'mime_type' => 'application/pdf',
            'verification_status' => ApplicationDocument::STATUS_VERIFIED,
        ]);

        return [$application, $document];
    }

    /**
     * @return array{0: Application, 1: Lease, 2: Tenancy}
     */
    private function makeTenancyFixture(): array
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
            'reference' => 'APP-MAIL-0002',
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'full_name' => 'Resident Notification',
            'email' => 'resident@example.com',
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

        return [$application, $lease, $tenancy];
    }
}
