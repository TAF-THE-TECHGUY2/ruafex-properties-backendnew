<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\InvoiceLineItem;
use App\Models\Lease;
use App\Models\PaymentSubmission;
use App\Models\Property;
use App\Models\RoomType;
use App\Models\Tenancy;
use App\Models\TenancyRecurringCharge;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\Billing\InvoiceIssuedNotification;
use App\Notifications\Billing\NewPaymentSubmissionAlertNotification;
use App\Notifications\Billing\PaymentApprovedNotification;
use App\Notifications\Billing\PaymentDeclinedNotification;
use App\Notifications\Billing\PaymentSubmissionReceivedNotification;
use App\Support\BillingPublicLinkFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_generate_monthly_invoices_from_tenancy_charges(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$tenancy] = $this->makeTenancyFixture();

        Notification::fake();

        $response = $this->actingAs($admin)->post(route('billing.invoices.generate'), [
            'month' => now()->format('Y-m'),
        ]);

        $response->assertRedirect(route('billing.invoices.index', [
            'month' => now()->format('Y-m'),
        ], false));

        $invoice = Invoice::query()->firstOrFail();

        $this->assertSame($tenancy->id, $invoice->tenancy_id);
        $this->assertSame('INV-'.now()->format('Ym').'-T'.str_pad((string) $tenancy->id, 4, '0', STR_PAD_LEFT), $invoice->invoice_number);
        $this->assertSame(3, TenancyRecurringCharge::query()->where('tenancy_id', $tenancy->id)->count());
        $this->assertSame(3, InvoiceLineItem::query()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(12950.0, (float) $invoice->total);
        $this->assertSame(0.0, (float) $invoice->amount_paid);
        $this->assertSame(12950.0, (float) $invoice->outstanding_amount);

        Notification::assertSentOnDemand(
            InvoiceIssuedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $tenancy->resident_email,
        );
    }

    public function test_resident_can_submit_payment_proof_through_signed_link(): void
    {
        config([
            'billing.notifications.team_emails' => ['billing-team@example.com'],
        ]);

        [$tenancy, $invoice] = $this->makeInvoiceFixture();

        Storage::fake('public');
        Notification::fake();

        $submitUrl = app(BillingPublicLinkFactory::class)->paymentSubmit($invoice);

        $response = $this->post($submitUrl, [
            'submitted_by_name' => $tenancy->resident_name,
            'submitted_by_email' => 'payer@example.com',
            'payment_reference' => 'EFT-2026-0414',
            'amount_claimed' => '12950.00',
            'notes' => 'Paid from Capitec account.',
            'files' => [
                UploadedFile::fake()->create('proof.pdf', 120, 'application/pdf'),
            ],
        ]);

        $response->assertRedirect();

        $invoice->refresh();
        $submission = PaymentSubmission::query()->firstOrFail();

        $this->assertSame($invoice->id, $submission->invoice_id);
        $this->assertSame(PaymentSubmission::STATUS_SUBMITTED, $submission->status);
        $this->assertSame(Invoice::STATUS_PENDING_REVIEW, $invoice->status);
        $this->assertCount(1, $submission->files);

        Notification::assertSentOnDemand(
            PaymentSubmissionReceivedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'payer@example.com',
        );

        Notification::assertSentOnDemand(
            NewPaymentSubmissionAlertNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'billing-team@example.com',
        );
    }

    public function test_admin_can_approve_a_payment_submission_and_update_balance(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$tenancy, $invoice, $submission] = $this->makePendingSubmissionFixture();

        Notification::fake();

        $response = $this->actingAs($admin)->patch(
            route('billing.payment-submissions.approve', $submission),
            [
                'approved_amount' => '6000',
                'review_notes' => 'Matched bank reference and cleared partial amount.',
            ],
        );

        $response->assertRedirect(route('billing.invoices.show', $invoice, false));

        $submission->refresh();
        $invoice->refresh();
        $tenancy->refresh();

        $this->assertSame(PaymentSubmission::STATUS_APPROVED, $submission->status);
        $this->assertSame(6000.0, (float) $submission->approved_amount);
        $this->assertSame(Invoice::STATUS_PARTIAL, $invoice->status);
        $this->assertSame(6950.0, (float) $invoice->outstanding_amount);
        $this->assertSame(6950.0, (float) $tenancy->balance);

        Notification::assertSentOnDemand(
            PaymentApprovedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $submission->submitted_by_email,
        );
    }

    public function test_admin_can_decline_a_payment_submission_and_email_the_resident(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [, $invoice, $submission] = $this->makePendingSubmissionFixture();

        Notification::fake();

        $response = $this->actingAs($admin)->patch(
            route('billing.payment-submissions.decline', $submission),
            [
                'review_notes' => 'The uploaded proof did not show the transfer reference clearly enough.',
            ],
        );

        $response->assertRedirect(route('billing.invoices.show', $invoice, false));

        $submission->refresh();
        $invoice->refresh();

        $this->assertSame(PaymentSubmission::STATUS_DECLINED, $submission->status);
        $this->assertSame(Invoice::STATUS_DECLINED, $invoice->status);

        Notification::assertSentOnDemand(
            PaymentDeclinedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $submission->submitted_by_email,
        );
    }

    public function test_billing_workspace_renders_overdue_summary(): void
    {
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [, $invoice] = $this->makeInvoiceFixture([
            'status' => Invoice::STATUS_ISSUED,
            'billing_month' => now()->subMonth()->startOfMonth()->toDateString(),
            'billing_period_start' => now()->subMonth()->startOfMonth()->toDateString(),
            'billing_period_end' => now()->subMonth()->endOfMonth()->toDateString(),
            'issued_on' => now()->subMonth()->startOfMonth()->toDateString(),
            'due_on' => now()->subDays(12)->toDateString(),
        ]);

        $response = $this->actingAs($admin)->get('/billing/invoices');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('billing/invoices/index')
                ->where('summary.overdue', 1)
                ->where('sections.overdue.0.invoiceNumber', $invoice->invoice_number)
            );
    }

    /**
     * @param  array<string, mixed>  $invoiceOverrides
     * @return array{0: Tenancy, 1: Invoice}
     */
    private function makeInvoiceFixture(array $invoiceOverrides = []): array
    {
        [$tenancy] = $this->makeTenancyFixture();

        TenancyRecurringCharge::query()->create([
            'tenancy_id' => $tenancy->id,
            'name' => 'Monthly Rent',
            'code' => 'rent',
            'category' => TenancyRecurringCharge::CATEGORY_RENT,
            'amount' => 12000,
            'billing_frequency' => TenancyRecurringCharge::FREQUENCY_MONTHLY,
            'is_mandatory' => true,
            'is_active' => true,
            'sort_order' => 0,
            'source' => 'lease',
            'source_reference' => 'rent',
        ]);

        TenancyRecurringCharge::query()->create([
            'tenancy_id' => $tenancy->id,
            'name' => 'WiFi Service',
            'code' => 'wifi',
            'category' => TenancyRecurringCharge::CATEGORY_SERVICE,
            'amount' => 450,
            'billing_frequency' => TenancyRecurringCharge::FREQUENCY_MONTHLY,
            'is_mandatory' => true,
            'is_active' => true,
            'sort_order' => 1,
            'source' => 'room_type_template',
            'source_reference' => 'wifi',
        ]);

        TenancyRecurringCharge::query()->create([
            'tenancy_id' => $tenancy->id,
            'name' => 'Parking',
            'code' => 'parking',
            'category' => TenancyRecurringCharge::CATEGORY_PARKING,
            'amount' => 500,
            'billing_frequency' => TenancyRecurringCharge::FREQUENCY_MONTHLY,
            'is_mandatory' => false,
            'is_active' => true,
            'sort_order' => 2,
            'source' => 'room_type_template',
            'source_reference' => 'parking',
        ]);

        $invoice = Invoice::query()->create(array_merge([
            'tenancy_id' => $tenancy->id,
            'property_id' => $tenancy->property_id,
            'unit_id' => $tenancy->unit_id,
            'invoice_number' => 'INV-202604-T'.str_pad((string) $tenancy->id, 4, '0', STR_PAD_LEFT),
            'resident_name' => $tenancy->resident_name,
            'resident_email' => $tenancy->resident_email,
            'billing_month' => now()->startOfMonth()->toDateString(),
            'billing_period_start' => now()->startOfMonth()->toDateString(),
            'billing_period_end' => now()->endOfMonth()->toDateString(),
            'issued_on' => now()->startOfMonth()->toDateString(),
            'due_on' => now()->startOfMonth()->addDays(6)->toDateString(),
            'status' => Invoice::STATUS_ISSUED,
            'subtotal' => 12950,
            'total' => 12950,
            'amount_paid' => 0,
            'outstanding_amount' => 12950,
        ], $invoiceOverrides));

        foreach ([
            ['label' => 'Monthly Rent', 'total' => 12000],
            ['label' => 'WiFi Service', 'total' => 450],
            ['label' => 'Parking', 'total' => 500],
        ] as $index => $item) {
            $invoice->lineItems()->create([
                'label' => $item['label'],
                'quantity' => 1,
                'unit_amount' => $item['total'],
                'total_amount' => $item['total'],
                'sort_order' => $index,
            ]);
        }

        return [$tenancy, $invoice];
    }

    /**
     * @return array{0: Tenancy, 1: Invoice, 2: PaymentSubmission}
     */
    private function makePendingSubmissionFixture(): array
    {
        [$tenancy, $invoice] = $this->makeInvoiceFixture([
            'status' => Invoice::STATUS_PENDING_REVIEW,
        ]);

        $submission = PaymentSubmission::query()->create([
            'invoice_id' => $invoice->id,
            'submitted_by_name' => $tenancy->resident_name,
            'submitted_by_email' => 'payer@example.com',
            'payment_reference' => 'EFT-1000',
            'amount_claimed' => 6000,
            'notes' => 'Partial payment for the current month.',
            'status' => PaymentSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        return [$tenancy, $invoice, $submission];
    }

    /**
     * @return array{0: Tenancy, 1: Lease, 2: Unit}
     */
    private function makeTenancyFixture(): array
    {
        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'marketing_status' => Property::MARKETING_STATUS_ACTIVE,
            'address_line_1' => '12 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $roomType = RoomType::query()->create([
            'name' => 'Premium Loft',
            'beds' => 1,
            'baths' => 1,
            'area_sqm' => 48,
            'base_price' => 12000,
            'charges' => [
                ['label' => 'WiFi Service', 'amount' => 450, 'category' => 'service'],
                ['label' => 'Parking', 'amount' => 500, 'category' => 'parking', 'required' => false],
            ],
            'is_active' => true,
        ]);

        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'room_type_id' => $roomType->id,
            'code' => 'A103',
            'name' => 'Skyline Loft',
            'monthly_rent' => 12000,
            'deposit_amount' => 12000,
            'status' => Unit::STATUS_OCCUPIED,
        ]);

        $lease = Lease::query()->create([
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'resident_name' => 'Thando Nkosi',
            'resident_email' => 'thando@example.com',
            'resident_phone' => '+27 82 000 0004',
            'status' => Lease::STATUS_ACTIVE,
            'rent_amount' => 12000,
            'deposit_amount' => 12000,
            'starts_on' => now()->subMonths(2)->startOfMonth(),
        ]);

        $tenancy = Tenancy::query()->create([
            'lease_id' => $lease->id,
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'resident_name' => 'Thando Nkosi',
            'resident_email' => 'thando@example.com',
            'resident_phone' => '+27 82 000 0004',
            'status' => Tenancy::STATUS_ACTIVE,
            'move_in_date' => now()->subMonths(2)->startOfMonth(),
            'billing_day_of_month' => 7,
            'billing_grace_days' => 3,
            'monthly_rent' => 12000,
            'deposit_held' => 12000,
            'balance' => 0,
        ]);

        return [$tenancy, $lease, $unit];
    }
}
