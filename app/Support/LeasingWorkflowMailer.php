<?php

namespace App\Support;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Tenancy;
use App\Notifications\Leasing\ApplicationApprovedNotification;
use App\Notifications\Leasing\ApplicationDeclinedNotification;
use App\Notifications\Leasing\ApplicationSubmittedNotification;
use App\Notifications\Leasing\DocumentUpdateRequestedNotification;
use App\Notifications\Leasing\DocumentUploadedConfirmationNotification;
use App\Notifications\Leasing\LeasePacketSentNotification;
use App\Notifications\Leasing\MoveInCompletedNotification;
use App\Notifications\Leasing\NewApplicationAlertNotification;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;

class LeasingWorkflowMailer
{
    public function sendApplicationSubmitted(Application $application): void
    {
        $recipient = $this->normalizeAddress($application->email);

        if (! $recipient) {
            return;
        }

        $application->loadMissing([
            'property:id,name',
            'unit:id,code,name',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new ApplicationSubmittedNotification($application));
    }

    public function sendNewApplicationAlert(Application $application): void
    {
        $application->loadMissing([
            'property:id,name',
            'unit:id,code,name',
        ]);

        $this->notifyLeasingTeam(new NewApplicationAlertNotification($application));
    }

    public function sendApplicationApproved(Application $application): void
    {
        $recipient = $this->normalizeAddress($application->email);

        if (! $recipient) {
            return;
        }

        $application->loadMissing([
            'property:id,name',
            'unit:id,code,name',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new ApplicationApprovedNotification($application));
    }

    public function sendApplicationDeclined(Application $application): void
    {
        $recipient = $this->normalizeAddress($application->email);

        if (! $recipient) {
            return;
        }

        $application->loadMissing([
            'property:id,name',
            'unit:id,code,name',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new ApplicationDeclinedNotification($application));
    }

    public function sendDocumentUploadedConfirmation(Application $application, ApplicationDocument $document): void
    {
        $recipient = $this->normalizeAddress($application->email);

        if (! $recipient) {
            return;
        }

        $application->loadMissing('property:id,name');

        Notification::route('mail', $recipient)
            ->notify(new DocumentUploadedConfirmationNotification($application, $document));
    }

    public function sendDocumentUpdateRequested(Application $application, ApplicationDocument $document): void
    {
        $recipient = $this->normalizeAddress($application->email);

        if (! $recipient) {
            return;
        }

        $application->loadMissing('property:id,name');

        Notification::route('mail', $recipient)
            ->notify(new DocumentUpdateRequestedNotification($application, $document));
    }

    public function sendLeasePacketSent(Tenancy $tenancy): void
    {
        $recipient = $this->normalizeAddress($tenancy->resident_email);

        if (! $recipient) {
            return;
        }

        $tenancy->loadMissing([
            'property:id,name',
            'unit:id,code,name',
            'lease:id,application_id,status,starts_on,rent_amount,deposit_amount',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new LeasePacketSentNotification($tenancy));
    }

    public function sendMoveInCompleted(Tenancy $tenancy): void
    {
        $recipient = $this->normalizeAddress($tenancy->resident_email);

        if (! $recipient) {
            return;
        }

        $tenancy->loadMissing([
            'property:id,name',
            'unit:id,code,name',
            'lease:id,status,starts_on,rent_amount,deposit_amount',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new MoveInCompletedNotification($tenancy));
    }

    private function notifyLeasingTeam(BaseNotification $notification): void
    {
        collect(config('leasing.notifications.team_emails', []))
            ->map(fn (mixed $address): ?string => $this->normalizeAddress(is_string($address) ? $address : null))
            ->filter()
            ->unique()
            ->each(fn (string $recipient) => Notification::route('mail', $recipient)->notify(clone $notification));
    }

    private function normalizeAddress(?string $address): ?string
    {
        $address = trim((string) $address);

        return $address !== '' ? $address : null;
    }
}
