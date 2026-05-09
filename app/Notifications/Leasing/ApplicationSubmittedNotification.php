<?php

namespace App\Notifications\Leasing;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationSubmittedNotification extends Notification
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
        $unitLabel = $this->application->unit?->code ?: $this->application->unit?->name;
        $supportEmail = trim((string) config('leasing.support.email'));
        $supportName = config('leasing.support.name', config('app.name'));

        $mail = (new MailMessage)
            ->subject("We received your application {$this->application->reference}")
            ->greeting("Hi {$this->application->full_name},")
            ->line("Thanks for applying to {$propertyName}.")
            ->line("Your application reference is {$this->application->reference}.");

        if ($unitLabel) {
            $mail->line("Preferred unit: {$unitLabel}.");
        }

        if ($this->application->desired_move_in_date) {
            $mail->line('Requested move-in date: '.$this->application->desired_move_in_date->toFormattedDateString().'.');
        }

        $mail->line('Our leasing team will review your submission and contact you if anything else is needed.');

        if ($supportEmail !== '') {
            $mail
                ->line("Questions? Contact {$supportName} at {$supportEmail}.")
                ->action(
                    'Contact leasing',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Question about application {$this->application->reference}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
