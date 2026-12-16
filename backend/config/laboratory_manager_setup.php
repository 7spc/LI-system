<?php

declare(strict_types=1);

return [
    'intake_enabled' => env('LABORATORY_INTAKE_PILOT_ENABLED', false),
    'activation_enabled' => env('LABORATORY_MANAGER_ACTIVATION_PILOT_ENABLED', false),
    'existing_activation_enabled' => env('LABORATORY_EXISTING_MANAGER_ACTIVATION_PILOT_ENABLED', false),
    'enabled' => env('LABORATORY_MANAGER_SETUP_PILOT_ENABLED', false),
];
