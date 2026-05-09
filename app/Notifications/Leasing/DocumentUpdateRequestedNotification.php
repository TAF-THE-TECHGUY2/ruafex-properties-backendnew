<?php

namespace App\Notifications\Leasing;

use App\Models\Application;
use App\Models\ApplicationDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentUpdateRequestedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Application $application,
        private readonly ApplicationDocument $document,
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
        $documentLabel = $this->document->label ?: 'document';
        $supportEmail = trim((string) config('leasing.support.email'));
        $supportName = config('leasing.support.name', config('app.name'));

        $mail = (new MailMessage)
            ->subject("Action needed: update your {$documentLabel}")
            ->greeting("Hi {$this->application->full_name},")
            ->line("We reviewed your application {$this->application->reference} for {$propertyName}.")
            ->line("Please upload an updated {$documentLabel} so we can keep the review moving.");

        if ($this->document->original_name) {
            $mail->line("Current file on record: {$this->document->original_name}.");
        }

        if ($this->application->desired_move_in_date) {
            $mail->line('Preferred move-in date: '.$this->application->desired_move_in_date->toFormattedDateString().'.');
        }

        $mail->line('Your application is now waiting on this updated document.');

        if ($supportEmail !== '') {
            $mail
                ->line("If you need help, contact {$supportName} at {$supportEmail}.")
                ->action(
                    'Contact leasing',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Help with application {$this->application->reference}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
