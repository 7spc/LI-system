<?php

declare(strict_types=1);

return [
    // No default, production, or externally hosted activation.
    'enabled' => env('LI_LOCAL_REVIEW_QUEUE', false),
    'decisions_enabled' => env('LI_LOCAL_PLAN_DECISIONS', false),
    'decider_password' => env('LI_LOCAL_PLAN_DECIDER_PASSWORD'),
    'reader_password' => env('LI_LOCAL_REVIEW_READER_PASSWORD'),
];
