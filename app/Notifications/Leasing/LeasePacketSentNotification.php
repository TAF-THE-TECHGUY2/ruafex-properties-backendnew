<?php

namespace App\Notifications\Leasing;

use App\Models\Tenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeasePacketSentNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $propertyName = $this->tenancy->property?->name ?? 'your property';
        $unitLabel = $this->tenancy->unit?->code ?: $this->tenancy->unit?->name ?: 'your unit';
        $supportEmail = trim((string) config('leasing.support.email'));
        $supportName = config('leasing.support.name', config('app.name'));

        $mail = (new MailMessage)
            ->subject('Your lease packet is ready')
            ->greeting("Hi {$this->tenancy->resident_name},")
            ->line("Your lease packet for {$propertyName} ({$unitLabel}) is ready for signature.")
            ->line('Our leasing team has moved your file into signature tracking.');

        if ($this->tenancy->lease?->starts_on) {
            $mail->line('Lease start date: '.$this->tenancy->lease->starts_on->toFormattedDateString().'.');
        }

        if ($this->tenancy->lease?->rent_amount) {
            $mail->line('Monthly rent: R'.number_format((float) $this->tenancy->lease->rent_amount, 2).'.');
        }

        if ($this->tenancy->lease?->deposit_amount) {
            $mail->line('Deposit: R'.number_format((float) $this->tenancy->lease->deposit_amount, 2).'.');
        }

        if ($supportEmail !== '') {
            $mail
                ->line("Questions? Contact {$supportName} at {$supportEmail}.")
                ->action(
                    'Contact leasing',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Lease support for {$propertyName} {$unitLabel}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
