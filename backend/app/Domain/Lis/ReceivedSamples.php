<?php
declare(strict_types=1);

namespace App\Domain\Lis;

use Illuminate\Support\Collection;

final class ReceivedSamples
{
    public const TYPES=['دم كامل','مصل','بلازما','بول','براز','مسحة','أخرى'];

    public static function matching(Collection $rows, string $assay): Collection
    {
        return $rows->filter(function ($row) use ($assay) {
            if ($row->scope===null) return true; // pre-upgrade order-level label
            $data=json_decode($row->scope,true,8,JSON_THROW_ON_ERROR);
            return in_array($assay,$data['assays'],true);
        })->pluck('code');
    }

    /** Input is the current laboratory's scoped intake_events query. */
    public static function byIntake($events): Collection
    {
        return $events->whereIn('kind',['issue','receive','reject'])
            ->select('intake','code')->selectRaw('max(specimen::text) as scope')->groupBy('intake','code')
            ->havingRaw("count(*) filter (where kind='issue') = 1
                and count(*) filter (where kind='receive') = 1
                and count(*) filter (where kind='reject') = 0")
            ->get()->groupBy('intake');
    }

    public static function codes($events, string $id, string $assay): Collection
    {
        return self::matching(self::byIntake($events->where('intake',$id))->get($id,collect()),$assay);
    }
}
