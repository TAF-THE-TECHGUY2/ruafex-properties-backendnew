<?php

namespace App\Notifications\Billing;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceIssuedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Invoice $invoice,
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
        $propertyName = $this->invoice->property?->name ?? 'your property';
        $unitLabel = $this->invoice->unit?->code ?: $this->invoice->unit?->name ?: 'your unit';
        $billingMonth = optional($this->invoice->billing_month)->format('F Y') ?? 'this month';

        return (new MailMessage)
            ->subject("Your {$billingMonth} rental invoice is ready")
            ->greeting("Hi {$this->invoice->resident_name},")
            ->line("Your {$billingMonth} invoice for {$propertyName} ({$unitLabel}) is now available.")
            ->line('Invoice number: '.$this->invoice->invoice_number)
            ->line('Amount due: R'.number_format((float) $this->invoice->outstanding_amount, 2))
            ->line('Due date: '.optional($this->invoice->due_on)->toFormattedDateString())
            ->action('Upload Proof of Payment', $this->paymentUrl)
            ->line('Use the secure link above to upload your proof of payment and reference number.');
    }
}
