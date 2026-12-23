<?php

declare(strict_types=1);

// Monthly defaults per laboratory for patient-app bookings only.
// Count visits, not individual tests. Walk-ins do not consume this allowance.
// Configuration only. Reservation and enforcement belong to the booking service.
return [
    'monthly_by_tier' => [
        'bronze' => 150,
        'silver' => 350,
        'gold' => 750,
        'platinum' => 1500,
        'diamond' => 3000,
    ],
];
