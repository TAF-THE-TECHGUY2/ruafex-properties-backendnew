<?php

namespace Tests\Feature\Leasing;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Property;
use App\Notifications\Leasing\ApplicationSubmittedNotification;
use App\Notifications\Leasing\DocumentUploadedConfirmationNotification;
use App\Notifications\Leasing\NewApplicationAlertNotification;
use App\Support\LeasingWorkflowMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApplicationIntakeNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_emails_the_applicant_when_an_application_is_submitted(): void
    {
        $application = $this->makeApplicationFixture();

        Notification::fake();

        app(LeasingWorkflowMailer::class)->sendApplicationSubmitted($application);

        Notification::assertSentOnDemand(
            ApplicationSubmittedNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $application->email,
        );
    }

    public function test_it_alerts_the_leasing_team_when_a_new_application_arrives(): void
    {
        config()->set('leasing.notifications.team_emails', [
            'team@example.com',
            'ops@example.com',
        ]);

        $application = $this->makeApplicationFixture();

        Notification::fake();

        app(LeasingWorkflowMailer::class)->sendNewApplicationAlert($application);

        Notification::assertSentOnDemand(
            NewApplicationAlertNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'team@example.com',
        );

        Notification::assertSentOnDemand(
            NewApplicationAlertNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === 'ops@example.com',
        );
    }

    public function test_it_confirms_document_uploads_to_the_applicant(): void
    {
        $application = $this->makeApplicationFixture();

        $document = ApplicationDocument::query()->create([
            'application_id' => $application->id,
            'document_type' => 'bank_statement',
            'label' => 'Bank Statement',
            'file_path' => 'demo/bank-statement.pdf',
            'original_name' => 'bank-statement.pdf',
            'mime_type' => 'application/pdf',
            'verification_status' => ApplicationDocument::STATUS_PENDING,
        ]);

        Notification::fake();

        app(LeasingWorkflowMailer::class)->sendDocumentUploadedConfirmation($application, $document);

        Notification::assertSentOnDemand(
            DocumentUploadedConfirmationNotification::class,
            fn (object $notification, array $channels, object $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $application->email,
        );
    }

    private function makeApplicationFixture(): Application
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

        return Application::query()->create([
            'reference' => 'APP-INTAKE-0001',
            'property_id' => $property->id,
            'full_name' => 'Intake Test',
            'email' => 'intake@example.com',
            'phone' => '+27 82 000 1111',
            'desired_move_in_date' => now()->addDays(10),
            'source' => 'Website',
            'status' => Application::STATUS_SUBMITTED,
        ]);
    }
}
