<?php

return [
    'default' => env('MAIL_MAILER', 'smtp'),
    'registration_enabled' => env('LI_REGISTRATION_MAIL_ENABLED', false),
    'confirmed_origin' => env('LI_REVIEWED_CONFIRMATION_ORIGIN'),
    'mailers' => [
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
