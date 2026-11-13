<?php

return ['default' => env('MAIL_MAILER', 'smtp'), 'mailers' => [
    'smtp' => ['transport' => 'smtp', 'scheme' => env('MAIL_SCHEME', 'smtps'), 'host' => env('MAIL_HOST'), 'port' => env('MAIL_PORT', 465), 'username' => env('MAIL_USERNAME'), 'password' => env('MAIL_PASSWORD'), 'timeout' => 10],
    'array' => ['transport' => 'array'],
], 'from' => ['address' => env('MAIL_FROM_ADDRESS'), 'name' => 'LI-System']];
