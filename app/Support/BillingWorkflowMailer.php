<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\PaymentSubmission;
use App\Notifications\Billing\InvoiceIssuedNotification;
use App\Notifications\Billing\NewPaymentSubmissionAlertNotification;
use App\Notifications\Billing\PaymentApprovedNotification;
use App\Notifications\Billing\PaymentDeclinedNotification;
use App\Notifications\Billing\PaymentSubmissionReceivedNotification;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;

class BillingWorkflowMailer
{
    public function __construct(
        private readonly BillingPublicLinkFactory $linkFactory,
    ) {}

    public function sendInvoiceIssued(Invoice $invoice): void
    {
        $recipient = $this->normalizeAddress($invoice->resident_email);

        if (! $recipient) {
            return;
        }

        $invoice->loadMissing([
            'property:id,name',
            'unit:id,code,name',
            'tenancy:id,billing_grace_days',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new InvoiceIssuedNotification(
                $invoice,
                $this->linkFactory->paymentPage($invoice),
            ));

        $invoice->forceFill([
            'last_emailed_at' => now(),
        ])->save();
    }

    public function sendPaymentSubmissionReceived(PaymentSubmission $submission): void
    {
        $recipient = $this->submissionRecipient($submission);

        if (! $recipient) {
            return;
        }

        $submission->loadMissing([
            'invoice:id,invoice_number,resident_name,resident_email,billing_month,due_on,total,outstanding_amount,property_id,unit_id',
            'invoice.property:id,name',
            'invoice.unit:id,code,name',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new PaymentSubmissionReceivedNotification($submission));
    }

    public function sendNewPaymentSubmissionAlert(PaymentSubmission $submission): void
    {
        $submission->loadMissing([
            'invoice:id,invoice_number,resident_name,billing_month,due_on,total,outstanding_amount,property_id,unit_id',
            'invoice.property:id,name',
            'invoice.unit:id,code,name',
        ]);

        $invoice = $submission->invoice;

        if (! $invoice) {
            return;
        }

        $adminUrl = rtrim((string) config('app.url'), '/')."/billing/invoices/{$invoice->id}";

        $this->notifyBillingTeam(
            new NewPaymentSubmissionAlertNotification($submission, $adminUrl),
        );
    }

    public function sendPaymentApproved(PaymentSubmission $submission): void
    {
        $recipient = $this->submissionRecipient($submission);

        if (! $recipient) {
            return;
        }

        $submission->loadMissing([
            'invoice:id,invoice_number,resident_name,resident_email,billing_month,due_on,total,outstanding_amount,property_id,unit_id',
            'invoice.property:id,name',
            'invoice.unit:id,code,name',
        ]);

        Notification::route('mail', $recipient)
            ->notify(new PaymentApprovedNotification($submission));
    }

    public function sendPaymentDeclined(PaymentSubmission $submission): void
    {
        $recipient = $this->submissionRecipient($submission);

        if (! $recipient) {
            return;
        }

        $submission->loadMissing([
            'invoice:id,invoice_number,resident_name,resident_email,billing_month,due_on,total,outstanding_amount,property_id,unit_id',
            'invoice.property:id,name',
            'invoice.unit:id,code,name',
        ]);

        $invoice = $submission->invoice;

        if (! $invoice) {
            return;
        }

        Notification::route('mail', $recipient)
            ->notify(new PaymentDeclinedNotification(
                $submission,
                $this->linkFactory->paymentPage($invoice),
            ));
    }

    private function notifyBillingTeam(BaseNotification $notification): void
    {
        collect(config('billing.notifications.team_emails', []))
            ->map(fn (mixed $address): ?string => $this->normalizeAddress(is_string($address) ? $address : null))
            ->filter()
            ->unique()
            ->each(fn (string $recipient) => Notification::route('mail', $recipient)->notify(clone $notification));
    }

    private function submissionRecipient(PaymentSubmission $submission): ?string
    {
        $submissionEmail = $this->normalizeAddress($submission->submitted_by_email);

        if ($submissionEmail) {
            return $submissionEmail;
        }

        return $this->normalizeAddress($submission->invoice?->resident_email);
    }

    private function normalizeAddress(?string $address): ?string
    {
        $address = trim((string) $address);

        return $address !== '' ? $address : null;
    }
}
