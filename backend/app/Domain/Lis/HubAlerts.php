<?php
declare(strict_types=1);
namespace App\Domain\Lis;

use Illuminate\Support\Facades\Crypt;

final class HubAlerts
{
    private static function stream($table,string $relation): \Generator
    {
        foreach ($table($relation)->orderBy('created_at')->orderBy('token')->select('token','kind','payload')->cursor() as $row)
            yield [$row->token,$row->kind,json_decode(Crypt::decryptString($row->payload),true,16,JSON_THROW_ON_ERROR)];
    }

    public static function read($table,$manager,$member,$duty,$url,$now): array
    {
        $alerts=[];
        $add=function($label,$count,$path) use (&$alerts,$url) {
            if ($count>0) $alerts[]=[$label,$count,$url.$path];
        };
        $today=$now->toDateString();
        $soon=$now->copy()->addDays(30)->toDateString();
        if ($manager || $duty==='desk')
            $add('حجوزات بانتظار التأكيد',$table('bookings')->where('state','pending')->count(),'#appointments');
        if ($manager || in_array($duty,['desk','labels'],true)) {
            $samples=$table('intake_events')->whereIn('kind',['issue','receive','reject'])->groupBy('intake','code')
                ->havingRaw("count(*) filter (where kind='issue')=1 and count(*) filter (where kind<>'issue')=0")
                ->select('intake','code')->get()->count();
            $add('عينات صدرت ولم تُستلم',$samples,'#flow');
        }
        if ($manager || $duty==='reviewer' || str_starts_with($duty,'result:')) {
            $latest=$table('result_versions')->select('intake','assay','stage','section')->orderByDesc('revision')->get()
                ->unique(fn($v)=>$v->intake.':'.$v->assay);
            if ($manager || $duty==='reviewer') $add('نتائج بانتظار التدقيق',$latest->where('stage','review')->count(),'?work=1#jobs');
            if ($manager || str_starts_with($duty,'result:')) {
                $scope=$manager?$latest:$latest->whereStrict('section',substr($duty,7));
                if ($manager || $table('sections')->where('section',substr($duty,7))->orderByDesc('revision')->value('enabled')!==false)
                    $add('نتائج معادة للتصحيح',$scope->where('stage','returned')->count(),'?work=1#jobs');
            }
        }
        if ($manager) {
            $limits=$lots=$balance=[];
            foreach (self::stream($table,'operations') as [$id,$kind,$d]) {
                if ($kind==='item') $limits[$id]=$d['threshold'];
                if ($kind==='buy') foreach ($d['lines'] as $i=>$line) $lots[$id.'-'.$i]=$line;
                if ($kind==='issue'||$kind==='loss') $lots[$d['lot']]['qty']-=$d['qty'];
            }
            $expiring=0;
            foreach ($lots as $lot) {
                if (!$lot['qty']) continue;
                $date=$lot['expiry']??'9999-12-31';
                if ($date<=$soon) $expiring++;
                if ($date>=$today) $balance[$lot['item']]=($balance[$lot['item']]??0)+$lot['qty'];
            }
            $add('أصناف عند حد النقص أو دونه',count(array_filter($limits,fn($n,$id)=>($balance[$id]??0)<=$n,ARRAY_FILTER_USE_BOTH)),'?stock=now#alerts');
            $add('دفعات منتهية أو خلال 30 يوماً',$expiring,'?stock=now#alerts');
        }
        if ($manager || $duty==='quality') {
            $due=$cases=[];
            foreach (self::stream($table,'quality_events') as [$id,$kind,$d]) {
                if ($kind==='device'||$kind==='calibrate') $due[$d['device']??$id]=$d['due'];
                if ($kind==='check' && $d['decision']==='flag') $cases[$id]=true;
                if ($kind==='close') unset($cases[$d['case']]);
            }
            $limit=$now->copy()->addDays(7)->toDateString();
            $add('معايرات متأخرة أو خلال أسبوع',count(array_filter($due,fn($v)=>$v<=$limit)),'?qc=1#devices');
            $add('متابعات جودة مفتوحة',count($cases),'?qc=1#cases');
        }
        if ($manager || $duty==='archive') {
            $docs=[];
            foreach ($table('document_events')->select('document_id','kind','payload')->orderBy('revision')->cursor() as $event) {
                $id=$event->document_id;
                $d=json_decode(Crypt::decryptString($event->payload),true,8,JSON_THROW_ON_ERROR);
                if ($event->kind==='create' && ($manager || $d['scope']==='shared')) $docs[$id]=[];
                if (!isset($docs[$id])) continue;
                if (in_array($event->kind,['create','revise'],true)) $docs[$id]['expiry']=$d['expiry']??'9999-12-31';
                $docs[$id]['archived']=$event->kind==='archive';
            }
            $add('وثائق منتهية أو خلال 30 يوماً',count(array_filter($docs,fn($d)=>!$d['archived'] && $d['expiry']<=$soon)),'?docs=1');
        }
        $pending=$personal=$unread=$contracts=[];
        foreach (self::stream($table,'hr_events') as [$id,$kind,$d]) {
            if ($kind==='profile') $contracts[$d['member']]=$d['end']??'9999-12-31';
            if ($kind==='leave'||$kind==='payroll') $pending[$id]=$kind;
            if ($kind==='approve'||$kind==='reject') unset($pending[$d['ref']]);
            if (!$member) continue;
            if (($d['member']??null)===$member) {
                if ($kind==='payroll') $personal[$id]=true;
                if (in_array($kind,['notice','shift','cancel','approve','reject'],true)) $unread[$id]=true;
                if ($kind==='seen') unset($unread[$d['ref']]);
            }
            if ($kind==='void' && isset($personal[$d['ref']])) $unread[$id]=true;
        }
        if ($manager || $duty==='hr') {
            foreach (['leave'=>'إجازات معلّقة','payroll'=>'رواتب معلّقة'] as $key=>$label)
                $add($label,array_count_values($pending)[$key]??0,'?hr=1#requests');
            $add('عقود منتهية أو خلال 30 يوماً',count(array_filter($contracts,fn($v)=>$v<=$soon)),'?hr=1#people');
        }
        $add('رسائل شخصية غير مقروءة',count($unread),'?employee=1#messages');
        return $alerts;
    }
}
