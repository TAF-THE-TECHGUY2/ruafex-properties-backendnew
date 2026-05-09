<?php

namespace App\Notifications\Leasing;

use App\Models\Application;
use App\Models\ApplicationDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentUploadedConfirmationNotification extends Notification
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
            ->subject("We received your {$documentLabel}")
            ->greeting("Hi {$this->application->full_name},")
            ->line("We received your {$documentLabel} for application {$this->application->reference} at {$propertyName}.");

        if ($this->document->original_name) {
            $mail->line("Uploaded file: {$this->document->original_name}.");
        }

        $mail->line('Our leasing team will review it and let you know if anything else is needed.');

        if ($supportEmail !== '') {
            $mail
                ->line("Questions? Contact {$supportName} at {$supportEmail}.")
                ->action(
                    'Contact leasing',
                    'mailto:'.$supportEmail.'?subject='.rawurlencode("Document update for {$this->application->reference}"),
                );
        }

        return $mail->salutation((string) config('app.name'));
    }
}
