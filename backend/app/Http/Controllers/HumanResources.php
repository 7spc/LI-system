<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamReader;
use App\Domain\Lis\WorkspaceAccess;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,Validator};

final class HumanResources
{
    public function handle($db,$org,$actor,$manager,Request $request,$url,bool $personal=false)
    {
        $name=$db->table('organizations')->where('id',$org)->where('type','laboratory')->value('display_name');
        abort_unless($name!==null,403);
        $home=$url.($personal?'?employee=1':'?hr=1');
        $now=now('Asia/Baghdad');
        $today=$now->toDateString();
        $month=$now->format('Y-m');
        $soon=$now->copy()->addDays(30)->toDateString();
        $roster=app(LaboratoryTeamReader::class)->eligible($db,$org)->where('m.status','active');
        if ($personal) $roster->where('m.user_id',$actor);
        $team=$roster->get(['m.id','m.user_id','u.email'])->keyBy('id');
        $self=$personal?$team->keys()->first():null;
        if ($personal) abort_unless($team->count()===1 && $self,403);
        $messages=$seen=[];
        $events=$db->table('laboratory_workspace.hr_events')->where('organization_id',$org);
        $profiles=$shifts=$present=$requests=$history=$times=[];
        $verbs=['notice'=>'إشعار إداري','seen'=>'قراءة إشعار','profile'=>'ملف وعقد','shift'=>'مناوبة','cancel'=>'إلغاء مناوبة','in'=>'حضور','out'=>'انصراف','leave'=>'إجازة','payroll'=>'راتب','approve'=>'موافقة','reject'=>'رفض','void'=>'عكس راتب'];
        foreach ((clone $events)->orderBy('created_at')->orderBy('token')->cursor() as $event) {
            $data=json_decode(Crypt::decryptString($event->payload),true,8,JSON_THROW_ON_ERROR);
            $id=$event->token;
            $kind=$event->kind;
            $at=\Illuminate\Support\Carbon::parse($event->created_at)->tz('Asia/Baghdad');
            $member=$data['member']??$requests[$data['ref']??'']['member']??null;
            if ($personal && $member!==$self) continue;
            if ($personal && in_array($kind,['notice','shift','cancel','approve','reject','void'],true)) {
                $subject=$requests[$data['ref']??'']['kind']??null;
                $messages[$id]=['time'=>$at->format('Y-m-d H:i'),'title'=>$verbs[$kind].($subject?' · '.$verbs[$subject]:''),
                    'text'=>match($kind){
                        'notice'=>$data['note'],
                        'shift'=>$data['start'].' — '.$data['end'],
                        'cancel'=>'ألغيت مناوبة '.$shifts[$data['ref']]['start'],
                        default=>$subject==='leave'?'راجع حالة طلب الإجازة.':'راجع تفاصيل كشف راتبك.'
                    }];
            }
            $detail=$data['note']??'';
            switch ($kind) {
                case 'notice': break;
                case 'seen': $seen[$data['ref']]=true; break;
                case 'profile':
                    $profiles[$member]=array_merge($data,['rev'=>$id]);
                    $detail=$data['name'].' · '.$data['job'].' · '.$data['contract'].' · '.$data['start'].' / '.($data['end']??'مفتوح').' · '.number_format((int)$data['base']);
                    break;
                case 'shift':
                    $shifts[$id]=$data;
                    $detail=$data['start'].' — '.$data['end'].' · '.$detail;
                    break;
                case 'cancel': unset($shifts[$data['ref']]); $detail.=' · '.$data['ref']; break;
                case 'in': $present[$member]=[$at,$id]; break;
                case 'out':
                    $start=$present[$member][0];
                    $times[]=[$member,$start->format('Y-m-d H:i'),$at->format('Y-m-d H:i'),intdiv($at->timestamp-$start->timestamp,60)];
                    unset($present[$member]);
                    break;
                case 'leave': case 'payroll':
                    $requests[$id]=$data+['employee'=>$profiles[$member]['name'],'job'=>$profiles[$member]['job'],'state'=>'pending','by'=>$event->actor];
                    $detail=($kind==='leave'?$data['start'].' — '.$data['end']:$data['month'].' · '.number_format((int)$data['net'])).' · '.$detail;
                    break;
                default:
                    $requests[$data['ref']]['state']=$kind;
                    $requests[$data['ref']]['decided']=$at->format('Y-m-d H:i');
                    $detail=$data['ref'].' · '.$detail;
            }
            $history[]=[$at->format('Y-m-d H:i'),$member,$verbs[$kind],$detail,substr($event->actor,-10),$id];
        }
        if ($request->isMethod('post')) {
            $fail=fn($msg)=>redirect($home,303)->with('hrError',$msg);
            if (!WorkspaceAccess::fresh($request->session())) return $fail('انتهت مهلة الحفظ. أعد تسجيل الدخول.');
            $f=$request->post();
            unset($f['_token']);
            $op=$f['kind']??'';
            if ($personal) {
                abort_unless(in_array($op,['in','out','leave','seen','pdf'],true) && !array_key_exists('member',$f),403);
                if ($op==='pdf') {
                    $language=$f['language']??'ar';
                    abort_unless(in_array($language,['ar','en'],true),422);
                    unset($f['language']);
                    $ref=$f['ref']??null;
                    abort_unless(is_string($ref) && count($f)===2,422);
                    $pay=$requests[$ref]??null;
                    abort_unless($pay && $pay['member']===$self && $pay['kind']==='payroll' && $pay['state']==='approve',403);
                    Audit::record('laboratory.employee.payslip',$actor,$org,$ref);
                    return EmployeeSlip::download($name,$pay,$ref,$home,$language==='en');
                }
                if ($op==='seen') abort_unless(is_string($f['ref']??null) && isset($messages[$f['ref']]) && !isset($seen[$f['ref']]),409);
                $f['member']=$self;
            } else abort_if($op==='seen',403);
            abort_unless(is_string($op) && isset($verbs[$op]) && $op!=='void',422);
            $decision=in_array($op,['approve','reject'],true);
            if ($decision) abort_unless($manager,403);
            $uid='required|ulid';
            $money='required|integer|min:0|max:1000000000';
            $note='required|string|max:250';
            $rules=['kind'=>'required|string','token'=>$uid,($decision?'ref':'member')=>$uid]+match($op){
                'notice'=>['note'=>$note], 'seen'=>['ref'=>$uid],
                'profile'=>['rev'=>'required|string|max:26','name'=>'required|string|max:100','job'=>'required|string|max:80','contract'=>'required|string|max:80','base'=>$money,
                    'start'=>'required|date_format:Y-m-d','end'=>'nullable|date_format:Y-m-d|after_or_equal:start'],
                'shift'=>['start'=>'required|date_format:Y-m-d\TH:i','end'=>'required|date_format:Y-m-d\TH:i|after:start','note'=>$note],
                'leave'=>['start'=>'required|date_format:Y-m-d','end'=>'required|date_format:Y-m-d|after_or_equal:start','note'=>$note],
                'payroll'=>['month'=>'required|date_format:Y-m','bonus'=>$money,'deduct'=>$money,'rev'=>$uid,'note'=>$note],
                'cancel'=>['ref'=>$uid,'note'=>$note],
                'in'=>[], 'out'=>['ref'=>$uid], default=>['note'=>$note]
            };
            if (array_diff_key($f,$rules)||Validator::make($f,$rules)->fails()) return $fail('راجع التواريخ والحقول والمبالغ.');
            foreach (['base','bonus','deduct'] as $moneyField) if (isset($f[$moneyField])) $f[$moneyField]=(int)$f[$moneyField];
            $token=$f['token'];
            unset($f['token']);
            if ((clone $events)->where('token',$token)->exists()) return $fail('الحركة مسجّلة مسبقاً.');
            if ($decision) {
                $pending=$requests[$f['ref']]??null;
                if (!$pending || $pending['state']!=='pending') return $fail('سبق اتخاذ القرار.');
                $f['member']=$pending['member'];
            }
            $member=$f['member'];
            $person=$team->get($member);
            if (!$person && !($manager && in_array($op,['reject','out','cancel'],true))) return $fail('العضوية غير نشطة.');
            $profile=$profiles[$member]??null;
            if ($op==='profile') {
                if (($profile['rev']??'new')!==$f['rev']) return $fail('تغيّر الملف. حدّث الصفحة.');
                if ($person->user_id===$actor && !$manager) abort(403);
            } elseif (!$profile && !in_array($op,['notice','seen'],true)) return $fail('أكمل الملف الوظيفي أولاً.');
            if ($op==='cancel' && ($shifts[$f['ref']]['member']??null)!==$member) return $fail('المناوبة غير متاحة.');
            if ($op==='in' && isset($present[$member])) return $fail('هناك حضور مفتوح.');
            if ($op==='out' && ($present[$member][1]??null)!==$f['ref']) return $fail('تغيّر سجل الحضور.');
            if (in_array($op,['shift','leave','in'],true)) {
                // A shift ending exactly at midnight excludes the next day.
                $from=substr($f['start']??$today,0,10);
                $until=substr($f['end']??$today,0,10);
                if ($op==='shift' && str_ends_with($f['end'],'T00:00'))
                    $until=\Illuminate\Support\Carbon::parse($until,'Asia/Baghdad')->subDay()->toDateString();
                if ($from<$profile['start'] || $until>($profile['end']??'9999-12-31')) return $fail('التاريخ خارج العقد.');
                foreach ($requests as $r)
                    if ($r['member']===$member && $r['kind']==='leave' && ($r['state']==='approve'||($op==='leave' && $r['state']==='pending'))
                        && $from<=$r['end'] && $until>=$r['start']) return $fail('تعارض مع إجازة.');
                if ($op==='shift') foreach ($shifts as $s)
                    if ($s['member']===$member && $f['start']<$s['end'] && $f['end']>$s['start']) return $fail('تعارض مع مناوبة.');
            }
            if ($op==='payroll') {
                if ($profile['rev']!==$f['rev'] || $f['month']>$month || $f['month']<substr($profile['start'],0,7)
                    || $f['month']>substr($profile['end']??'9999-12',0,7)) return $fail('راجع شهر الاستحقاق ونسخة العقد.');
                foreach ($requests as $r)
                    if ($r['member']===$member && $r['kind']==='payroll' && $r['month']===$f['month'] && in_array($r['state'],['pending','approve'],true))
                        return $fail('هناك راتب معلق أو مصروف لهذا الشهر.');
                $f['base']=$profile['base'];
                $f['net']=$f['base']+$f['bonus']-$f['deduct'];
                if ($f['net']<=0) return $fail('يجب أن يكون الصافي موجباً.');
            }
            if ($op==='approve') {
                abort_if($person->user_id===$actor,403);
                if ($pending['kind']==='payroll') {
                    if ($pending['rev']!==$profile['rev']) return $fail('تغيّر العقد. ارفض الطلب وأعد إعداد الراتب.');
                    if ($db->table('laboratory_workspace.operations')->where('organization_id',$org)->where('token',$token)->exists())
                        return $fail('معرّف الحركة مستخدم. حدّث الصفحة.');
                    $expense=['amount'=>$pending['net'],'category'=>'salary','note'=>'راتب '.$pending['month'].' · '.substr($member,-10),'payroll'=>$f['ref']];
                    $db->table('laboratory_workspace.operations')->insert(['organization_id'=>$org,'actor'=>$actor,'token'=>$token,'kind'=>'expense',
                        'payload'=>Crypt::encryptString(json_encode($expense,JSON_THROW_ON_ERROR))]);
                    Audit::record('laboratory.operations.expense',$actor,$org,$token);
                } else {
                    if (isset($present[$member]) && $pending['start']<=$today && $pending['end']>=$today) return $fail('يوجد حضور مفتوح.');
                    foreach ($shifts as $shift)
                        if ($shift['member']===$member && substr($shift['start'],0,10)<=$pending['end'] && $shift['end']>$pending['start'].'T00:00')
                            return $fail('توجد مناوبة متعارضة. راجع الجدول قبل الموافقة.');
                }
                if ($pending['kind']==='leave' && ($pending['start']<$profile['start'] || $pending['end']>($profile['end']??'9999-12-31'))) return $fail('الإجازة خارج العقد الحالي.');
            }
            $events->insert(['organization_id'=>$org,'actor'=>$actor,'token'=>$token,'kind'=>$op,
                'payload'=>Crypt::encryptString(json_encode($f,JSON_THROW_ON_ERROR))]);
            Audit::record('laboratory.hr.'.$op,$actor,$org,$token);
            $anchor=match($op){'seen'=>'messages','notice'=>'people','shift','cancel'=>'schedule','in','out'=>'attendance','profile'=>'people',default=>'requests'};
            return redirect($home.'#'.$anchor,303)->with('hrSaved','تم التسجيل · '.$verbs[$op]);
        }
        if ($personal) {
            Audit::record('laboratory.employee.view',$actor,$org);
            $profile=$profiles[$self]??null;
            $open=$present[$self]??null;
            uasort($shifts,fn($a,$b)=>$a['start']<=>$b['start']);
            $moment=$now->format('Y-m-d\TH:i');
            return response()->view('employee',compact('name','org','home','profile','open','times','shifts','requests','messages','seen','moment','today'))
                ->header('Cache-Control','private, no-store');
        }
        $pendingCount=$paid=0;
        foreach ($requests as $r) {
            if ($r['state']==='pending') $pendingCount++;
            if ($r['kind']==='payroll' && $r['state']==='approve' && $r['month']===$month) $paid+=$r['net'];
        }
        Audit::record('laboratory.hr.view',$actor,$org);
        return response()->view('hr',compact('team','profiles','present','shifts','requests','times','history','pendingCount','paid','today','soon','month','name','org','home','url','manager','actor'))
            ->header('Cache-Control','private, no-store');
    }
}
