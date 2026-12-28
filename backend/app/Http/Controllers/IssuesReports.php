<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Domain\Lis\ReceivedSamples;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class IssuesReports
{
    public function reportAction($form,$table,$base,$manager,$sections,$brand,$style,$home,$name)
    {
        $op=$form['op'];
        $org=$base['organization_id'];
        $actor=$base['actor'];
        $error=fn($msg)=>redirect($home,303)->with('warning22',$msg);
        $rules=match($op) {
            'brand'=>['headline'=>'required|string|max:80','sub'=>'nullable|string|max:110',
                'footer'=>'nullable|string|max:160','contact'=>'nullable|string|max:120',
                'logo'=>'nullable|string|max:21500','theme'=>'required|in:jade,navy,plum','revision'=>'required|integer|min:0'],
            'approve','return'=>['intake'=>'required|ulid','assay'=>'required|string|max:24','revision'=>'required|integer|min:1',
                'reason'=>($op==='return'?'required':'nullable').'|string|max:500'],
            'pdf'=>['intake'=>'required|ulid','language'=>'sometimes|string|in:ar,en'],
            default=>['intake'=>'required|ulid']
        };
        $rules['op']='required|string';
        if (array_diff_key($form,$rules)||Validator::make($form,$rules)->fails())
            return $error('راجع الحقول. الإرجاع يحتاج سبباً واضحاً.');
        $pack=fn($data)=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR));
        $unpack=fn($payload)=>json_decode(Crypt::decryptString($payload),true,32,JSON_THROW_ON_ERROR);
        if ($op==='brand') {
            abort_unless($manager,403);
            $rev=(int)($style->revision??0);
            if ($rev!==(int)$form['revision']) return $error('تغيّرت الترويسة. راجع آخر نسخة.');
            $logo=$form['logo']??'';
            if ($logo!=='') {
                $raw=base64_decode($logo,true);
                $size=$raw?@getimagesizefromstring($raw):false;
                if (!$size || $size[2]!==IMAGETYPE_JPEG || max($size[0],$size[1])>600 || strlen($raw)>16000)
                    return $error('تعذّر حفظ الشعار. اختر صورة أصغر.');
            }
            foreach ($brand as $key=>$value) $brand[$key]=$form[$key]??'';
            $table('report_styles')->insert($base+['revision'=>$rev+1,'payload'=>$pack($brand)]);
            Audit::record('laboratory.reports.style',$actor,$org);
            return redirect($home.'#brand',303)->with('saved22','حُفظ التصميم للإصدارات الجديدة.');
        }
        $id=$form['intake'];
        $order=$table('intakes')->where('id',$id)->first();
        abort_unless($order,404);
        $issued=$table('issued_reports')->where('intake',$id)->first();
        $versions=$table('result_versions')->where('intake',$id)->orderByDesc('revision')->get()->unique('assay')->keyBy('assay');
        if (in_array($op,['approve','return'],true)) {
            abort_if($issued!==null,409);
            $v=$versions->get($form['assay']);
            if (!$v || $v->stage!=='review' || (int)$v->revision!==(int)$form['revision'])
                return $error('تغيّر الإصدار أو سبق اتخاذ القرار.');
            abort_unless($sections->get($v->section)?->enabled,403);
            if ($actor===$v->actor) return $error('يلزم مدقّق آخر لاتخاذ القرار.');
            $approved=$op==='approve';
            if ($approved) {
                $lines=json_decode($order->lines,true,16,JSON_THROW_ON_ERROR);
                if (!in_array($v->assay,array_column($lines,'code'),true)
                    || !ReceivedSamples::codes($table('intake_events'),$id,$v->assay)->containsStrict($v->sample))
                    return $error('تعذّر الاعتماد. راجع التحليل وباركود العينة المستلمة لهذا الطلب.');
            }
            $table('result_versions')->insert($base+['intake'=>$id,'assay'=>$v->assay,'revision'=>$v->revision+1,
                'section'=>$v->section,'sample'=>$v->sample,'payload'=>$v->payload,'stage'=>$approved?'approved':'returned',
                'reason'=>!isset($form['reason'])?null:Crypt::encryptString($form['reason'])]);
            Audit::record('laboratory.results.'.$op,$actor,$org,$id);
            return redirect($home.'#jobs',303)->with('saved22',$approved?'اعتُمدت النتيجة داخلياً.':'أُعيدت النتيجة للتصحيح.');
        }
        if (!$issued) {
            abort_unless($op==='issue',409);
            $samples=ReceivedSamples::byIntake($table('intake_events')->where('intake',$id))->get($id,collect());
            $tests=[];
            foreach(json_decode($order->lines,true,16,JSON_THROW_ON_ERROR) as $line) {
                $v=$versions->get($line['code']);
                if (!$v || $v->stage!=='approved') return $error('يجب اعتماد جميع تحاليل الطلب أولاً.');
                if (!ReceivedSamples::matching($samples,$line['code'])->containsStrict($v->sample) || !$sections->get($v->section)?->enabled)
                    return $error('تعذّر إصدار التقرير. راجع العينة والقسم لكل تحليل.');
                $tests[]=['title'=>$line['title'],'code'=>$line['code'],'department'=>$sections->get($v->section)->title,
                    'rows'=>$unpack($v->payload)['rows'],'sample'=>$v->sample,'by'=>$v->actor,'time'=>$v->created_at,'revision'=>$v->revision];
            }
            abort_unless($tests,409);
            $patient=$unpack($table('patient_registry')->where('id',$order->patient)->value('payload'));
            abort_unless($patient['org']===$org && $patient['id']===$order->patient,409);
            $serial=(string)Str::ulid();
            $report=['brand'=>$brand,'lab'=>$name,'serial'=>$serial,'intake'=>$id,'tests'=>$tests,
                'patient'=>$patient['full_name'],'file'=>$patient['id'],'birth'=>$patient['birth'],
                'ordered'=>$order->created_at,'issued'=>now('Asia/Baghdad')->toIso8601String()];
            $table('issued_reports')->insert($base+['intake'=>$id,'serial'=>$serial,'payload'=>$pack($report)]);
            \App\Services\MobileSignal::changed(\Illuminate\Support\Facades\DB::connection(),$org,$id);
            Audit::record('laboratory.reports.issued',$actor,$org,$id);
        } else {
            $report=$unpack($issued->payload);
            abort_unless(($report['intake']??null)===$id && ($report['file']??null)===$order->patient
                && ($report['serial']??null)===$issued->serial,409);
        }
        $pdf=$op==='pdf';
        $args=compact('report','home','pdf')+['english'=>($form['language']??'ar')==='en'];
        Audit::record('laboratory.reports.'.($pdf?'export':'view'),$actor,$org,$id);
        if (!$pdf) return response()->view('lab-report',$args);
        $html=view('lab-report',$args)->render();
        try {
            $process=new Process([(app()->environment('testing') ? (getenv('LI_TEST_RENDERER') ?: '/usr/bin/weasyprint') : '/usr/bin/weasyprint'),'-','-']);
            $process->setInput($html)->setTimeout(15)->run();
            if ($process->isSuccessful() && strlen($process->getOutput())<=4194304 && str_starts_with($process->getOutput(),'%PDF-'))
                return response($process->getOutput(),200,['Content-Type'=>'application/pdf',
                    'Content-Disposition'=>'attachment; filename="LI-'.$report['serial'].'.pdf"']);
        } catch (\Symfony\Component\Process\Exception\ExceptionInterface $e) {
            // The native local launcher may not have the container renderer.
        }
        return response()->view('lab-report',['pdf'=>false,'fallback'=>true]+$args);
    }
}
