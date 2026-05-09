<?php

namespace App\Mail;

use App\Models\Tenancy;
use App\Models\WebsiteSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class PaymentRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $resolvedSubject;

    public string $resolvedBody;

    /**
     * @param  array<string, string|null>  $overrides
     */
    public function __construct(
        public Tenancy $tenancy,
        public array $overrides = [],
    ) {
        $settings = WebsiteSetting::singleton();
        $merge = $this->mergeFields($tenancy, $settings);

        $subjectTemplate = $overrides['subject']
            ?? $settings->payment_email_subject
            ?? WebsiteSetting::DEFAULT_PAYMENT_EMAIL_SUBJECT;

        $bodyTemplate = $overrides['body']
            ?? $settings->payment_email_body
            ?? WebsiteSetting::DEFAULT_PAYMENT_EMAIL_BODY;

        $this->resolvedSubject = $this->applyMerge($subjectTemplate, $merge);
        $this->resolvedBody = $this->applyMerge($bodyTemplate, $merge);
    }

    public function envelope(): Envelope
    {
        $settings = WebsiteSetting::singleton();

        $fromAddress = $this->overrides['fromAddress']
            ?? $settings->payment_email_from_address
            ?? $settings->lease_email_from_address
            ?? config('mail.from.address');
        $fromName = $this->overrides['fromName']
            ?? $settings->payment_email_from_name
            ?? $settings->lease_email_from_name
            ?? config('mail.from.name');

        $cc = $this->parseAddresses($this->overrides['cc'] ?? $settings->payment_email_cc);
        $bcc = $this->parseAddresses($this->overrides['bcc'] ?? $settings->payment_email_bcc);

        return new Envelope(
            from: new Address((string) $fromAddress, (string) $fromName),
            to: [new Address($this->tenancy->resident_email, $this->tenancy->resident_name ?: $this->tenancy->resident_email)],
            cc: $cc,
            bcc: $bcc,
            subject: $this->resolvedSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.payment-request-text',
            with: ['body' => $this->resolvedBody],
        );
    }

    /**
     * @return array<string, string>
     */
    private function mergeFields(Tenancy $tenancy, WebsiteSetting $settings): array
    {
        $unit = $tenancy->unit;
        $property = $tenancy->property;
        $tenantName = $tenancy->resident_name ?: 'there';
        $propertyToken = strtoupper((string) Str::of($property?->slug ?: $property?->name ?: 'PROPERTY')->slug('_'));
        $unitToken = strtoupper((string) Str::of($unit?->code ?: $unit?->name ?: 'UNIT')->slug('_'));
        $nameToken = strtoupper((string) Str::of($tenantName)->slug('_'));
        $referenceFormat = trim((string) ($settings->bank_reference_format ?: WebsiteSetting::DEFAULT_BANK_REFERENCE_FORMAT));
        $paymentReference = strtr($referenceFormat, [
            'PROPERTY' => $propertyToken,
            'UNIT' => $unitToken,
            'NAME' => $nameToken,
        ]);

        return [
            'tenantName' => $tenantName,
            'tenantEmail' => $tenancy->resident_email ?: '',
            'tenantPhone' => $tenancy->resident_phone ?: '',
            'propertyName' => $property?->name ?: '',
            'propertyAddress' => trim(implode(', ', array_filter([$property?->address_line_1, $property?->city]))),
            'unitCode' => $unit?->code ?: ($unit?->name ?: ''),
            'monthlyRent' => number_format((float) ($tenancy->monthly_rent ?? 0), 2, '.', ','),
            'billingMonth' => Carbon::now()->format('F Y'),
            'paymentLink' => (string) ($settings->payment_link ?? ''),
            'bankName' => (string) ($settings->bank_name ?? ''),
            'bankAccountName' => (string) ($settings->bank_account_name ?? ''),
            'bankAccountNumber' => (string) ($settings->bank_account_number ?? ''),
            'bankBranchCode' => (string) ($settings->bank_branch_code ?? ''),
            'paymentReference' => $paymentReference,
            'contactEmail' => $settings->contact_email ?: config('leasing.support.email', ''),
            'appName' => (string) config('app.name'),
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
