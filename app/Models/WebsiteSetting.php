<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebsiteSetting extends Model
{
    use HasFactory;

    public const DEFAULT_LEASE_EMAIL_SUBJECT = 'Your lease for {{unitCode}} at {{propertyName}} is ready';

    public const DEFAULT_LEASE_EMAIL_BODY = <<<'TXT'
Hi {{applicantName}},

Welcome aboard! Your application for unit {{unitCode}} at {{propertyName}} has been approved.

Lease summary:
  • Move-in date: {{startsOn}}
  • Monthly rent: R{{rent}}
  • Deposit: R{{deposit}}

We'll follow up shortly with the signed lease document and instructions for your first payment. If you need anything in the meantime, reply to this email or contact us at {{contactEmail}}.

— The {{appName}} team
TXT;

    public const DEFAULT_BANK_REFERENCE_FORMAT = 'PROPERTY-UNIT-NAME';

    public const DEFAULT_PAYMENT_EMAIL_SUBJECT = 'Monthly rent request for {{unitCode}} - {{billingMonth}}';

    public const DEFAULT_PAYMENT_EMAIL_BODY = <<<'TXT'
Hi {{tenantName}},

This is your monthly rent request for {{billingMonth}}.

Room charge / monthly rent: R{{monthlyRent}}
Property: {{propertyName}}
Unit: {{unitCode}}

Please use the following payment details:
Bank: {{bankName}}
Account Name: {{bankAccountName}}
Account Number: {{bankAccountNumber}}
Branch Code: {{bankBranchCode}}
Reference: {{paymentReference}}
Payment Link: {{paymentLink}}

If you've already paid, you can ignore this email. Otherwise, please reply to this email if you need any help.

— The {{appName}} team
TXT;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'homepage_heading',
        'homepage_subheading',
        'contact_email',
        'phone_number',
        'address',
        'facebook_url',
        'instagram_url',
        'linkedin_url',
        'x_url',
        'youtube_url',
        'lease_email_subject',
        'lease_email_body',
        'lease_email_from_name',
        'lease_email_from_address',
        'lease_email_cc',
        'lease_email_bcc',
        'payment_link',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'bank_branch_code',
        'bank_reference_format',
        'payment_email_subject',
        'payment_email_body',
        'payment_email_from_name',
        'payment_email_from_address',
        'payment_email_cc',
        'payment_email_bcc',
    ];

    public static function singleton(): self
    {
        return self::query()->firstOrCreate([], [
            'homepage_heading' => 'Find your next home',
            'homepage_subheading' => 'Browse active listings, apply online, and move from enquiry to occupation with one connected workflow.',
            'contact_email' => config('leasing.support.email'),
            'phone_number' => config('leasing.support.phone'),
            'lease_email_subject' => self::DEFAULT_LEASE_EMAIL_SUBJECT,
            'lease_email_body' => self::DEFAULT_LEASE_EMAIL_BODY,
            'bank_reference_format' => self::DEFAULT_BANK_REFERENCE_FORMAT,
            'payment_email_subject' => self::DEFAULT_PAYMENT_EMAIL_SUBJECT,
            'payment_email_body' => self::DEFAULT_PAYMENT_EMAIL_BODY,
        ]);
    }
}
