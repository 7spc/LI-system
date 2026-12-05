<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\IdentityLock;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LocalPlanChoice
{
    public const CASE_ID = '01KB0000000000000000000A01';

    public static function available(Request $request): bool
    {
        return LocalReviewQueue::available($request)
            && config('local_review_queue.decisions_enabled') === true
            && is_string(config('local_review_queue.decider_password'))
            && config('local_review_queue.decider_password') !== '';
    }

    /** @return array{choice: ?\stdClass, lab: \stdClass} */
    public static function details(Request $request, string $id): array
    {
        return self::forReviewer($request, $id, false, static function (User $actor) use ($id): array {
            $reader = self::connect('stage4_reader', 'stage4_fixture_reader', config('local_review_queue.reader_password'));
            $lab = $reader->table('stage4_fixture.review_queue')->where('id', $id)->first(['id', 'lab_name']);
            abort_unless($lab !== null, 404);
            $choice = $reader->table('stage4_fixture.plan_choice')->where('application_id', $id)->first(['tier', 'term', 'state']);
            Audit::record('registration.local.plan_choice_viewed', $actor->id);

            return ['choice' => $choice, 'lab' => $lab];
        });
    }

    public static function choose(Request $request, string $id): void
    {
        self::forReviewer($request, $id, true, static function (User $actor) use ($request, $id): bool {
            $data = $request->validate([
                'tier' => 'required|in:gold,silver', 'term' => 'required|in:monthly,yearly',
                'licence' => 'required|in:yes', 'authority' => 'required|in:yes',
            ]);
            abort_unless($request->query() === [] && array_diff_key($request->except('_token'), $data) === [], 422);
            $writer = self::connect('stage5_decider', 'stage5_fixture_decider', config('local_review_queue.decider_password'));
            $result = $writer->selectOne('SELECT stage4_fixture.choose_plan(?, ?, ?, ?) AS status',
                [$id, $actor->id, $data['tier'], $data['term']]);
            abort_if($result->status === 'conflict', 409, 'The approved choice is already stored.');
            abort_if($result->status === 'missing', 404);
            abort_unless(in_array($result->status, ['saved', 'unchanged'], true), 422);

            return true;
        });
    }

    /**
     * @template T
     * @param Closure(User): T $work
     * @return T
     */
    private static function forReviewer(Request $request, string $id, bool $writing, Closure $work): mixed
    {
        abort_unless(self::available($request) && $id === self::CASE_ID, 404);
        $actor = $request->user();
        abort_unless($actor instanceof User && $request->session()->get('mfa_verified') === true, 403);
        if ($writing) {
            $issued = $request->session()->get('step_up_at');
            $now = time();
            abort_unless(is_int($issued) && $issued <= $now && $issued >= $now - config('foundation.step_up_seconds'), 403);
        }
        try {
            return DB::transaction(static function () use ($request, $actor, $work): mixed {
                IdentityLock::check($actor);
                abort_unless(WebLoginRealm::enabled() && WebLoginRealm::allows($actor, WebLoginRealm::PLATFORM)
                    && $request->session()->get('web_login_epoch') === WebLoginRealm::currentEpoch(), 403);
                $db = DB::selectOne('SELECT current_database() AS name, current_user AS role');
                abort_unless($db->name === 'li_stage4_local_iam' && $db->role === 'li_app'
                    && Stage4DiyalaCatalog::approvedPlace() !== null, 503);

                return $work($actor);
            });
        } catch (QueryException) {
            abort(503, 'Plan choice unavailable.');
        }
    }

    private static function connect(string $connection, string $role, string $password): Connection
    {
        config(['database.connections.'.$connection => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => config('database.connections.pgsql.port'),
            'database' => 'li_stage4_persistence_test', 'username' => $role, 'password' => $password,
            'charset' => 'utf8', 'sslmode' => 'disable', 'options' => [\PDO::ATTR_TIMEOUT => 5],
        ]]);
        $db = DB::connection($connection);
        $identity = $db->selectOne('SELECT current_database() AS name, current_user AS role');
        abort_unless($identity->name === 'li_stage4_persistence_test' && $identity->role === $role, 503);

        return $db;
    }
}
