<?php
declare(strict_types=1);

namespace App\Domain\Lis;

final class StockAllocation
{
    /** Plan the entire issue before recording any movement. */
    public static function plan(array $lots, array $required, string $today): ?array
    {
        ksort($lots);
        uasort($lots,static fn($a,$b)=>($a['expiry']??'9999-12-31') <=> ($b['expiry']??'9999-12-31'));
        $plan=[];
        foreach ($lots as $key=>$lot) {
            $item=$lot['item'];
            if (empty($required[$item]) || $lot['remaining']<=0 ||
                (!empty($lot['expiry']) && $lot['expiry']<$today)) continue;
            $qty=min($required[$item],$lot['remaining']);
            $plan[]=['lot'=>$key,'qty'=>$qty,'expected'=>$lot['remaining']];
            $required[$item]-=$qty;
        }
        return array_sum($required)===0 ? $plan : null;
    }
}
