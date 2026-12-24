<?php

return [
    'default' => env('MAIL_MAILER', 'smtp'),
    'registration_enabled' => env('LI_REGISTRATION_MAIL_ENABLED', false),
    'confirmed_origin' => env('LI_REVIEWED_CONFIRMATION_ORIGIN'),
    'resend_domain' => env('RESEND_SENDING_DOMAIN'),
    'mailers' => [
        // Pin the destination independently from legacy SMTP variables.
        'li_resend' => [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp.resend.com',
            'port' => 465,
            'username' => 'resend',
            'password' => env('RESEND_API_KEY'),
            'timeout' => 10,
        ],
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME', 'smtps'),
            'host' => env('MAIL_HOST'),
            'port' => env('MAIL_PORT', 465),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => 10,
        ],
        'array' => ['transport' => 'array'],
    ],
    'invitation_postmark_metadata' => env('MAIL_INVITATION_POSTMARK_METADATA', false),
    'invitation_hold_closure' => env('MAIL_INVITATION_HOLD_CLOSURE', false),
    'from' => ['address' => env('MAIL_FROM_ADDRESS'), 'name' => 'LI-System'],
];
