<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Mfa;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final readonly class LaboratoryApproval
{
    public const TIERS = ['bronze' => 'برونزي', 'silver' => 'فضي', 'gold' => 'ذهبي', 'platinum' => 'بلاتيني', 'diamond' => 'ماسي'];

    public const TERMS = ['monthly' => 'شهري', 'yearly' => 'سنوي'];

    public function __construct(private Mfa $mfa) {}

    public static function enabled(): bool
    {
        return ReviewQueue::enabled()
            && config('laboratory_approval.enabled') === true
            && config('mail.default') === 'array'
            && config('app.debug') === false
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && config('database.connections.pgsql.username') === 'li_app';
    }

    public function candidate(Request $request, string $case): stdClass
    {
        [$actor, $epoch] = $this->reviewer($request);
        try {
            $row = DB::transaction(fn () => DB::selectFromWriteConnection(
                'SELECT review_revision, evidence_complete, duplicate_held, needs_invalidation FROM lab_registration.read_laboratory_approval(?, ?, ?, ?, ?)',
                [$actor->id, (int) $actor->security_version, $epoch, $case, $this->id()],
            )[0] ?? null);
        } catch (QueryException) {
            abort(503, 'Laboratory review unavailable.');
        }
        abort_unless($row instanceof stdClass, 404);

        return $row;
    }

    public function approve(Request $request, string $case): void
    {
        [$actor, $epoch] = $this->reviewer($request);
        $revision = $request->post('revision');
        $tier = $request->post('tier');
        $term = $request->post('term');
        $code = $request->post('code');
        abort_unless(is_string($revision) && preg_match('/^[1-9][0-9]{0,17}$/D', $revision) === 1
            && is_string($tier) && isset(self::TIERS[$tier])
            && is_string($term) && isset(self::TERMS[$term])
            && is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1, 422);

        // Do not roll back the consumed TOTP step if the decision is unavailable.
        // Release the identity row lock before taking the database mode and case locks.
        abort_unless($this->mfa->verify($actor, $code), 403, 'Fresh authenticator code required.');
        try {
            $row = DB::transaction(fn () => DB::selectFromWriteConnection(
                'SELECT lab_registration.approve_laboratory_application(?, ?, ?, ?, ?, ?, ?, ?) AS accepted',
                [$actor->id, (int) $actor->security_version, $epoch, $case, $revision, $tier, $term, $this->id()],
            )[0] ?? null);
        } catch (QueryException) {
            abort(503, 'Laboratory review unavailable.');
        }
        abort_unless($row?->accepted === true, 409, 'Laboratory approval requires current, complete evidence.');
    }

    /** @return array{User, string} */
    private function reviewer(Request $request): array
    {
        abort_unless(self::enabled()
            && $request->server('REMOTE_ADDR') === '127.0.0.1'
            && $request->getHost() === '127.0.0.1'
            && ! $request->headers->has('Forwarded')
            && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host'), 404);
        $actor = $request->user();
        $epoch = $request->session()->get('web_login_epoch');
        abort_unless($actor instanceof User && is_string($epoch)
            && $request->session()->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $request->session()->get('mfa_verified') === true, 403);

        return [$actor, $epoch];
    }

    private function id(): string
    {
        return Str::upper((string) Str::ulid());
    }
}
