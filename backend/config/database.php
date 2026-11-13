<?php

$pgsql = [
    'driver' => 'pgsql', 'host' => env('DB_HOST', '127.0.0.1'), 'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE', 'li_system'), 'username' => env('DB_USERNAME', 'li_app'),
    'password' => env('DB_PASSWORD', ''), 'charset' => 'utf8', 'prefix' => '', 'prefix_indexes' => true,
    'search_path' => 'public', 'sslmode' => env('DB_SSLMODE', 'verify-full'),
    'options' => [PDO::ATTR_TIMEOUT => 5],
];

return ['default' => 'pgsql', 'connections' => ['pgsql' => $pgsql], 'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true]];
