<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Crypt,Validator,RateLimiter};
use Illuminate\Support\Str;

trait HandlesBookings
{
    private function bookingDesk($db,$org,$actor,$manager,$url,$f,$registry,$prices)
    {
        $op=$f['booking_action'];
        $now=now('Asia/Baghdad');
        $back=fn($msg)=>redirect($url.'#appointments',303)->with('lis_warning',$msg);
        $done=fn($msg)=>redirect($url.'#appointments',303)->with('lis_success',$msg);
        if (in_array($op,['pin','unpin'],true)) {
            abort_unless($manager,403);
            $pins=$db->table('laboratory_workspace.pins')->where('organization_id',$org);
            if ($op==='unpin') $pins->delete();
            else {
                if (Validator::make($f,['latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180'])->fails())
                    return $back('راجع إحداثيات موقع المختبر.');
                $values=['latitude'=>$f['latitude'],'longitude'=>$f['longitude']];
                if ((clone $pins)->exists()) $pins->update($values);
                else $pins->insert(['organization_id'=>$org]+$values);
            }
            Audit::record('laboratory.map.'.$op,$actor,$org);
            return $done('تم تحديث موقع المختبر.');
        }
        if (in_array($op,['close','reopen'],true)) {
            abort_unless($manager,403);
            if (Validator::make($f,['at'=>'required|date_format:Y-m-d H:i'])->fails()) return $back('وقت غير صحيح.');
            $at=Carbon::createFromFormat('!Y-m-d H:i',$f['at'],'Asia/Baghdad')->utc();
            if ($at<=$now || $db->table('laboratory_workspace.bookings')->where('organization_id',$org)
                ->where('starts',$at)->whereNotIn('state',['cancelled','declined'])->exists())
                return $back('الوقت محجوز أو مضى.');
            $changed=$db->table('laboratory_workspace.openings')->where('organization_id',$org)->where('starts',$at)->update(['closed'=>$op==='close']);
            abort_unless($changed,404);
            Audit::record('laboratory.calendar.'.$op,$actor,$org);
            return $done('تم تحديث إتاحة الموعد.');
        }
        if ($op==='publish') {
            abort_unless($manager,403);
            if (Validator::make($f,['date'=>'required|date_format:Y-m-d','hour'=>'required|date_format:H:i',
                'count'=>'required|integer|min:1|max:32','step'=>'required|in:15,30,60'])->fails()) return $back('راجع أوقات العمل.');
            $first=Carbon::createFromFormat('!Y-m-d H:i',$f['date'].' '.$f['hour'],'Asia/Baghdad');
            $last=$first->copy()->addMinutes(($f['count']-1)*$f['step']);
            $plan=PatientPortal::directory($db,$first->format('Y-m'))->get($org);
            if (!$plan || $first<=$now || $last->toDateString()!==$first->toDateString() ||
                $last>=Carbon::parse($plan->ends) || $last>$now->copy()->addDays(90)) return $back('اختر مواعيد مستقبلية في يوم واحد ضمن 90 يوماً ومدة الاشتراك.');
            $count=0;
            for($i=0;$i<$f['count'];$i++) {
                $count+=$db->table('laboratory_workspace.openings')->insertOrIgnore(['organization_id'=>$org,
                    'actor'=>$actor,'starts'=>$first->copy()->addMinutes($i*$f['step'])->utc()]);
            }
            Audit::record('laboratory.calendar.publish',$actor,$org);
            return $done("تم نشر $count موعد جديد.");
        }
        abort_unless(is_string($f['booking']??null) && in_array($op,['confirm','decline','arrive'],true),422);
        $query=$db->table('laboratory_workspace.bookings')->where('organization_id',$org)->where('id',$f['booking']);
        $b=$query->lockForUpdate()->first();
        if (!$b || !in_array($b->state,['pending','confirmed'],true)) return $back('تغيّرت حالة الحجز.');
        if ($op==='confirm' && ($b->state!=='pending' || Carbon::parse($b->starts)->isPast())) return $back('انتهى وقت الموعد أو سبق تأكيده.');
        $state=$op==='confirm'?'confirmed':'declined';
        $intake=null;
        if ($op==='arrive') {
            if ($b->state!=='confirmed' || Carbon::parse($b->starts)->tz('Asia/Baghdad')->toDateString()!==$now->toDateString())
                return $back('يُسجّل الحضور يوم الموعد بعد التأكيد.');
            $data=json_decode(Crypt::decryptString($b->payload),true,12,JSON_THROW_ON_ERROR);
            $limit='checkin25:'.$b->id;
            if (RateLimiter::tooManyAttempts($limit,5)) return $back('انتظر قبل محاولة التحقق مجدداً.');
            if (($f['verified']??null)!=='yes' || !is_string($f['pin']??null) || !hash_equals($data['pin'],$f['pin'])) {
                RateLimiter::hit($limit,300);
                return $back('تحقق من الهوية ورمز الحضور وموافقة المراجع.');
            }
            foreach($data['tests'] as $i=>$test) {
                if (!(clone $prices)->where('item',$i)->orderByDesc('revision')->value('enabled'))
                    return $back('تحليل غير متاح حالياً. راجع الدليل قبل تسجيل الحضور.');
            }
            $p=$data['profile'];
            $lookup=hash_hmac('sha256',implode('|',['patient',$org,$p['mobile'],$p['birth'],mb_strtolower(preg_replace('/\s+/u',' ',trim($p['full_name'])))]),app('encrypter')->getKey());
            $patient=(clone $registry)->where('lookup',$lookup)->value('id');
            if (!$patient) {
                $patient=(string)Str::ulid();
                $registry->insert(['organization_id'=>$org,'id'=>$patient,'lookup'=>$lookup,
                    'payload'=>Crypt::encryptString(json_encode($p+['org'=>$org,'id'=>$patient],JSON_THROW_ON_ERROR)),
                    'recorded_by'=>$actor,'consent_by'=>'self','notice_version'=>'v25']);
                Audit::record('laboratory.patient.registered',$actor,$org,$patient);
            }
            $intake=(string)Str::ulid();
            $db->table('laboratory_workspace.intakes')->insert(['organization_id'=>$org,'id'=>$intake,'patient'=>$patient,
                'actor'=>$actor,'urgent'=>false,'memo'=>Crypt::encryptString('["",""]'),
                'lines'=>json_encode(array_values($data['tests']),JSON_THROW_ON_ERROR),'gross'=>array_sum(array_column($data['tests'],'price')),
                'discount'=>0,'notice_version'=>'v25']);
            $state='arrived';
            Audit::record('laboratory.intake.create',$actor,$org,$intake);
        }
        $query->update(['state'=>$state,'intake'=>$intake,'updated_at'=>$now->utc(),'actor'=>$actor]);
        request()->attributes->set('li.changed',\App\Services\MobileSignal::channel($b->account));
        Audit::record('laboratory.booking.'.$state,$actor,$org,$b->id);
        if ($intake) return redirect($url.'#v'.$intake,303)->with('focus21',$intake)->with('lis_success','تم فتح الطلب بسعر الحجز. سجّل الدفعة من الطابور.');
        return $done('تم تحديث الحجز.');
    }
}
