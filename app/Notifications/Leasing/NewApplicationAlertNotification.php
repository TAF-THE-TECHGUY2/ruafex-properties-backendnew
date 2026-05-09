<?php

namespace App\Notifications\Leasing;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewApplicationAlertNotification extends Notification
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
        $propertyName = $this->application->property?->name ?? 'Unknown property';
        $unitLabel = $this->application->unit?->code ?: $this->application->unit?->name;
        $applicationUrl = $this->application->getKey()
            ? url('/leasing/applications/'.$this->application->getKey())
            : url('/leasing/applications');

        $mail = (new MailMessage)
            ->subject("New application received: {$this->application->reference}")
            ->greeting('Leasing team,')
            ->line("A new application has been submitted for {$propertyName}.")
            ->line("Applicant: {$this->application->full_name}")
            ->line("Email: {$this->application->email}")
            ->line("Phone: {$this->application->phone}");

        if ($unitLabel) {
            $mail->line("Requested unit: {$unitLabel}");
        }

        if ($this->application->desired_move_in_date) {
            $mail->line('Requested move-in date: '.$this->application->desired_move_in_date->toFormattedDateString());
        }

        if ($this->application->source) {
            $mail->line("Source: {$this->application->source}");
        }

        return $mail
            ->action('Open application', $applicationUrl)
            ->salutation((string) config('app.name'));
    }
}
