<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class HandlesResults
{
    public function __construct(private readonly IssuesReports $reports) {}

    private function defaults22(): array
    {
        $groups=$map=[];
        foreach(\App\Domain\Lis\Catalogue::ITEMS as $i=>[$code,$title,$group]) {
            $groups[$group]??='D'.$i;
            $map[$code]=$groups[$group];
        }
        return [$groups,$map];
    }

    public function sections($db,$org)
    {
        [$groups]=$this->defaults22();
        $sections=collect();
        foreach($groups as $title=>$id) $sections->put($id,(object)['title'=>$title,'enabled'=>true,'revision'=>0]);
        foreach($db->table('laboratory_workspace.sections')->where('organization_id',$org)->orderBy('revision')->get() as $row)
            $sections->put($row->section,$row);
        return $sections;
    }

    public function workbench($db,$org,$actor,$manager,$duty,$sections,$request,$name,$url)
    {
        $home=$url.'?work=1';
        $table=fn($key)=>$db->table('laboratory_workspace.'.$key)->where('organization_id',$org);
        [, $map]=$this->defaults22();
        $routes=$table('routing')->orderByDesc('revision')->get()->unique('assay')->keyBy('assay');
        foreach($routes as $r) $map[$r->assay]=$r->section;
        $scope=substr($duty,7);
        $reviewer=$manager || $duty==='reviewer';
        if (!$reviewer) {
            $sections=$sections->only([$scope]);
            abort_unless($sections->get($scope)?->enabled,403);
        }
        $style=$table('report_styles')->orderByDesc('revision')->first();
        $brand=$style?json_decode(Crypt::decryptString($style->payload),true,8,JSON_THROW_ON_ERROR):
            ['headline'=>$name,'sub'=>'','contact'=>'','footer'=>'','theme'=>'jade','logo'=>''];
        $versions=$table('result_versions');
        $write=$request->isMethod('post');
        $form=$request->except('_token','work');
        $base=['organization_id'=>$org,'actor'=>$actor];
        $back=fn($msg)=>redirect($home,303)->with('warning22',$msg);
        if ($write) {
            if (!\App\Domain\Lis\WorkspaceAccess::fresh($request->session())) return $back('انتهت مهلة التعديل. أعد تسجيل الدخول.');
            $op=$form['op']??'';
            if (in_array($op,['brand','approve','return','issue','pdf'],true)) {
                abort_unless($reviewer,403);
                return $this->reports->reportAction($form,$table,$base,$manager,$sections,$brand,$style,$home,$name);
            }
            abort_if(!$manager && $reviewer,403);
            $rules=['op'=>'required|in:section,route,draft,review','revision'=>'required|integer|min:0','section'=>'required|string|max:26'];
            if ($op==='section') $rules+=['title'=>'required|string|max:64','enabled'=>'required|in:0,1'];
            else $rules['assay']='required|string|max:24';
            if (in_array($op,['draft','review'],true)) {
                $rules+=['intake'=>'required|ulid','scan'=>'required|string|digits:14','note'=>'nullable|string|max:500',
                    'rows'=>'required|array|min:1|max:32','rows.*'=>'array:label,value,unit,range',
                    'rows.*.label'=>'required|string|max:70','rows.*.value'=>'required|string|max:160',
                    'rows.*.unit'=>'nullable|string|max:40','rows.*.range'=>'nullable|string|max:100'];
            }
            if (array_diff_key($form,$rules) || Validator::make($form,$rules)->fails())
                return $back('راجع الحقول ورقم الباركود. كل سطر يحتاج اسم وقيمة.');
            $sid=$form['section'];
            $rev=(int)$form['revision'];
            $section=$sections->get($sid);
            if ($op==='section') {
                abort_unless($manager,403);
                if ($sid==='new') $sid=(string)Str::ulid();
                elseif (!$section || $rev!==(int)$section->revision) return $back('تغير القسم. راجع أحدث نسخة.');
                $title=trim($form['title']);
                if ($title==='' || $sections->except([$sid])->contains(fn($s)=>mb_strtolower($s->title)===mb_strtolower($title)))
                    return $back('اختر اسماً مختلفاً للقسم.');
                $table('sections')->insert($base+['section'=>$sid,'title'=>$title,'enabled'=>$form['enabled']==='1','revision'=>$rev+1]);
            } elseif ($op==='route') {
                abort_unless($manager && $section?->enabled && isset($map[$form['assay']]),403);
                if ((int)($routes->get($form['assay'])->revision??0)!==$rev) return $back('تغيّر التوزيع. حدّث الصفحة.');
                $table('routing')->insert($base+['section'=>$sid,'revision'=>$rev+1,'assay'=>$form['assay']]);
            } else {
                $code=$form['assay'];
                $id=$form['intake'];
                $key=['intake'=>$id,'assay'=>$code];
                $last=(clone $versions)->where($key)->orderByDesc('revision')->first();
                abort_unless($section?->enabled && ($last->section??$map[$code]??null)===$sid,403);
                $items=$table('intakes')->where('id',$id)->value('lines');
                abort_unless($items && in_array($code,array_column(json_decode($items,true),'code'),true),404);
                if ($rev!==(int)($last->revision??0) || in_array($last->stage??'',['review','approved'],true))
                    return $back('تغيّر إصدار النتيجة أو أُرسلت للمراجعة. لم تُستبدل النسخة المحفوظة.');
                $scan=$form['scan'];
                $actions=$table('intake_events')->where('intake',$id)->where('code',$scan)->pluck('kind');
                if (!$actions->contains('issue') || !$actions->contains('receive') || $actions->contains('reject') ||
                    ($last && $last->sample!==$scan)) return $back('العينة غير مستلمة أو لا تطابق الطلب أو المسودة.');
                $payload=Crypt::encryptString(json_encode(['rows'=>array_values($form['rows']),'note'=>$form['note']??''],JSON_THROW_ON_ERROR));
                $versions->insert($base+$key+['section'=>$sid,'sample'=>$scan,'revision'=>$rev+1,'stage'=>$op,'payload'=>$payload]);
            }
            Audit::record('laboratory.results.'.$op,$actor,$org,$id??null);
            return redirect($home.(isset($id)?'#jobs':'#departments'),303)
                ->with('saved22',match($op){'draft'=>'حُفظت المسودة','review'=>'أُرسلت للمراجعة الداخلية دون اعتماد',default=>'حُفظت الإعدادات'})
                ->with('focus22',isset($id)?$id.'-'.$code:'');
        }
        $logs=$versions->orderByDesc('revision')->get()->groupBy(fn($v)=>$v->intake.'-'.$v->assay);
        $received=$table('intake_events')->where('kind','receive')->get()->groupBy('intake');
        $jobs=collect();
        foreach($table('intakes')->select('id','lines','urgent','created_at')->orderByDesc('urgent')->orderBy('created_at')->get() as $order) {
            foreach(json_decode($order->lines,true,16,JSON_THROW_ON_ERROR) as $line) {
                $code=$line['code'];
                $title=$line["title"];
                $key=$order->id.'-'.$code;
                $history=$logs->get($key,collect());
                $last=$history->first();
                $sid=$last->section??$map[$code]??null;
                if (!$sections->has($sid)) continue;
                $samples=$received->get($order->id,collect())->pluck('code');
                $state=$last->stage??($samples->isEmpty()?'waiting':'ready');
                if (!$manager && $reviewer && !in_array($state,['review','approved'],true)) continue;
                $data=$last?json_decode(Crypt::decryptString($last->payload),true,16,JSON_THROW_ON_ERROR):['rows'=>[['label'=>$code,'value'=>'']],'note'=>''];
                $jobs->put($key,(object)compact('order','title','code','sid','history','last','samples','state','data'));
            }
        }
        Audit::record('laboratory.results.viewed',$actor,$org);
        $catalog=\App\Domain\Lis\Catalogue::ITEMS;
        $reports=collect();
        if ($reviewer) {
            $issued=$table('issued_reports')->pluck('serial','intake');
            foreach ($jobs->groupBy('order.id') as $id=>$group) {
                $order=$group->first()->order;
                if ($group->where('state','approved')->count()===count(json_decode($order->lines,true)))
                    $reports->put($id,$issued->get($id)??'');
            }
        }
        return response()->view('results-workbench',compact('name','home','url','manager','sections','jobs','map','routes','catalog','brand','style','reports','reviewer','actor'))
            ->header('Cache-Control','private, no-store');
    }
}
