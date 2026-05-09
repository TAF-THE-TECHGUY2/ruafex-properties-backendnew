<?php

namespace App\Mail;

use App\Models\Application;
use App\Models\Lease;
use App\Models\WebsiteSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class LeaseApprovalMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $resolvedSubject;

    public string $resolvedBody;

    /** @var array<int, array{path: string, name?: string|null}> */
    public array $attachmentSpecs = [];

    /**
     * @param  array<string, string|null>  $overrides   subject/body/cc/bcc/fromName/fromAddress
     * @param  array<int, array{path: string, name?: string|null}>  $attachmentSpecs
     */
    public function __construct(
        public Application $application,
        public ?Lease $lease,
        public array $overrides = [],
        array $attachmentSpecs = [],
    ) {
        $this->attachmentSpecs = $attachmentSpecs;
        $settings = WebsiteSetting::singleton();
        $merge = $this->mergeFields($application, $lease, $settings);

        $subjectTemplate = $overrides['subject']
            ?? $settings->lease_email_subject
            ?? WebsiteSetting::DEFAULT_LEASE_EMAIL_SUBJECT;

        $bodyTemplate = $overrides['body']
            ?? $settings->lease_email_body
            ?? WebsiteSetting::DEFAULT_LEASE_EMAIL_BODY;

        $this->resolvedSubject = $this->applyMerge($subjectTemplate, $merge);
        $this->resolvedBody = $this->applyMerge($bodyTemplate, $merge);
    }

    public function envelope(): Envelope
    {
        $settings = WebsiteSetting::singleton();

        $fromAddress = $this->overrides['fromAddress']
            ?? $settings->lease_email_from_address
            ?? config('mail.from.address');
        $fromName = $this->overrides['fromName']
            ?? $settings->lease_email_from_name
            ?? config('mail.from.name');

        $cc = $this->parseAddresses($this->overrides['cc'] ?? $settings->lease_email_cc);
        $bcc = $this->parseAddresses($this->overrides['bcc'] ?? $settings->lease_email_bcc);

        return new Envelope(
            from: new Address((string) $fromAddress, (string) $fromName),
            to: [new Address($this->application->email, $this->application->full_name ?: $this->application->email)],
            cc: $cc,
            bcc: $bcc,
            subject: $this->resolvedSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.lease-approval-text',
            with: ['body' => $this->resolvedBody],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return collect($this->attachmentSpecs)
            ->map(function (array $a) {
                $path = (string) ($a['path'] ?? '');
                if ($path === '') {
                    return null;
                }
                $attachment = str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
                    ? Attachment::fromUrl($path)
                    : Attachment::fromPath($path);
                if (! empty($a['name'])) {
                    $attachment->as($a['name']);
                }

                return $attachment;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function mergeFields(Application $app, ?Lease $lease, WebsiteSetting $settings): array
    {
        $unit = $app->unit;
        $property = $app->property;
        $rent = $lease?->rent_amount ?? $unit?->monthly_rent ?? 0;
        $deposit = $lease?->deposit_amount ?? $unit?->deposit_amount ?? 0;
        $startsOn = $lease?->starts_on ?? $app->desired_move_in_date;

        return [
            'applicantName' => $app->full_name ?: 'there',
            'applicantEmail' => $app->email ?: '',
            'applicantPhone' => $app->phone ?: '',
            'propertyName' => $property?->name ?: '',
            'propertyAddress' => trim(implode(', ', array_filter([$property?->address_line_1, $property?->city]))),
            'unitCode' => $unit?->code ?: ($unit?->name ?: ''),
            'rent' => number_format((float) $rent, 2, '.', ','),
            'deposit' => number_format((float) $deposit, 2, '.', ','),
            'startsOn' => $startsOn ? Carbon::parse($startsOn)->toFormattedDateString() : 'TBC',
            'reference' => $app->reference ?: '',
            'contactEmail' => $settings->contact_email ?: config('leasing.support.email', ''),
            'appName' => config('app.name'),
        ];
    }

    /**
     * @param  array<string, string>  $merge
     */
    private function applyMerge(string $template, array $merge): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/', function ($m) use ($merge) {
            return $merge[$m[1]] ?? $m[0];
        }, $template) ?? $template;
    }

    /**
     * @return array<int, Address>
     */
    private function parseAddresses(?string $raw): array
    {
        if (! $raw) {
            return [];
        }

        return collect(preg_split('/[,;\s]+/', $raw))
            ->map(fn ($e) => trim((string) $e))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->map(fn ($e) => new Address($e))
            ->values()
            ->all();
    }
}
