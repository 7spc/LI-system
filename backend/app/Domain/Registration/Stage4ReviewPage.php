<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Page reader used only behind the local queue policy. */
final class Stage4ReviewPage
{
    private const PURPOSE = 'stage4.synthetic.review-page.v1';
    private const PAGE_SIZE = 50;
    private const TTL = 300;

    /** @return array{Collection<int,\stdClass>, ?string} */
    public static function read(Request $request, string $actorId): array
    {
        $context = [self::PURPOSE, app()->environment(), $actorId, hash('sha256', $request->session()->getId())];
        $cursor = $request->isMethod('POST') ? $request->input('queue_after') : null;
        $query = DB::connection('stage4_reader')->table('stage4_fixture.review_queue as q')
            ->select('q.id', 'q.lab_name', 'q.verified_at');
        if (LocalPlanChoice::available($request)) {
            $query->leftJoin('stage4_fixture.plan_choice as p', 'p.application_id', '=', 'q.id')
                ->selectRaw('COALESCE(p.state, q.state) AS state');
        } else {
            $query->addSelect('q.state');
        }

        if ($cursor !== null) {
            abort_unless(is_string($cursor) && strlen($cursor) <= 2048, 422, 'Invalid review page.');
            try {
                $token = json_decode(Crypt::decryptString($cursor), true, 8, JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                abort(422, 'Invalid review page.');
            }
            abort_unless(is_array($token) && ($token['context'] ?? null) === $context
                && is_int($token['exp'] ?? null) && $token['exp'] > now()->timestamp
                && $token['exp'] <= now()->timestamp + self::TTL
                && is_string($token['time'] ?? null) && strlen($token['time']) <= 40
                && is_string($token['id'] ?? null) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $token['id']),
                422, 'Invalid review page.');
            $query->whereRaw('(q.verified_at, q.id) > (CAST(? AS timestamptz), ?)', [$token['time'], $token['id']]);
        }

        $selected = $query->orderBy('q.verified_at')->orderBy('q.id')->limit(self::PAGE_SIZE + 1)->get();
        $rows = $selected->take(self::PAGE_SIZE);
        $last = $rows->last();
        $next = $selected->count() > self::PAGE_SIZE && $last !== null
            ? Crypt::encryptString(json_encode([
                'context' => $context, 'exp' => now()->timestamp + self::TTL,
                'time' => $last->verified_at, 'id' => $last->id,
            ], JSON_THROW_ON_ERROR))
            : null;

        return [$rows, $next];
    }
}
