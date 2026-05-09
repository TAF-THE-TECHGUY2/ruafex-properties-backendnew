<?php

return [
    'support' => [
        'email' => env('LEASING_SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS')),
        'name' => env('LEASING_SUPPORT_NAME', env('MAIL_FROM_NAME', env('APP_NAME'))),
        'phone' => env('LEASING_SUPPORT_PHONE'),
        'whatsapp' => env('LEASING_SUPPORT_WHATSAPP'),
    ],
    'public_site_url' => env(
        'PUBLIC_SITE_URL',
        trim(explode(',', (string) env('FRONTEND_URLS', 'http://127.0.0.1:3000'))[0] ?? 'http://127.0.0.1:3000'),
    ),
    'notifications' => [
        'team_emails' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('LEASING_ALERT_EMAILS', env('LEASING_SUPPORT_EMAIL', ''))),
        ))),
    ],
];
