<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Iam\OrganizationPermissionGate;
use App\Domain\Iam\WebLoginRealm;
use App\Http\Middleware\RequireWebRealm;
use App\Models\User;
use App\Services\Mfa;
use LiSystem\Domain\Iam\LaravelTenantTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class Stage5ExistingManagerRoute
{
    public const PATH = '/_verification/stage5/second-lab';

    public static function register(): void
    {
        // Not loaded by the app router, migrations or a deployment flag.
        abort_unless(app()->environment('testing') && config('stage5.local_session_fixture') === true
            && DB::connection()->getDatabaseName() === 'li_test', 404);
        Route::post(self::PATH, [self::class, 'activate'])->middleware([
            'web', 'throttle:identity', 'identity', RequireWebRealm::class.':organization', 'mfa', 'throttle:mfa',
        ]);
    }

    public function activate(Request $request, Mfa $mfa): JsonResponse
    {
        abort_unless(app()->environment('testing') && config('stage5.local_session_fixture') === true
            && WebLoginRealm::enabled(), 404);
        $fields = $request->json()->all();
        abort_unless(count($fields) === 2 && is_string($fields['application'] ?? null)
            && is_string($fields['code'] ?? null), 422);
        $data = $request->validate([
            'application' => ['required', 'string', 'regex:/^[a-z0-9-]{1,40}$/D'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ]);
        /** @var User $authenticated */
        $authenticated = $request->user();

        $case = (string) $data['application'];
        // Fix the candidate tenant scope, then recheck the offer under transaction locks.
        $candidate = DB::selectOne('SELECT first_lab FROM setup_fixture.laravel_offer(?, ?)', [$case, $authenticated->id]);
        abort_unless($candidate !== null, 403);
        $lab = (string) $candidate->first_lab;

        return (new LaravelTenantTransaction(DB::connection()))->run($lab,
            function ($db) use ($request, $authenticated, $lab, $case, $data, $mfa): JsonResponse {
                $actor = User::whereKey($authenticated->id)->lockForUpdate()->first();
                abort_unless($actor instanceof User
                    && (int) $actor->security_version === (int) $request->session()->get('security_version')
                    && WebLoginRealm::allows($actor, WebLoginRealm::ORGANIZATION)
                    && $request->session()->get('web_login_epoch') === WebLoginRealm::currentEpoch(), 401);
                $offer = $db->selectOne('SELECT first_lab, revision FROM setup_fixture.laravel_offer(?, ?)', [$case, $actor->id]);
                abort_unless($offer !== null && $offer->first_lab === $lab, 403);
                $db->table('organizations')->where('id', $lab)->lockForUpdate()->first();
                abort_unless((new OrganizationPermissionGate($db))->allows($actor->id, $lab, 'staff.invite', 'laboratory'), 403);
                $managesFirst = $db->table('organization_memberships as m')
                    ->join('role_assignments as a', fn ($join) => $join->on('a.membership_id', 'm.id')
                        ->on('a.organization_id', 'm.organization_id'))
                    ->join('roles as r', fn ($join) => $join->on('r.id', 'a.role_id')
                        ->on('r.organization_id', 'm.organization_id'))
                    ->where('m.organization_id', $lab)->where('m.user_id', $actor->id)->where('m.status', 'active')
                    ->where('r.key', 'organization_admin')->whereNull('a.revoked_at')
                    ->whereNull('a.branch_id')->where(fn ($q) => $q->whereNull('a.module_key')
                        ->orWhere('a.module_key', 'laboratory'))->exists();
                abort_unless($managesFirst, 403);
                $stamp = hash_hmac('sha256', 'local-stage5-receipt:'.$request->session()->getId(), (string) config('app.key'));
                $finish = static fn (bool $verified) => $db->selectOne(
                    'SELECT * FROM setup_fixture.laravel_finish(?, ?, ?, CAST(? AS integer), ?, CAST(? AS boolean))',
                    [$case, $actor->id, $lab, $offer->revision, $stamp, $verified],
                );
                $receipt = $finish(false);
                if ($receipt === null) {
                    // Real Laravel verifier, identity-wide step and audit, atomically with the synthetic writer.
                    abort_unless($mfa->verify($actor, (string) $data['code']), 403);
                    $receipt = $finish(true);
                    abort_unless($receipt !== null, 403);
                }

                return response()->json(['activation' => $receipt])->header('Cache-Control', 'no-store');
            });
    }
}
