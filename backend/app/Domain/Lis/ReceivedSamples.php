<?php
declare(strict_types=1);

namespace App\Domain\Lis;

use Illuminate\Support\Collection;

final class ReceivedSamples
{
    /** Input is the current laboratory's scoped intake_events query. */
    public static function byIntake($events): Collection
    {
        return $events->whereIn('kind',['issue','receive','reject'])
            ->select('intake','code')->groupBy('intake','code')
            ->havingRaw("count(*) filter (where kind='issue') = 1
                and count(*) filter (where kind='receive') = 1
                and count(*) filter (where kind='reject') = 0")
            ->get()->groupBy('intake');
    }

    public static function codes($events, string $id): Collection
    {
        return self::byIntake($events->where('intake',$id))->get($id,collect())->pluck('code');
    }
}
