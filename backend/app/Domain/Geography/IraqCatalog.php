<?php

declare(strict_types=1);

namespace App\Domain\Geography;

use App\Domain\Iam\WebLoginRealm;
use App\Domain\Registration\PlatformDashboard;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class IraqCatalog
{
    private const PAGE_SIZE = 25;

    public static function enabled(Request $request): bool
    {
        return config('laboratory_review_queue.geography') === true && PlatformDashboard::enabled($request);
    }

    /** @return array{level: string, rows: list<object>, next: ?string} */
    public function read(Request $request): array
    {
        abort_unless(self::enabled($request), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User && WebLoginRealm::enabled()
            && $request->session()->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $request->session()->get('mfa_verified') === true, 403);

        $params = $request->query();
        abort_unless(array_diff(array_keys($params), ['governorate', 'district', 'after']) === []
            && $request->getContent() === '', 422);
        foreach ($params as $value) {
            abort_unless(is_string($value) && preg_match('/\ALI-IQ-[A-Z0-9_-]{1,58}\z/', $value) === 1, 422);
        }
        abort_if(isset($params['district']) && ! isset($params['governorate']), 422);

        try {
            return DB::transaction(function () use ($params, $actor, $request): array {
                DB::statement("SET LOCAL statement_timeout = '2000ms'");
                abort_unless(WebLoginRealm::allows($actor, WebLoginRealm::PLATFORM)
                    && WebLoginRealm::currentEpoch() === $request->session()->get('web_login_epoch'), 403);

                $level = 'governorates';
                $query = DB::table($level)->where('country_id', 'IQ');
                if (isset($params['governorate'])) {
                    $parent = $this->resolveParent($query, $params['governorate']);
                    $level = 'districts';
                    $query = DB::table($level)->where('governorate_id', $parent);
                }
                if (isset($params['district'])) {
                    $parent = $this->resolveParent($query, $params['district']);
                    $level = 'subdistricts';
                    $query = DB::table($level)->where('district_id', $parent);
                }
                if (isset($params['after'])) {
                    abort_unless((clone $query)->where('code', $params['after'])->exists(), 404);
                    $query->where('code', '>', $params['after']);
                }

                $page = $query->orderBy('code')->limit(self::PAGE_SIZE + 1)
                    ->get(['code', 'name_ar as ar', 'name_en as en']);
                $rows = $page->take(self::PAGE_SIZE);
                Audit::record('platform.geography.viewed', $actor->id);

                return [
                    'level' => $level,
                    'rows' => $rows->all(),
                    'next' => $page->count() > self::PAGE_SIZE ? $rows->last()->code : null,
                ];
            });
        } catch (QueryException) {
            abort(503, 'Directory unavailable.');
        }
    }

    private function resolveParent(Builder $query, string $code): string
    {
        $id = $query->where('code', $code)->value('id');
        abort_unless(is_string($id), 404);

        return $id;
    }
}
