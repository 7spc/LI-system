<?php

declare(strict_types=1);

return [
    // No default, production, or externally hosted activation.
    'enabled' => env('LI_LOCAL_REVIEW_QUEUE', false),
    'reader_password' => env('LI_LOCAL_REVIEW_READER_PASSWORD'),
];
