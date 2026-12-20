<?php

declare(strict_types=1);

return [
    'geography' => env('LABORATORY_GEOGRAPHY_PILOT_ENABLED', false),
    'audit' => env('LABORATORY_AUDIT_PILOT_ENABLED', false),
    'dashboard' => env('LABORATORY_DASHBOARD_PILOT_ENABLED', false),
    'enabled' => env('LABORATORY_REVIEW_QUEUE_ENABLED', false),
];
