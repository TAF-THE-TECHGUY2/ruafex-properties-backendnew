<?php

namespace App\Notifications\Billing;

use App\Models\PaymentSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentDeclinedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly PaymentSubmission $submission,
        private readonly string $paymentUrl,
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

        $mail = (new MailMessage)
            ->subject('Your payment proof needs another update')
            ->greeting('Hi '.($this->submission->submitted_by_name ?: $invoice?->resident_name ?: 'there').',')
            ->line('We reviewed your payment proof but could not approve it yet.')
            ->line('Invoice number: '.($invoice?->invoice_number ?? ''));

        if ($this->submission->review_notes) {
            $mail->line('Review note: '.$this->submission->review_notes);
        }

        return $mail
            ->action('Upload Updated Proof', $this->paymentUrl)
            ->line('Use the secure link above to upload a corrected proof of payment.');
    }
}
