<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\IdentityLock;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LocalReviewQueue
{
    public static function available(Request $request): bool
    {
        return app()->environment('local')
            && config('local_review_queue.enabled') === true
            && config('app.debug') === false
            && $request->server('REMOTE_ADDR') === '127.0.0.1'
            && $request->getHost() === '127.0.0.1'
            && ! $request->headers->has('Forwarded')
            && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host')
            && config('mail.default') === 'array'
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && config('database.connections.pgsql.database') === 'li_stage4_local_iam'
            && config('database.connections.pgsql.username') === 'li_app'
            && is_string(config('local_review_queue.reader_password'))
            && config('local_review_queue.reader_password') !== '';
    }

    /** @return array{stage4LocalRows: Collection<int,\stdClass>, stage4LocalPlace: \stdClass, stage4LocalNext: ?string} */
    public static function read(Request $request): array
    {
        abort_unless(self::available($request), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User && $request->session()->get('mfa_verified') === true, 403);
        config([
            'database.connections.stage4_reader' => [
                'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => config('database.connections.pgsql.port'),
                'database' => 'li_stage4_persistence_test', 'username' => 'stage4_fixture_reader',
                'password' => config('local_review_queue.reader_password'), 'charset' => 'utf8',
                'prefix' => '', 'sslmode' => 'disable',
                'options' => [\PDO::ATTR_TIMEOUT => 5],
            ],
        ]);

        try {
            return DB::transaction(static function () use ($request, $actor): array {
                IdentityLock::check($actor);
                // This policy is intentionally scoped to this feature, not an
                // implicit permission for every platform dashboard reader.
                abort_unless(WebLoginRealm::enabled()
                    && $request->session()->get('web_login_realm') === WebLoginRealm::PLATFORM
                    && WebLoginRealm::allows($actor, WebLoginRealm::PLATFORM), 403);
                $database = DB::selectOne('SELECT current_database() AS name, current_user AS role');
                abort_unless($database->name === 'li_stage4_local_iam' && $database->role === 'li_app', 503);
                $place = Stage4DiyalaCatalog::approvedPlace();
                abort_unless($place !== null, 503, 'Review queue unavailable.');
                $reader = DB::connection('stage4_reader')->selectOne('SELECT current_database() AS name, current_user AS role');
                abort_unless($reader->name === 'li_stage4_persistence_test' && $reader->role === 'stage4_fixture_reader', 503);
                [$rows, $next] = Stage4ReviewPage::read($request, $actor->id);
                Audit::record('registration.local.queue_viewed', $actor->id);

                return ['stage4LocalRows' => $rows, 'stage4LocalPlace' => $place, 'stage4LocalNext' => $next];
            });
        } catch (QueryException) {
            abort(503, 'Review queue unavailable.');
        }
    }
}
