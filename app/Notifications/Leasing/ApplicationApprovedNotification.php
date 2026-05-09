<?php

namespace App\Notifications\Leasing;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationApprovedNotification extends Notification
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
            ->subject("Your application {$this->application->reference} was approved")
            ->greeting("Hi {$this->application->full_name},")
            ->line("Great news. Your application for {$propertyName} has been approved.");

        if ($unitLabel) {
            $mail->line("Reserved unit: {$unitLabel}.");
        }

        $mail->line('Our team will send your lease packet next so you can review and sign it.');

        if ($supportEmail !== '') {
            $mail
                ->line("If you have questions, contact {$supportName} at {$supportEmail}.")
                ->action(
                    'Contact leasing',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Approved application {$this->application->reference}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
