<?php

namespace App\Notifications\Leasing;

use App\Models\Tenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MoveInCompletedNotification extends Notification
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
            ->subject("Welcome to {$propertyName}")
            ->greeting("Hi {$this->tenancy->resident_name},")
            ->line("Your move-in for {$propertyName} ({$unitLabel}) has been completed.")
            ->line('Your tenancy is now active in our system.');

        if ($this->tenancy->move_in_date) {
            $mail->line('Move-in date: '.$this->tenancy->move_in_date->toFormattedDateString().'.');
        }

        if ($this->tenancy->lease?->rent_amount) {
            $mail->line('Current monthly rent: R'.number_format((float) $this->tenancy->lease->rent_amount, 2).'.');
        }

        if ($supportEmail !== '') {
            $mail
                ->line("If you need anything, contact {$supportName} at {$supportEmail}.")
                ->action(
                    'Contact property team',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Resident support for {$propertyName} {$unitLabel}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
