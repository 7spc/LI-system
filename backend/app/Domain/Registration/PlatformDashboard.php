<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlatformDashboard
{
    public static function enabled(Request $request): bool
    {
        return config('laboratory_review_queue.dashboard') === true && LaboratoryIntake::enabled($request);
    }

    /** @return array{rows: list<array<string, mixed>>, additional: list<array<string, mixed>>, more: bool, events: list<array<string, mixed>>, asOf: int} */
    public function read(Request $request): array
    {
        abort_unless(self::enabled($request), 404);
        $actor = $request->user();
        $epoch = $request->session()->get('web_login_epoch');
        abort_unless($actor instanceof User && is_string($epoch)
            && $request->session()->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $request->session()->get('mfa_verified') === true, 403);
        $after = $request->query('after');
        abort_unless(array_diff(array_keys($request->all()), ['after']) === []
            && ($after === null || (is_string($after) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $after) === 1)), 422);
        try {
            $result = DB::transaction(static function () use ($actor, $epoch, $after): array {
                DB::statement("SET LOCAL statement_timeout = '2000ms'");

                return DB::selectFromWriteConnection(
                    'SELECT lab_registration.read_web_dashboard(?, ?, ?, ?, ?) AS summary',
                    [$actor->id, (int) $actor->security_version, $epoch, Str::upper((string) Str::ulid()), $after]
                );
            });
        } catch (QueryException) {
            abort(503, 'Dashboard unavailable.');
        }

        return json_decode($result[0]->summary, true, 8, JSON_THROW_ON_ERROR);
    }
}
