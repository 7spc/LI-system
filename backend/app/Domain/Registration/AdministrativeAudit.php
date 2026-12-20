<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use DateTimeImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

final class AdministrativeAudit
{
    private const FAMILIES = ['all', 'registration', 'subscription', 'team', 'access', 'denied'];

    private const PAGE_SIZE = 20;

    public static function enabled(Request $request): bool
    {
        return config('laboratory_review_queue.audit') === true && PlatformDashboard::enabled($request);
    }

    public static function verifiedUntil(int $verified, int $now): ?int
    {
        $expires = $verified + min(300, (int) config('foundation.step_up_seconds'));

        return $verified > $now || $now >= $expires ? null : $expires;
    }

    /** @return array{rows: list<array<string, mixed>>, next: ?string, asOf: int, validFor: int} */
    public function read(Request $request): array
    {
        abort_unless(self::enabled($request), 404);
        $actor = $request->user();
        $session = $request->session();
        $epoch = $session->get('web_login_epoch');
        abort_unless($actor instanceof User && is_string($epoch)
            && $session->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $session->get('mfa_verified') === true, 403);
        $verified = (int) $session->get('step_up_at', 0);
        $expires = self::verifiedUntil($verified, time());
        if ($expires === null) {
            Audit::record('platform.audit.denied', $actor->id);
            abort(403, 'Fresh MFA required.', ['X-LI-Step-Up' => 'required']);
        }

        $input = $request->json()->all();
        $family = $input['family'] ?? null;
        $days = $input['days'] ?? null;
        $lab = $input['laboratory'] ?? null;
        $cursor = $input['cursor'] ?? null;
        if (! $request->isJson() || $request->query->count() || strlen($request->getContent()) > 2048
            || array_diff(array_keys($input), ['family', 'days', 'laboratory', 'cursor']) !== []
            || ! in_array($days, [1, 7, 30], true) || ! in_array($family, self::FAMILIES, true)
            || (array_key_exists('laboratory', $input) && (! is_string($lab)
                || preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $lab) !== 1))
            || (array_key_exists('cursor', $input) && (! is_string($cursor) || strlen($cursor) > 1400))) {
            $this->invalid($actor);
        }

        $scope = hash('sha256', json_encode([
            'administrative-audit-v1', $actor->id, $actor->security_version, $epoch,
            $session->getId(), $verified, $family, $days, $lab,
        ], JSON_THROW_ON_ERROR));
        $ceiling = (new DateTimeImmutable)->format('Y-m-d H:i:s.uP');
        $stamp = $id = null;
        if ($cursor !== null) {
            $decoded = base64_decode($cursor, true);
            if ($decoded === false || base64_encode($decoded) !== $cursor) {
                $this->invalid($actor);
            }
            try {
                $saved = json_decode(Crypt::decryptString($cursor), true, 4, JSON_THROW_ON_ERROR);
            } catch (DecryptException|JsonException) {
                $this->invalid($actor);
            }
            if (! is_array($saved) || ($saved['scope'] ?? null) !== $scope
                || ! is_string($saved['ceiling'] ?? null) || ! is_string($saved['stamp'] ?? null)
                || ! is_string($saved['id'] ?? null)) {
                $this->invalid($actor);
            }
            [$ceiling, $stamp, $id] = [$saved['ceiling'], $saved['stamp'], $saved['id']];
        }

        $bindings = [$actor->id, (int) $actor->security_version, $epoch, $family, $lab, $days,
            $ceiling, $stamp, $id, Str::upper((string) Str::ulid())];
        try {
            $page = DB::transaction(static function () use ($bindings, $expires): array {
                DB::statement("SET LOCAL statement_timeout = '2000ms'");
                $result = DB::selectFromWriteConnection(
                    'SELECT stamp, position_id, action, family, laboratory, operator_ref, target_ref, event_ref
                     FROM platform_audit.read_page(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    $bindings
                );
                // A queued read must still have fresh verification when it completes.
                abort_if(time() >= $expires, 403, 'Fresh MFA required.', ['X-LI-Step-Up' => 'required']);

                return $result;
            });
        } catch (QueryException $error) {
            if ((string) $error->getCode() === '42501') {
                Audit::record('platform.audit.denied', $actor->id);
                abort(403);
            }
            abort(503, 'Audit unavailable.');
        }

        $rows = [];
        foreach (array_slice($page, 0, self::PAGE_SIZE) as $event) {
            $rows[] = [
                'at' => (new DateTimeImmutable($event->stamp))->getTimestamp(),
                'family' => $event->family, 'event' => $event->action, 'laboratory' => $event->laboratory,
                'actor' => $event->operator_ref, 'target' => $event->target_ref, 'ref' => $event->event_ref,
            ];
        }
        $next = null;
        if (count($page) > self::PAGE_SIZE) {
            $last = $page[self::PAGE_SIZE - 1];
            $next = Crypt::encryptString(json_encode([
                'scope' => $scope, 'ceiling' => $ceiling, 'stamp' => $last->stamp, 'id' => $last->position_id,
            ], JSON_THROW_ON_ERROR));
        }

        return ['rows' => $rows, 'next' => $next, 'asOf' => (new DateTimeImmutable($ceiling))->getTimestamp(),
            'validFor' => max(0, $expires - time() - 1)];
    }

    private function invalid(User $actor): never
    {
        Audit::record('platform.audit.invalid', $actor->id);
        abort(422, 'Invalid audit query.');
    }
}
