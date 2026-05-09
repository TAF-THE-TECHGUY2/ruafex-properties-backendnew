<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsiteSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->present(WebsiteSetting::singleton()));
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'homepageHeading' => ['nullable', 'string', 'max:255'],
            'homepageSubheading' => ['nullable', 'string'],
            'contactEmail' => ['nullable', 'email:rfc', 'max:255'],
            'phoneNumber' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string'],
            'facebookUrl' => ['nullable', 'string', 'max:255'],
            'instagramUrl' => ['nullable', 'string', 'max:255'],
            'linkedinUrl' => ['nullable', 'string', 'max:255'],
            'xUrl' => ['nullable', 'string', 'max:255'],
            'youtubeUrl' => ['nullable', 'string', 'max:255'],
            'leaseEmailSubject' => ['nullable', 'string', 'max:255'],
            'leaseEmailBody' => ['nullable', 'string'],
            'leaseEmailFromName' => ['nullable', 'string', 'max:120'],
            'leaseEmailFromAddress' => ['nullable', 'email:rfc', 'max:255'],
            'leaseEmailCc' => ['nullable', 'string', 'max:512'],
            'leaseEmailBcc' => ['nullable', 'string', 'max:512'],
            'paymentLink' => ['nullable', 'string', 'max:255'],
            'bankName' => ['nullable', 'string', 'max:120'],
            'bankAccountName' => ['nullable', 'string', 'max:120'],
            'bankAccountNumber' => ['nullable', 'string', 'max:120'],
            'bankBranchCode' => ['nullable', 'string', 'max:120'],
            'bankReferenceFormat' => ['nullable', 'string', 'max:120'],
            'paymentEmailSubject' => ['nullable', 'string', 'max:255'],
            'paymentEmailBody' => ['nullable', 'string'],
            'paymentEmailFromName' => ['nullable', 'string', 'max:120'],
            'paymentEmailFromAddress' => ['nullable', 'email:rfc', 'max:255'],
            'paymentEmailCc' => ['nullable', 'string', 'max:512'],
            'paymentEmailBcc' => ['nullable', 'string', 'max:512'],
        ]);

        $settings = WebsiteSetting::singleton();
        $map = [
            'homepageHeading' => 'homepage_heading',
            'homepageSubheading' => 'homepage_subheading',
            'contactEmail' => 'contact_email',
            'phoneNumber' => 'phone_number',
            'address' => 'address',
            'facebookUrl' => 'facebook_url',
            'instagramUrl' => 'instagram_url',
            'linkedinUrl' => 'linkedin_url',
            'xUrl' => 'x_url',
            'youtubeUrl' => 'youtube_url',
            'leaseEmailSubject' => 'lease_email_subject',
            'leaseEmailBody' => 'lease_email_body',
            'leaseEmailFromName' => 'lease_email_from_name',
            'leaseEmailFromAddress' => 'lease_email_from_address',
            'leaseEmailCc' => 'lease_email_cc',
            'leaseEmailBcc' => 'lease_email_bcc',
            'paymentLink' => 'payment_link',
            'bankName' => 'bank_name',
            'bankAccountName' => 'bank_account_name',
            'bankAccountNumber' => 'bank_account_number',
            'bankBranchCode' => 'bank_branch_code',
            'bankReferenceFormat' => 'bank_reference_format',
            'paymentEmailSubject' => 'payment_email_subject',
            'paymentEmailBody' => 'payment_email_body',
            'paymentEmailFromName' => 'payment_email_from_name',
            'paymentEmailFromAddress' => 'payment_email_from_address',
            'paymentEmailCc' => 'payment_email_cc',
            'paymentEmailBcc' => 'payment_email_bcc',
        ];

        $update = [];
        foreach ($map as $apiKey => $column) {
            if (array_key_exists($apiKey, $validated)) {
                $update[$column] = $validated[$apiKey];
            }
        }

        if (! empty($update)) {
            $settings->forceFill($update)->save();
        }

        return response()->json($this->present($settings->fresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(WebsiteSetting $s): array
    {
        return [
            'homepageHeading' => $s->homepage_heading,
            'homepageSubheading' => $s->homepage_subheading,
            'contactEmail' => $s->contact_email,
            'phoneNumber' => $s->phone_number,
            'address' => $s->address,
            'socialLinks' => array_filter([
                'facebook' => $s->facebook_url,
                'instagram' => $s->instagram_url,
                'linkedin' => $s->linkedin_url,
                'x' => $s->x_url,
                'youtube' => $s->youtube_url,
            ]),
            'leaseEmail' => [
                'subject' => $s->lease_email_subject ?: WebsiteSetting::DEFAULT_LEASE_EMAIL_SUBJECT,
                'body' => $s->lease_email_body ?: WebsiteSetting::DEFAULT_LEASE_EMAIL_BODY,
                'fromName' => $s->lease_email_from_name,
                'fromAddress' => $s->lease_email_from_address,
                'cc' => $s->lease_email_cc,
                'bcc' => $s->lease_email_bcc,
                'mergeFields' => [
                    'applicantName', 'applicantEmail', 'applicantPhone',
                    'propertyName', 'propertyAddress', 'unitCode',
                    'rent', 'deposit', 'startsOn', 'reference',
                    'contactEmail', 'appName',
                ],
            ],
            'bankDetails' => [
                'paymentLink' => $s->payment_link,
                'bankName' => $s->bank_name,
                'accountName' => $s->bank_account_name,
                'accountNumber' => $s->bank_account_number,
                'branchCode' => $s->bank_branch_code,
                'referenceFormat' => $s->bank_reference_format ?: WebsiteSetting::DEFAULT_BANK_REFERENCE_FORMAT,
            ],
            'paymentEmail' => [
                'subject' => $s->payment_email_subject ?: WebsiteSetting::DEFAULT_PAYMENT_EMAIL_SUBJECT,
                'body' => $s->payment_email_body ?: WebsiteSetting::DEFAULT_PAYMENT_EMAIL_BODY,
                'fromName' => $s->payment_email_from_name,
                'fromAddress' => $s->payment_email_from_address,
                'cc' => $s->payment_email_cc,
                'bcc' => $s->payment_email_bcc,
                'mergeFields' => [
                    'tenantName', 'tenantEmail', 'tenantPhone',
                    'propertyName', 'propertyAddress', 'unitCode',
                    'monthlyRent', 'billingMonth', 'paymentLink',
                    'bankName', 'bankAccountName', 'bankAccountNumber',
                    'bankBranchCode', 'paymentReference', 'contactEmail', 'appName',
                ],
            ],
        ];
    }
}
