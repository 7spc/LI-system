<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lis\{Catalogue, WorkspaceAccess};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, Validator};
use Illuminate\Validation\Rule;

final class QualityDesk
{
    public function handle($db,$org,$actor,$manager,Request $request,$url)
    {
        $home=$url.'?qc=1';
        $now=now('Asia/Baghdad');
        $today=$now->toDateString();
        $soon=$now->copy()->addDays(7)->toDateString();
        $name=$db->table('organizations')->where('type','laboratory')->where('id',$org)->value('display_name');
        abort_unless($name!==null,403);
        $table=fn($rel)=>$db->table('laboratory_workspace.'.$rel)->where('organization_id',$org);
        $catalog=Catalogue::items(Catalogue::definitions($table('demo_prices')));
        $devices=$cases=$checks=$history=$alerts=[];
        $verbs=['device'=>'إضافة جهاز','status'=>'حالة الجهاز','calibrate'=>'معايرة','check'=>'فحص جودة','action'=>'إجراء تصحيحي','return'=>'إعادة للمتابعة','close'=>'إغلاق'];
        foreach ($table('quality_events')->orderBy('created_at')->orderBy('token')->cursor() as $event) {
            $data=json_decode(Crypt::decryptString($event->payload),true,8,JSON_THROW_ON_ERROR);
            $id=$event->token;
            $kind=$event->kind;
            $date=\Illuminate\Support\Carbon::parse($event->created_at)->tz('Asia/Baghdad')->format('Y-m-d H:i');
            $device=$data['device']??($cases[$data['case']??'']['device']??$id);
            $note=$data['note']??'';
            if ($kind==='device') {
                $devices[$id]=$data+['active'=>true,'last'=>'—','rev'=>$id];
                $note=$data['serial'].' · '.$data['due'];
            } elseif ($kind==='calibrate') {
                $devices[$device]['due']=$data['due'];
                $devices[$device]['last']=$date;
                $devices[$device]['rev']=$id;
                $note.=' · التالي '.$data['due'];
            } elseif ($kind==='status') {
                $devices[$device]['active']=$data['active']==='1';
                $devices[$device]['rev']=$id;
                $note=($devices[$device]['active']?'تشغيل':'إيقاف').' · '.$note;
            } elseif ($kind==='check') {
                $checks[$id]=$data+['date'=>$date];
                if ($data['decision']==='flag') $cases[$id]=['state'=>'open','rev'=>$id,'date'=>$date]+$data;
                $note=$data['assay'].' · '.$data['lot'].' · '.$data['reading'].' · '.($data['decision']==='flag'?'متابعة':'مقبول').' · '.$note;
            } else {
                $case=$data['case'];
                $cases[$case]['state']=match($kind){'action'=>'review','return'=>'open','close'=>'closed'};
                $cases[$case]['rev']=$id;
                $cases[$case]['latest']=$note;
                $note=$case.' · '.$note;
            }
            $history[]=[$date,$verbs[$kind],$devices[$device]['name'].' · '.$devices[$device]['serial'],$note,substr($event->actor,-10),$id];
        }
        if ($request->isMethod('post')) {
            $fail=fn($msg)=>redirect($home,303)->with('qcError',$msg);
            if (!WorkspaceAccess::fresh($request->session())) return $fail('انتهت مهلة الحفظ. أعد تسجيل الدخول.');
            $f=$request->except('_token','qc');
            $op=$f['kind']??'';
            abort_unless(is_string($op) && isset($verbs[$op]),422);
            if (in_array($op,['device','status','close','return'],true)) abort_unless($manager,403);
            if ($op==='check') {
                if (!is_string($f['device']??null) || array_key_exists('rev',$f)) abort(422);
                [$f['device'],$f['rev']]=array_pad(explode(':',$f['device'],2),2,null);
            }
            $uid='required|ulid';
            $due='required|date_format:Y-m-d|after_or_equal:'.$today;
            $note='required|string|min:3|max:500';
            $rules=['token'=>$uid,'kind'=>'required|string']+match($op) {
                'device'=>['name'=>'required|string|max:80','serial'=>'required|string|max:60','due'=>$due],
                'status'=>['device'=>$uid,'rev'=>$uid,'active'=>'required|in:0,1','note'=>$note],
                'calibrate'=>['device'=>$uid,'rev'=>$uid,'due'=>$due,'note'=>$note],
                'check'=>['device'=>$uid,'rev'=>$uid,'assay'=>['required','string',Rule::in(array_column($catalog,0))],
                    'lot'=>'required|string|max:60','reading'=>'required|string|max:120','decision'=>'required|string|in:ok,flag',
                    'note'=>'nullable|string|max:500'],
                default=>['case'=>$uid,'rev'=>$uid,'note'=>$note]
            };
            if (array_diff_key($f,$rules) || Validator::make($f,$rules)->fails()) return $fail('راجع الحقول والموعد، واكتب وصفاً واضحاً.');
            $token=$f['token'];
            if ($table('quality_events')->where('token',$token)->exists()) return $fail('سبق تسجيل هذه الحركة.');
            if ($op==='device') {
                foreach ($devices as $row)
                    if (mb_strtolower($row['serial'])===mb_strtolower($f['serial'])) return $fail('الرقم التسلسلي مسجّل سابقاً.');
            } elseif (isset($f['device'])) {
                $row=$devices[$f['device']]??null;
                if (!$row || $row['rev']!==$f['rev'] || ($op==='check' && !$row['active'])) return $fail('راجع حالة الجهاز وحدّث الصفحة.');
            } else {
                $row=$cases[$f['case']]??null;
                if (!$row || $row['rev']!==$f['rev'] || $row['state']!==($op==='action'?'open':'review'))
                    return $fail('تغيّرت حالة المتابعة. حدّث الصفحة.');
            }
            unset($f['token'],$f['kind']);
            $table('quality_events')->insert(['organization_id'=>$org,'actor'=>$actor,'token'=>$token,'kind'=>$op,
                'payload'=>Crypt::encryptString(json_encode($f,JSON_THROW_ON_ERROR))]);
            Audit::record('laboratory.quality.'.$op,$actor,$org,$token);
            return redirect($home.'#'.match($op){'device','status','calibrate'=>'devices',default=>'cases'},303)->with('qcSaved','تم الحفظ · '.$verbs[$op]);
        }
        foreach ($devices as $row)
            if ($row['due']<=$soon) $alerts[]=$row['name'].' · '.$row['serial'].' · '.($row['due']<$today?'متأخرة':'قريبة').' · '.$row['due'];
        $pending=array_filter($cases,fn($row)=>$row['state']!=='closed');
        Audit::record('laboratory.quality.view',$actor,$org);
        return response()->view('quality',compact('home','url','org','name','manager','today','devices','pending','checks','alerts','history','catalog'))
            ->header('Cache-Control','private, no-store');
    }
}
