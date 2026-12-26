<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt,Hash,Validator};
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

final class PatientPortal
{
    public static function directory($db,$month)
    {
        return collect($db->select('SELECT * FROM laboratory_workspace.directory25(?::date) ORDER BY priority,title',[$month.'-01'],false))->keyBy('org');
    }

    public function handle(Request $request)
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request) && config('database.connections.pgsql.database')==='li_browser_pilot_test',404);
        abort_if($request->query() || $request->allFiles() || $request->isJson(),422);
        $native=$request->header('X-LI-Native')==='1';
        $session=$request->session();
        $id=$session->get('app25');
        if ($id && $session->get('app26_device')!==$request->header('X-LI-Binding')) abort(403);
        $post=$request->isMethod('post');
        $form=$request->post();
        $op=$form['action']??'';
        $back=fn($msg)=>redirect('/patient',303)->with('message25',$msg);
        if ($post && $op==='logout') {
            $session->forget(['app25','app26_device']);
            $session->regenerate(true);
            return $back('تم تسجيل الخروج.');
        }
        $db=DB::connection();
        return $db->transaction(function() use($db,$session,$id,$post,$form,$op,$back,$native){
            $now=now('Asia/Baghdad');
            $accounts=$db->table('laboratory_workspace.app_accounts');
            $bind=fn($who)=>$db->selectOne("SELECT set_config('li.patient',?,true)",[$who],false);
            if (!$id) {
                if (!$post && $native) return response()->json(['csrf'=>csrf_token(),'message'=>$session->get('message25','')]);
                if (!$post) return response()->view('patient-home',['profile'=>null]);
                $create=$op==='signup';
                $rules=['action'=>'required|in:signup,login','phone'=>['required','string','regex:/^07[0-9]{9}$/D'],
                    'password'=>'required|string|min:10|max:64'];
                if ($create) $rules+=['name'=>'required|string|min:3|max:100','birth'=>'required|date_format:Y-m-d|after:1899-12-31|before_or_equal:'.$now->toDateString(),'agree'=>'accepted'];
                if (is_string($form['phone']??null)) $form['phone']=strtr($form['phone'],array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'),range(0,9)));
                if (Validator::make($form,$rules)->fails() || strlen($form['password'])>72) return $back('تحقق من الاسم والميلاد ورقم الهاتف وكلمة المرور والموافقة.');
                $key=hash_hmac('sha256','portal25|'.$form['phone'],app('encrypter')->getKey());
                $db->selectOne("SELECT set_config('li.login_key',?,true)",[$key],false);
                $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',[$key],false);
                $account=$accounts->where('login_key',$key)->first();
                if ($create && !$account) {
                    $who=(string)Str::ulid();
                    $bind($who);
                    $profile=['full_name'=>trim($form['name']),'birth'=>$form['birth'],'mobile'=>$form['phone']];
                    $accounts->insert(['login_key'=>$key,'id'=>$who,'secret'=>Hash::make($form['password']),
                        'profile'=>Crypt::encryptString(json_encode($profile,JSON_THROW_ON_ERROR))]);
                } elseif (!$create && $account && Hash::check($form['password'],$account->secret)) $who=$account->id;
                else return $back('تعذّر الدخول أو إنشاء الحساب. راجع بياناتك.');
                $session->regenerate(true);
                $session->put('app25',$who);
                if ($native) $session->put('app26_device',request()->header('X-LI-Binding'));
                return $back('أهلاً بك في تطبيق المريض.');
            }
            $bind($id);
            $account=$accounts->where('id',$id)->first();
            if (!$account) { $session->forget(['app25','app26_device']); return $back('سجّل الدخول من جديد.'); }
            $decode=fn($blob)=>json_decode(Crypt::decryptString($blob),true,32,JSON_THROW_ON_ERROR);
            $profile=$decode($account->profile);
            $health=$db->table('laboratory_workspace.mobile_profile')->where('account',$id);
            if ($native && $post && in_array($op,['saveHealth','clearHealth'],true)) {
                $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['patient:'.$id],false);
                $version=(int)((clone $health)->value('revision')??0);
                if (Validator::make($form,['revision'=>'required|integer|min:0','allergies'=>'nullable|string|max:300',
                    'medications'=>'nullable|string|max:300','conditions'=>'nullable|string|max:300','contact'=>'nullable|string|max:80'])->fails()
                    || (int)$form['revision']!==$version) return $back('راجع الحقول وأحدث إصدار للملف.');
                $data=$op==='clearHealth'?(object)[]:array_intersect_key($form,array_flip(['allergies','medications','conditions','contact']));
                $values=['payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),'revision'=>$version+1];
                if ($version) $health->update($values);
                else $health->insert(['account'=>$id]+$values);
                return $back($op==='clearHealth'?'مُسحت الملاحظات الشخصية.':'حُفظ الملف الصحي.');
            }
            $mine=$db->table('laboratory_workspace.bookings')->where('account',$id);
            $items=\App\Domain\Lis\Catalogue::ITEMS;
            $readPrices=fn()=>collect($db->select('SELECT * FROM laboratory_workspace.prices25() ORDER BY item',[],false))->groupBy('org');
            $readOpen=fn()=>collect($db->select('SELECT * FROM laboratory_workspace.open25() ORDER BY starts',[],false))->groupBy('org');
            if ($post && $op==='book') {
                if (Validator::make($form,['org'=>'required|ulid','token'=>'required|ulid','time'=>'required|date_format:Y-m-d H:i',
                    'tests'=>'required|array|min:1|max:12','tests.*'=>'required|integer|min:1','consent'=>'accepted'])->fails())
                    return $back('اختر الموعد والتحاليل وأكّد الموافقة.');
                $org=$form['org'];
                $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['patient:'.$id],false);
                $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['demo:'.$org],false);
                $time=Carbon::createFromFormat('!Y-m-d H:i',$form['time'],'Asia/Baghdad');
                $lab=self::directory($db,$time->format('Y-m'))->get($org);
                if (!$lab || $lab->used>=$lab->quota || $time<=now() || $time>=Carbon::parse($lab->ends) ||
                    !$readOpen()->get($org,collect())->contains(fn($slot)=>Carbon::parse($slot->starts)->equalTo($time)))
                    return $back('الموعد لم يعد متاحاً أو اكتمل رصيد الشهر.');
                if ((clone $mine)->where('id',$form['token'])->exists() ||
                    (clone $mine)->where('starts',$time->copy()->utc())->whereNotIn('state',['cancelled','declined'])->exists())
                    return $back('سبق تسجيل الطلب أو لديك حجز بنفس الموعد.');
                $prices=$readPrices()->get($org,collect())->keyBy('item');
                $tests=[];
                foreach ($form['tests'] as $i=>$rev) {
                    abort_unless(is_int($i) && isset($items[$i]),422);
                    $p=$prices->get($i);
                    if (!$p || (int)$rev!==(int)$p->revision) return $back('تغيّر دليل التحاليل. راجع الأسعار مجدداً.');
                    $tests[$i]=['code'=>$items[$i][0],'title'=>$items[$i][1],'price'=>$p->price,'revision'=>$p->revision];
                }
                $data=['tests'=>$tests,'profile'=>$profile,'lab'=>$lab->title,'pin'=>(string)random_int(10000000,99999999)];
                $mine->insert(['organization_id'=>$org,'account'=>$id,'id'=>$form['token'],'starts'=>$time->utc(),
                    'payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR))]);
                return redirect('/patient#visits',303)->with('message25','وصل الحجز إلى المختبر بانتظار التأكيد.');
            }
            if ($post && $op==='cancel') {
                abort_unless(is_string($form['booking']??null),422);
                $booking=(clone $mine)->where('id',$form['booking'])->first();
                abort_unless($booking,404);
                $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['demo:'.$booking->organization_id],false);
                $ok=$mine->where('id',$booking->id)->whereIn('state',['pending','confirmed'])->where('starts','>',now()->utc())
                    ->update(['state'=>'cancelled','updated_at'=>now()->utc()]);
                return $back($ok?'أُلغي الحجز وتحرر الموعد.':'لا يمكن إلغاء هذا الموعد.');
            }
            $progress=collect($db->select('SELECT * FROM laboratory_workspace.progress25()',[],false))->keyBy('booking');
            if ($post) {
                abort_unless($op==='report' && is_string($form['booking']??null),422);
                $blob=$progress->get($form['booking'])?->report;
                abort_unless($blob,403);
                if ($native) return response()->json(['report'=>$decode($blob)]);
                return response()->view('lab-report',['report'=>$decode($blob),'pdf'=>false,'patientView'=>true,'home'=>'/patient']);
            }
            $visits=$mine->orderByDesc('starts')->get();
            foreach($visits as $visit) $visit->data=$decode($visit->payload);
            $labs=self::directory($db,$now->format('Y-m'));
            $prices=$readPrices();
            $months=[$now->format('Y-m')=>$labs];
            $slots=[];
            foreach($readOpen() as $org=>$openings) {
                foreach($openings as $slot) {
                    $at=Carbon::parse($slot->starts)->tz('Asia/Baghdad');
                    $m=$at->format('Y-m');
                    $months[$m]??=self::directory($db,$m);
                    $lab=$months[$m]->get($org);
                    if ($lab && $at<Carbon::parse($lab->ends) && $lab->used<$lab->quota) $slots[$org][]=$at->format('Y-m-d H:i');
                }
            }
            if ($native) {
                $pins=collect($db->select('SELECT * FROM laboratory_workspace.visible_pins()',[],false))->keyBy('org');
                $cards=[];
                foreach ($labs as $org=>$lab) {
                    $menu=[];
                    foreach($prices->get($org,collect()) as $price) {
                        $menu[]=['item'=>$price->item,'title'=>$items[$price->item][1],'code'=>$items[$price->item][0],
                            'price'=>$price->price,'revision'=>$price->revision];
                    }
                    $cards[]=['id'=>$org,'name'=>$lab->title,'place'=>$lab->province.' · '.$lab->district,
                        'plan'=>$lab->plan,'delivery'=>$lab->delivery,'pin'=>$pins->get($org),'tests'=>$menu,
                        'slots'=>$slots[$org]??[],'token'=>(string)Str::ulid()];
                }
                $appointments=[];
                foreach($visits as $visit) {
                    $p=$progress->get($visit->id);
                    $appointments[]=['id'=>$visit->id,'lab'=>$visit->data['lab'],'state'=>$visit->state,
                        'time'=>Carbon::parse($visit->starts)->tz('Asia/Baghdad')->format('Y-m-d H:i'),
                        'cancel'=>in_array($visit->state,['confirmed','pending'],true) && Carbon::parse($visit->starts)->isFuture(),
                        'pin'=>$visit->state==='confirmed'?$visit->data['pin']:null,'tests'=>array_values($visit->data['tests']),
                        'received'=>(bool)$p?->received,'ready'=>(bool)$p?->ready,'report'=>!empty($p?->report)];
                }
                $row=$health->first();
                return response()->json(['csrf'=>csrf_token(),'message'=>$session->get('message25',''),
                    'profile'=>$profile,'health'=>$row?$decode($row->payload):(object)[],'revision'=>$row->revision??0,
                    'labs'=>$cards,'visits'=>$appointments]);
            }
            return response()->view('patient-home',compact('labs','prices','items','slots','profile','visits','progress'));
        });
    }
}
