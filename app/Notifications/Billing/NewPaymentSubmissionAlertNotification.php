<?php

namespace App\Notifications\Billing;

use App\Models\PaymentSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewPaymentSubmissionAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly PaymentSubmission $submission,
        private readonly string $adminUrl,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = $this->submission->invoice;
        $residentName = $invoice?->resident_name ?? $this->submission->submitted_by_name ?? 'Resident';
        $propertyName = $invoice?->property?->name ?? 'property';
        $unitLabel = $invoice?->unit?->code ?: $invoice?->unit?->name ?: 'unit';

        $mail = (new MailMessage)
            ->subject('New payment proof submitted')
            ->greeting('Billing team,')
            ->line("{$residentName} submitted payment proof for {$propertyName} ({$unitLabel}).")
            ->line('Invoice number: '.($invoice?->invoice_number ?? ''))
            ->action('Review Submission', $this->adminUrl);

        if ($this->submission->payment_reference) {
            $mail->line('Reference: '.$this->submission->payment_reference);
        }

        return $mail;
    }
}
