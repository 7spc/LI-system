<?php

declare(strict_types=1);

namespace App\Domain\Lis;


final class ReceptionView
{
    public static function read($db,$organization,$manager,$desk,$appointments,$intakes,$events,$today,$patient): array
    {
        $pin=$manager?$db->table('laboratory_workspace.pins')->where('organization_id',$organization)->first():null;
        $calendar=$manager?$db->table('laboratory_workspace.openings')->where('organization_id',$organization)
            ->where('starts','>',now()->utc())->whereNotIn('starts',(clone $appointments)->select('starts')->whereNotIn('state',['cancelled','declined']))
            ->orderBy('starts')->get():collect();
        $capacity=$desk?BookingDirectory::forMonth($db,now('Asia/Baghdad')->format('Y-m'))->get($organization):null;
        $appointments=$desk?$appointments->orderByDesc('starts')->get():collect();
        foreach($appointments as $appointment) {
            $appointment->info=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($appointment->payload),true,12,JSON_THROW_ON_ERROR);
            unset($appointment->info['pin']);
        }
        $cash=$desk?(clone $events)->where('kind','payment')->where('created_at','>=',$today)->orderByDesc('created_at')->get():collect();
        $daily=(clone $intakes)->where('created_at','>=',$today);
        $summary=['orders'=>$daily->count(),'gross'=>$desk?$daily->sum('gross'):0,'discount'=>$desk?$daily->sum('discount'):0];
        if (!$desk) $intakes->select('id','actor','urgent','created_at','lines');
        $flow=$intakes->orderByDesc('urgent')->orderByDesc('created_at')->get();
        if (!$desk) $events->where('kind','<>','payment');
        $ledger=$events->orderBy('created_at')->get()->groupBy('intake');
        foreach ($flow as $row) {
            $log=$ledger->get($row->id,collect());
            $row->paid=$desk?$log->sum('amount'):0;
            $row->due=$desk?$row->gross-$row->discount-$row->paid:0;
            $row->samples=$log->whereNotNull('code')->groupBy('code');
            $row->items=json_decode($row->lines,true,16,JSON_THROW_ON_ERROR);
            if (!$desk) {
                $row->items=array_map(fn($item)=>array_intersect_key($item,['code'=>true,'title'=>true]),$row->items);
                unset($row->lines);
            }
            $missing=array_column($row->items,'code');
            foreach ($row->samples as $set) {
                $issued=$set->firstWhere('kind','issue');
                if (!$issued || !$set->contains('kind','receive')) continue;
                $missing=$issued->specimen===null ? [] : array_diff($missing,json_decode($issued->specimen,true,8,JSON_THROW_ON_ERROR)['assays']);
            }
            $row->pending=(bool)$missing || !$log->contains('kind','receive') || $row->samples->contains(fn($set)=>!$set->contains('kind','receive') && !$set->contains('kind','reject'));
        }
        $flow=$flow->sortBy(fn($r)=>$r->pending?0:1);
        $past=$patient?$flow->where('patient',$patient['id'])->sortByDesc('created_at'):collect();
        return compact('pin','calendar','capacity','appointments','cash','summary','flow','ledger','past');
    }
}
