<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use stdClass;

final class ReviewQueue
{
    private const SIZE = 50;

    private const TTL_SECONDS = 300;

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && WebLoginRealm::enabled()
            && config('laboratory_review_queue.enabled') === true;
    }

    /** @return array{rows: list<stdClass>, next: ?string} */
    public function read(Request $request): array
    {
        abort_unless(self::enabled(), 404);
        $actor = $request->user();
        $session = $request->session();
        $epoch = $session->get('web_login_epoch');
        abort_unless($actor instanceof User && is_string($epoch)
            && $session->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $session->get('mfa_verified') === true, 403);

        $context = ['registration.review.queue.v1', hash('sha256', $session->getId()), $actor->id, $epoch];
        $after = $request->isMethod('POST') ? $this->after($request->input('cursor'), $context) : null;

        try {
            $selected = DB::transaction(fn (): array => DB::selectFromWriteConnection(
                'SELECT application_id, governorate, district, subdistrict, duplicate_held
                 FROM lab_registration.read_review_queue(?, ?, ?, ?, ?) ORDER BY application_id',
                [$actor->id, (int) $actor->security_version, $epoch, $after, Str::upper((string) Str::ulid())],
            ));
        } catch (QueryException) {
            abort(503, 'Registration queue unavailable.');
        }

        $rows = array_slice(array_values($selected), 0, self::SIZE);
        $next = count($selected) > self::SIZE
            ? Crypt::encryptString(json_encode([
                'context' => $context, 'after' => $rows[self::SIZE - 1]->application_id,
                'expires' => now()->timestamp + self::TTL_SECONDS,
            ], JSON_THROW_ON_ERROR))
            : null;

        return ['rows' => $rows, 'next' => $next];
    }

    /** @param list<string> $context */
    private function after(mixed $cursor, array $context): string
    {
        abort_unless(is_string($cursor) && strlen($cursor) <= 2048, 422, 'Invalid review page.');
        try {
            $data = json_decode(Crypt::decryptString($cursor), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(422, 'Invalid review page.');
        }
        $now = now()->timestamp;
        abort_unless(is_array($data) && ($data['context'] ?? null) === $context
            && is_int($data['expires'] ?? null) && $data['expires'] > $now
            && $data['expires'] <= $now + self::TTL_SECONDS
            && is_string($data['after'] ?? null) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $data['after']) === 1,
            422, 'Invalid review page.');

        return $data['after'];
    }
}
