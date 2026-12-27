<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamReader;
use App\Domain\Lis\{Catalogue,BookingDirectory};
use App\Services\Audit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\Request;

final class WorkspaceShell
{
    public function read($db,$org,$actor,$manager,$url,Request $request)
    {
        $table=fn($name)=>$db->table('laboratory_workspace.'.$name)->where('organization_id',$org);
        $staff=app(LaboratoryTeamReader::class)->eligible($db,$org)->where('m.status','active');
        $member=(clone $staff)->where('m.user_id',$actor)->value('m.id');
        abort_unless($manager || $member,403);
        $duty=\App\Domain\Lis\WorkspaceAccess::duty($db,$org,$member);
        $workspace=route('laboratory.workspace',['organization'=>$org]);
        $links=[['home','الرئيسية',$workspace,'Overview'],['bell','الإشعارات والمهام',$url.'?hub=1','Task centre']];
        $add=function($icon,$title,$path,$en)use(&$links,$url){$links[]=[$icon,$title,$url.$path,$en];};
        $desk=$manager || $duty==='desk';
        $lab=$desk || $duty==='labels';
        $review=$manager || $duty==='reviewer';
        $tech=$review || str_starts_with($duty,'result:');
        if ($lab) $add('activity','الاستقبال والعينات','#flow','Reception and samples');
        if ($desk) {
            $add('user','ملفات المرضى','#patients','Patient files');
            $add('calendar','الحجوزات','#appointments','Appointments');
            $add('income','الصندوق','#cash','Cash desk');
        }
        if ($tech) $add('labs','إدخال النتائج','?work=1#jobs','Results');
        if ($review) $add('requests','التقارير','?work=1#reports','Reports');
        if ($manager) {
            $add('plans','دليل التحاليل','#catalog','Catalogue');
            $add('chart','الإحصائيات','?stock=insights-now','Analytics');
            $add('income','المخزن والمالية','?stock=now','Inventory and finance');
            $add('security','صلاحيات المختبر','#roles','Lab permissions');
        }
        if ($manager || $duty==='quality') $add('check','إدارة الجودة','?qc=1','Quality');
        if ($manager || $duty==='archive') $add('copy','الوثائق','?docs=1','Documents');
        if ($manager || $duty==='hr') $add('invite','الموارد البشرية','?hr=1','Human resources');
        if ($member) $add('clock','بوابتي الشخصية','?employee=1','My portal');
        if ($lab) $add('leaf','مساحة التدريب','?training=1','Training');
        $headers=['Cache-Control'=>'private, no-store'];
        if ($request->isMethod('post')) {
            abort_if(array_diff(array_keys($request->post()),['q','_token']),422);
            $term=$request->post('q');
            abort_unless(is_string($term) && mb_strlen(trim($term))>=2 && mb_strlen($term)<=80,422);
            $matches=[];
            $push=function($type,$label,$path)use(&$matches,$term,$url){
                if (count($matches)<24 && mb_stripos($label,trim($term))!==false) $matches[]=[$type,$label,$url.$path];
            };
            if ($lab) {
                $visit=$table('intake_events')->where('code',trim($term))->value('intake');
                if (!$visit) $visit=$table('intakes')->where('id',trim($term))->value('id');
                if ($visit) $matches[]=['طلب مختبر',$visit,$url.'#v'.$visit];
            }
            if ($manager || $duty==='archive') {
                $visible=[];
                foreach ($table('document_events')->orderBy('revision')->select('kind','document_id','payload')->cursor() as $event) {
                    $meta=json_decode(Crypt::decryptString($event->payload),true,8,JSON_THROW_ON_ERROR);
                    $id=$event->document_id;
                    if ($event->kind==='create' && ($manager || $meta['scope']==='shared')) $visible[$id]=$meta['title'];
                    if (isset($visible[$id]) && $event->kind==='revise') $visible[$id]=$meta['title'];
                }
                foreach ($visible as $id=>$title) $push('وثيقة',$title,'?docs=1#d'.$id);
            }
            $tasks=$table('task_events')->where('kind','assign');
            if (!$manager) $tasks->where('member',$member);
            foreach ($tasks->select('task','payload')->orderByDesc('created_at')->cursor() as $row) {
                if (count($matches)>=24) break;
                $push('مهمة',json_decode(Crypt::decryptString($row->payload),true,8,JSON_THROW_ON_ERROR)['title'],'?hub=1#t'.$row->task);
            }
            if ($manager) {
                foreach (Catalogue::items(Catalogue::definitions($table('demo_prices'))) as $id=>$test)
                    $push('تحليل',$test[0].' · '.$test[1],'#test38-'.$id);
                foreach ($staff->pluck('u.email','m.id') as $id=>$email) $push('موظف',$email,'?hr=1#staff38-'.$id);
            }
            Audit::record('laboratory.workspace.search',$actor,$org);
            return response()->json(compact('matches'),200,$headers);
        }
        $stats=null;
        if ($manager && $request->header('X-LI-Overview')==='1') {
            $now=now('Asia/Baghdad');
            $start=$now->copy()->startOfDay();
            $week=[];
            for ($i=6;$i>=0;$i--) $week[$start->copy()->subDays($i)->toDateString()]=0;
            foreach ($table('intakes')->where('created_at','>=',$start->copy()->subDays(6)->utc())
                ->selectRaw("to_char(created_at AT TIME ZONE 'Asia/Baghdad','YYYY-MM-DD') as day, count(*) as n")->groupByRaw('1')->get() as $row)
                if (isset($week[$row->day])) $week[$row->day]=(int)$row->n;
            $cap=BookingDirectory::forMonth($db,$now->format('Y-m'))->get($org);
            $stats=['week'=>$week,'orders'=>end($week),'pending'=>$table('bookings')->where('state','pending')->count(),
                'reports'=>$table('issued_reports')->where('created_at','>=',$start->copy()->utc())->count(),
                'quota'=>$cap?->quota,'used'=>$cap?->used];
            Audit::record('laboratory.overview.view',$actor,$org);
        }
        return response()->json(compact('links','stats'),200,$headers);
    }
}
