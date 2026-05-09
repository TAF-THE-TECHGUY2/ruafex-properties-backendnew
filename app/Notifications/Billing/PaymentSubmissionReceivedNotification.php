<?php

namespace App\Notifications\Billing;

use App\Models\PaymentSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentSubmissionReceivedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly PaymentSubmission $submission,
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
        $propertyName = $invoice?->property?->name ?? 'your property';
        $unitLabel = $invoice?->unit?->code ?: $invoice?->unit?->name ?: 'your unit';

        $mail = (new MailMessage)
            ->subject('We received your proof of payment')
            ->greeting('Hi '.($this->submission->submitted_by_name ?: $invoice?->resident_name ?: 'there').',')
            ->line("We received your payment proof for {$propertyName} ({$unitLabel}).")
            ->line('Invoice number: '.($invoice?->invoice_number ?? ''))
            ->line('Our team will review it and confirm once it has been approved.');

        if ($this->submission->amount_claimed) {
            $mail->line('Submitted amount: R'.number_format((float) $this->submission->amount_claimed, 2));
        }

        if ($this->submission->payment_reference) {
            $mail->line('Reference: '.$this->submission->payment_reference);
        }

        return $mail;
    }
}
