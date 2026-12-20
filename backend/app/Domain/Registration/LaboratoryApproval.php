<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final readonly class LaboratoryApproval
{
    public const TIERS = ['bronze' => 'برونزي', 'silver' => 'فضي', 'gold' => 'ذهبي', 'platinum' => 'بلاتيني', 'diamond' => 'ماسي'];

    public const REASONS = [
        'licence' => 'تعذّر التحقق من إجازة المختبر',
        'authority' => 'تعذّر إثبات صلاحية مقدّم الطلب',
        'duplicate' => 'الطلب مكرّر',
        'incomplete' => 'معلومات الطلب غير مكتملة',
    ];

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
        $query = LaboratoryIntake::enabled($request)
            ? 'SELECT review_revision, evidence_complete, duplicate_held, needs_invalidation, laboratory_name FROM lab_registration.web_review(?, ?, ?, ?, ?)'
            : 'SELECT review_revision, evidence_complete, duplicate_held, needs_invalidation FROM lab_registration.read_laboratory_approval(?, ?, ?, ?, ?)';
        try {
            $row = DB::transaction(fn () => DB::selectFromWriteConnection(
                $query,
                [$actor->id, (int) $actor->security_version, $epoch, $case, $this->id()],
            )[0] ?? null);
        } catch (QueryException) {
            abort(503, 'Laboratory review unavailable.');
        }
        abort_unless($row instanceof stdClass, 404);

        return $row;
    }

    public function renew(Request $request, string $case): void
    {
        abort_unless(PlatformDashboard::enabled($request), 404);
        [$actor, $epoch] = $this->reviewer($request);
        $revision = $request->input('revision');
        $key = $request->input('requestId');
        $term = $request->input('term');
        $code = $request->input('code');
        abort_unless($request->isJson() && $request->query() === [] && $request->input('confirm') === true
            && array_diff(array_keys($request->all()), ['revision', 'requestId', 'term', 'code', 'confirm']) === []
            && is_int($revision) && $revision >= 1 && $revision <= 2147483646
            && is_string($term) && isset(self::TERMS[$term])
            && is_string($key) && Str::isUuid($key, 4)
            && is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1, 422);
        if (! $this->mfa->verify($actor, $code)) {
            Audit::record('registration.subscription.denied', $actor->id);
            abort(403, 'Fresh authenticator code required.');
        }

        try {
            $row = DB::transaction(static function () use ($actor, $epoch, $case, $revision, $term, $key) {
                DB::statement("SET LOCAL statement_timeout = '3000ms'");

                return DB::selectFromWriteConnection(
                    'SELECT lab_registration.renew_laboratory(?, ?, ?, ?, ?, ?, ?, ?) AS accepted',
                    [$actor->id, (int) $actor->security_version, $epoch, $case, $revision, $term, $key, Str::upper((string) Str::ulid())]
                )[0] ?? null;
            });
        } catch (QueryException) {
            abort(503, 'Renewal unavailable.');
        }
        if ($row?->accepted !== true) {
            Audit::record('registration.subscription.conflict', $actor->id);
            abort(409, 'Subscription changed or unavailable.');
        }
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

    public function reject(Request $request, string $case): void
    {
        abort_unless(LaboratoryIntake::enabled($request), 404);
        [$actor, $epoch] = $this->reviewer($request);
        $revision = $request->post('revision');
        $reason = $request->post('reason');
        $code = $request->post('code');
        abort_unless(is_string($revision) && preg_match('/^[1-9][0-9]{0,17}$/D', $revision) === 1
            && is_string($reason) && isset(self::REASONS[$reason])
            && is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1, 422);
        abort_unless($this->mfa->verify($actor, $code), 403, 'Fresh authenticator code required.');
        try {
            $row = DB::transaction(fn () => DB::selectFromWriteConnection(
                'SELECT lab_registration.reject_application(?, ?, ?, ?, ?, ?, ?) AS accepted',
                [$actor->id, (int) $actor->security_version, $epoch, $case, $revision, $reason, $this->id()],
            )[0] ?? null);
        } catch (QueryException) {
            abort(503, 'Laboratory review unavailable.');
        }
        abort_unless($row?->accepted === true, 409, 'This application is no longer pending.');
    }

    public static function evidenceEnabled(): bool
    {
        return self::enabled() && config('laboratory_evidence.enabled') === true && self::matchingKey() !== null;
    }

    public function attest(Request $request, string $case): string
    {
        [$actor, $epoch] = $this->reviewer($request);
        $key = self::matchingKey();
        abort_unless(self::evidenceEnabled() && $key !== null, 404);

        $revision = $request->post('revision');
        $issuer = $request->post('issuer');
        $number = $request->post('licence');
        $code = $request->post('code');
        // Preserve significant zeros and punctuation. Issuer-specific normalization remains a release gate.
        abort_unless(is_string($revision) && preg_match('/^[1-9][0-9]{0,17}$/D', $revision) === 1
            && is_string($issuer) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $issuer) === 1
            && is_string($number) && preg_match('/^[A-Za-z0-9][A-Za-z0-9.\/-]{0,63}$/D', $number) === 1
            && is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1
            && $request->post('licence_checked') === 'yes' && $request->post('authority_checked') === 'yes', 422);

        abort_unless($this->mfa->verify($actor, $code), 403, 'Fresh authenticator code required.');
        // Do not put a raw licence number in any SQL bindings, view, or audit log.
        $digest = hash_hmac('sha256', "registration.licence.v1\0".$issuer."\0".$number, $key);
        $keyTag = hash_hmac('sha256', 'registration.licence.matching-key.v1', $key);
        try {
            $row = DB::transaction(fn () => DB::selectFromWriteConnection(
                'SELECT lab_registration.attest_laboratory_evidence(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) AS outcome',
                [$actor->id, (int) $actor->security_version, $epoch, $case, $revision, $issuer, $digest, $keyTag,
                    $this->id(), $this->id(), $this->id(), $this->id()],
            )[0] ?? null);
        } catch (QueryException) {
            abort(503, 'Laboratory evidence unavailable.');
        }
        abort_unless($row?->outcome === 'clear' || $row?->outcome === 'held', 409, 'Laboratory evidence must be reviewed again.');

        return $row->outcome;
    }

    private static function matchingKey(): ?string
    {
        $encoded = config('laboratory_evidence.matching_key');
        if (! is_string($encoded)) {
            return null;
        }
        $key = base64_decode($encoded, true);

        return is_string($key) && strlen($key) === 32 ? $key : null;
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
