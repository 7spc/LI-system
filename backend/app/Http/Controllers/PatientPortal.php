<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lis\{PatientAccess, RuntimeBoundary, PatientBookings, PatientHealth, BookingDirectory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt,Validator};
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
        $binding=PatientAccess::binding($request);
        $post=$request->isMethod('post');
        $form=$request->post();
        $op=$form['action']??'';
        $back=fn($msg)=>redirect('/patient',303)->with('message25',$msg);
        if ($post) {
            $fields=match($op) {
                'login'=>['phone','password'],
                'signup'=>['phone','password','name','birth','agree'],
                'book'=>['org','token','time','tests','consent'],
                'cancel','report'=>['booking'],
                'saveHealth'=>['revision','allergies','medications','conditions','contact'],
                'clearHealth'=>['revision'],
                'logout'=>[],
                default=>abort(422),
            };
            abort_if(array_diff(array_keys($form),['_token','action',...$fields]),422);
        }
        if ($post && $op==='logout') {
            $session->forget(['app25','app26_device']);
            $session->regenerate(true);
            return $back('تم تسجيل الخروج.');
        }
        $db=DB::connection();
        $response=$db->transaction(function() use($db,$session,$id,$post,$form,$op,$back,$native,$binding){
            $now=now('Asia/Baghdad');
            $accounts=$db->table('laboratory_workspace.app_accounts');
            $bind=fn($who)=>$db->selectOne("SELECT set_config('li.patient',?,true)",[$who],false);
            if (!$id) {
                if (!$post && $native) return response()->json(['csrf'=>csrf_token(),'message'=>$session->get('message25','')]);
                if (!$post) return response()->view('patient-home',['profile'=>null]);
                return PatientAccess::authenticate($db,$session,$form,$binding,$now,$bind,$accounts,$back);
            }
            $bind($id);
            $account=$accounts->where('id',$id)->first();
            if (!$account) { $session->forget(['app25','app26_device']); $session->regenerate(true); return $back('سجّل الدخول من جديد.'); }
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
                abort_if(array_diff(array_keys($form),['_token','action','booking']),422);
                abort_unless($op==='report' && !Validator::make($form,['booking'=>'required|ulid'])->fails(),422);
                $visit=(clone $mine)->where('id',$form['booking'])->where('state','arrived')->first();
                $blob=$progress->get($form['booking'])?->report;
                abort_unless($visit && $blob,403);
                $report=$decode($blob);
                abort_unless($visit->intake && ($report['intake']??null)===$visit->intake
                    && is_string($report['serial']??null) && !empty($report['tests']),403);
                if ($native) {
                    $card=array_intersect_key($report,array_flip(['lab','patient','serial']));
                    $card['tests']=array_map(static fn($test)=>array_intersect_key($test,
                        array_flip(['department','title','code','rows'])),array_values($report['tests']));
                    return response()->json(['report'=>$card]);
                }
                return response()->view('lab-report',['report'=>$report,'pdf'=>false,'patientView'=>true,'home'=>'/patient']);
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
                        $menu[]=['item'=>$price->item,'title'=>($price->title??$items[$price->item][1]),'code'=>($price->code??$items[$price->item][0]),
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
                    'profile'=>$profile,'health'=>$row?(object)$decode($row->payload):(object)[],'revision'=>$row->revision??0,
                    'labs'=>$cards,'visits'=>$appointments]);
            }
            return response()->view('patient-home',compact('labs','prices','items','slots','profile','visits','progress'));
        });
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
