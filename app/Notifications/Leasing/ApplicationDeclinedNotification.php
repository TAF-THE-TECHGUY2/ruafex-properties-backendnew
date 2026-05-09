<?php

namespace App\Notifications\Leasing;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationDeclinedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Application $application,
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
        $propertyName = $this->application->property?->name ?? 'your selected property';
        $supportEmail = trim((string) config('leasing.support.email'));
        $supportName = config('leasing.support.name', config('app.name'));

        $mail = (new MailMessage)
            ->subject("Update on your application {$this->application->reference}")
            ->greeting("Hi {$this->application->full_name},")
            ->line("Thank you for your interest in {$propertyName}.")
            ->line('We are sorry to let you know that we are unable to move forward with this application at this time.');

        if ($this->application->decline_reason) {
            $mail->line("Leasing team note: {$this->application->decline_reason}");
        }

        if ($supportEmail !== '') {
            $mail
                ->line("If you would like to speak with {$supportName}, contact {$supportEmail}.")
                ->action(
                    'Contact leasing',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Application update {$this->application->reference}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
