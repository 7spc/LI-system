<?php

declare(strict_types=1);

namespace App\Domain\Lis;


final class BookingDirectory
{
    public static function forMonth($db,$month)
    {
        return collect($db->select('SELECT * FROM laboratory_workspace.directory25(?::date) ORDER BY priority,title',[$month.'-01'],false))->keyBy('org');
    }

    public static function canCheckIn($booking,$now): bool
    {
        return $booking->state==='confirmed'
            && \Illuminate\Support\Carbon::parse($booking->starts)->tz('Asia/Baghdad')->toDateString()===$now->toDateString();
    }

    public static function available($lab, $at): bool
    {
        return $lab && $lab->used < $lab->quota && $at->isFuture()
            && $at->lt(\Illuminate\Support\Carbon::parse($lab->ends));
    }

    public static function prices($db)
    {
        return collect($db->select('SELECT * FROM laboratory_workspace.menu289() ORDER BY item',[],false))->groupBy('org');
    }

    public static function openings($db)
    {
        return collect($db->select('SELECT * FROM laboratory_workspace.open25() ORDER BY starts',[],false))->groupBy('org');
    }
}
