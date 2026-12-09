<?php

declare(strict_types=1);

/**
 * Disposable-preview diagnostic for the database-backed login throttle.
 * Run from the application root in a synthetic HTTPS preview or CI container.
 * Outputs fixed operation names and SQLSTATE only, never query text or binds.
 */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

if (PHP_SAPI !== 'cli' || getenv('LI_SYNTHETIC_PREVIEW') !== 'true'
    || ! in_array(getenv('DB_DATABASE'), ['li_test', 'li_preview'], true)
    || getenv('DB_USERNAME') !== 'li_app' || getenv('DB_SSLMODE') !== 'verify-full') {
    fwrite(STDERR, "Refused: this requires an isolated synthetic preview and the restricted application role.\n");
    exit(2);
}

require getcwd().'/vendor/autoload.php';

Connection::resolverFor('pgsql', static fn ($pdo, $database, $prefix, $config) => new class($pdo, $database, $prefix, $config) extends PostgresConnection
{
    protected function runQueryCallback($query, $bindings, Closure $callback)
    {
        $normalized = strtolower(ltrim($query));
        $operation = match (true) {
            str_starts_with($normalized, 'select') && str_contains($normalized, 'for update') => 'row-lock',
            str_starts_with($normalized, 'insert') => 'insert',
            str_starts_with($normalized, 'update') => 'update',
            str_starts_with($normalized, 'delete') => 'delete',
            str_starts_with($normalized, 'select') => 'read',
            default => 'other',
        };
        try {
            $answer = parent::runQueryCallback($query, $bindings, $callback);
            if ($this->transactionLevel() > 0) {
                fwrite(STDOUT, "transaction operation=$operation result=ok\n");
            }

            return $answer;
        } catch (QueryException $e) {
            $state = strtoupper((string) $e->getCode());
            if (! preg_match('/^[A-Z0-9]{5}$/D', $state)) {
                $state = 'unknown';
            }
            fwrite(STDERR, "database operation=$operation sqlstate=$state\n");
            throw $e;
        }
    }
});

$phase = 'bootstrap';
$key = 'li-synthetic-rate-probe:'.bin2hex(random_bytes(12));
$result = 1;
$confirmedBoundary = false;
try {
    $app = require getcwd().'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $identity = DB::selectOne('select current_user as username, current_database() as database');
    if (($identity->username ?? null) !== 'li_app' || ($identity->database ?? null) !== getenv('DB_DATABASE')
        || ! $app->make(App\Security\RuntimeDatabaseBoundary::class)->allows()
        || config('cache.default') !== 'database') {
        throw new RuntimeException('Unexpected runtime boundary');
    }
    $confirmedBoundary = true;
    foreach ([1, 2, 3] as $expected) {
        $phase = "hit-$expected";
        if (RateLimiter::hit($key, 30) !== $expected || RateLimiter::attempts($key) !== $expected) {
            throw new RuntimeException('Counter did not persist');
        }
        fwrite(STDOUT, "$phase result=ok\n");
    }
    $result = 0;
} catch (Throwable $e) {
    $state = strtoupper((string) $e->getCode());
    fwrite(STDERR, "diagnostic phase=$phase sqlstate=".(preg_match('/^[A-Z0-9]{5}$/D', $state) ? $state : 'unknown')."\n");
} finally {
    if ($confirmedBoundary) {
        try {
            RateLimiter::clear($key);
        } catch (Throwable) {
            fwrite(STDERR, "Temporary probe keys expire within 30 seconds.\n");
            $result = 1;
        }
    }
}
exit($result);
