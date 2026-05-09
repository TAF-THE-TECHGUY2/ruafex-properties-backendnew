<?php

namespace App\Notifications\Billing;

use App\Models\PaymentSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentApprovedNotification extends Notification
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
        $approvedAmount = (float) ($this->submission->approved_amount ?? $this->submission->amount_claimed ?? 0);

        $mail = (new MailMessage)
            ->subject('Your payment has been approved')
            ->greeting('Hi '.($this->submission->submitted_by_name ?: $invoice?->resident_name ?: 'there').',')
            ->line('Your payment proof has been reviewed and approved.')
            ->line('Invoice number: '.($invoice?->invoice_number ?? ''));

        if ($approvedAmount > 0) {
            $mail->line('Approved amount: R'.number_format($approvedAmount, 2));
        }

        if ($invoice && (float) $invoice->outstanding_amount > 0) {
            $mail->line('Remaining outstanding balance: R'.number_format((float) $invoice->outstanding_amount, 2));
        } else {
            $mail->line('This invoice is now fully settled.');
        }

        return $mail;
    }
}
