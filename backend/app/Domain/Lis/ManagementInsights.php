<?php
declare(strict_types=1);

namespace App\Domain\Lis;

use Illuminate\Support\Carbon;

final class ManagementInsights
{
    public static function read($db,$org,$table,$period,$start,string $month,$now): array
    {
        $local=$start->copy()->tz('Asia/Baghdad');
        [$format,$first,$last,$axis]=match(strlen($month)){
            4=>['m',1,12,'الشهر'],
            7=>['d',1,$local->daysInMonth,'اليوم'],
            10=>['H',0,23,'الساعة']
        };
        $series=array_fill($first,$last-$first+1,['sales'=>0,'orders'=>0]);
        $staff=$tests=[];
        $columns=['orders'=>'الطلبات','samples'=>'الاستلام','reviews'=>'الإرسال','approved'=>'الاعتماد','reports'=>'التقارير'];
        $count=0;
        foreach ($period($table('intakes'))->select('actor','created_at','lines','gross','discount')->cursor() as $row) {
            $key=(int)Carbon::parse($row->created_at)->tz('Asia/Baghdad')->format($format);
            $series[$key]['sales']+=$row->gross-$row->discount;
            $series[$key]['orders']++;
            $staff[$row->actor]['orders']=($staff[$row->actor]['orders']??0)+1;
            foreach(json_decode($row->lines,true,16,JSON_THROW_ON_ERROR) as $line) {
                $code=$line['code'];
                $tests[$code]=($tests[$code]??0)+1;
                $count++;
            }
        }
        arsort($tests);
        foreach ([
            'samples'=>$table('intake_events')->where('kind','receive'),
            'reviews'=>$table('result_versions')->where('stage','review'),
            'approved'=>$table('result_versions')->where('stage','approved'),
            'reports'=>$table('issued_reports'),
        ] as $metric=>$query) {
            foreach ($period($query)->selectRaw('actor, count(*) as total')->groupBy('actor')->get() as $row)
                $staff[$row->actor][$metric]=(int)$row->total;
        }
        ksort($staff);
        $orders=array_sum(array_column($series,'orders'));
        $current=$now->format('Y-m');
        $capacity=BookingDirectory::forMonth($db,$current)->get($org);
        $today=$now->toDateString();
        return compact('series','axis','staff','columns','count','tests','orders','current','capacity','today');
    }
}
