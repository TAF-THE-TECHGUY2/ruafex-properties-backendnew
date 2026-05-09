<?php

return [
    'support' => [
        'email' => env('BILLING_SUPPORT_EMAIL', env('LEASING_SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS'))),
        'name' => env('BILLING_SUPPORT_NAME', env('LEASING_SUPPORT_NAME', env('MAIL_FROM_NAME', env('APP_NAME')))),
    ],
    'notifications' => [
        'team_emails' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('BILLING_ALERT_EMAILS', env('LEASING_ALERT_EMAILS', env('LEASING_SUPPORT_EMAIL', '')))),
        ))),
    ],
    'public_payment_link_expires_days' => (int) env('BILLING_PUBLIC_LINK_EXPIRES_DAYS', 30),
    'default_grace_days' => (int) env('BILLING_DEFAULT_GRACE_DAYS', 3),
];
