<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lis\{RuntimeBoundary, PatientBookings, PatientHealth, BookingDirectory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt,Hash,Validator};
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

final class PatientPortal
{
    public function handle(Request $request)
    {
        RuntimeBoundary::requireLocal($request);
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
            if ($native && $post && in_array($op,['saveHealth','clearHealth'],true))
                return PatientHealth::save($db,$id,$form,$back);
            if ($post && $op==='book') return PatientBookings::reserve($db,$id,$form,$profile,$back);
            if ($post && $op==='cancel') return PatientBookings::cancel($db,$id,$form,$back);

            $mine=$db->table('laboratory_workspace.bookings')->where('account',$id);
            $items=\App\Domain\Lis\Catalogue::ITEMS;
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
            $labs=\App\Domain\Lis\BookingDirectory::forMonth($db,$now->format('Y-m'));
            $prices=BookingDirectory::prices($db);
            $months=[$now->format('Y-m')=>$labs];
            $slots=[];
            foreach(BookingDirectory::openings($db) as $org=>$openings) {
                foreach($openings as $slot) {
                    $at=Carbon::parse($slot->starts)->tz('Asia/Baghdad');
                    $m=$at->format('Y-m');
                    $months[$m]??=\App\Domain\Lis\BookingDirectory::forMonth($db,$m);
                    $lab=$months[$m]->get($org);
                    if (BookingDirectory::available($lab,$at)) $slots[$org][]=$at->format('Y-m-d H:i');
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
