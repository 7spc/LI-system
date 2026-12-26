<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamPolicy;
use App\Domain\Iam\OrganizationPermissionGate;
use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\TenantAccess;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class LisDemoController
{
    use HandlesIntakes, HandlesResults, HandlesOperations, HandlesBookings;

    public const ITEMS = [
        1=>['CBC','صورة الدم الكاملة','أمراض الدم'],
        2=>['HbA1c','السكر التراكمي','الكيمياء'],
        3=>['GLU','سكر الدم','الكيمياء'],
        4=>['TSH','الهرمون المنبه للغدة الدرقية','الهرمونات'],
        5=>['FT4','الثيروكسين الحر','الهرمونات'],
        6=>['CRP','البروتين المتفاعل C','المناعة'],
        7=>['ALT','إنزيم ناقلة أمين الألانين','الكيمياء'],
        8=>['AST','إنزيم ناقلة أمين الأسبارتات','الكيمياء'],
        9=>['CREA','الكرياتينين','الكيمياء'],
        10=>['Ferritin','الفيريتين','المناعة'],
        11=>['Vit D','فيتامين د','الكيمياء'],
        12=>['ESR','سرعة ترسيب الدم','أمراض الدم'],
    ];

    public function __invoke(Request $request, string $organization, TenantAccess $access): Response
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request)
            && config('database.connections.pgsql.database') === 'li_browser_pilot_test',404);
        $actor = $request->user();
        $session = $request->session();
        abort_unless($actor instanceof User && $session->get('mfa_verified') === true
            && $session->get('web_login_realm') === WebLoginRealm::ORGANIZATION,403);
        $write = $request->isMethod('post');
        abort_if(($request->query() && $request->query()!==['work'=>'1'] && array_keys($request->query())!==['stock']) || $request->allFiles() || $request->isJson(),422);
        $url = route('laboratory.lis-demo',['organization'=>$organization]);
        return $access->run($actor,$organization,'organization.read',
            function (Connection $db, $term) use ($actor,$request,$session,$organization,$write,$url): Response {
                abort_unless($term && $db->getDatabaseName()==='li_browser_pilot_test',403);
                LaboratoryTeamPolicy::checkSession($request,$db,$organization);
                abort_unless($session->get('web_login_epoch')===WebLoginRealm::currentEpoch()
                    && WebLoginRealm::allows($actor,WebLoginRealm::ORGANIZATION)
                    ,403);
                if ($write) $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', ['demo:'.$organization],false);
                $manager=LaboratoryTeamPolicy::manager($db,$actor,$organization,new OrganizationPermissionGate($db));
                if ($request->query('stock')!==null) {
                    abort_unless($manager,403);
                    return $this->operations($db,$organization,$actor->id,$request,$url);
                }
                $staff=app(\App\Domain\Iam\LaboratoryTeamReader::class)->eligible($db,$organization)->where('m.status','active');
                $roles=$db->table('laboratory_workspace.demo_roles')->where('organization_id',$organization)
                    ->orderByDesc('revision')->get()->unique('member')->keyBy('member');
                $member=(clone $staff)->where('m.user_id',$actor->id)->value('m.id');
                $duty=$roles->get($member ?? '')->duty ?? 'none';
                $desk=$manager || $duty==='desk';
                $labels=$manager || $duty==='labels';
                $technician=$duty==='reviewer' || str_starts_with($duty,'result:');
                abort_unless($desk || $labels || $technician,403);
                $people=$manager ? $staff->get(['m.id','u.email']) : collect();
                $labelTable=$db->table('laboratory_workspace.demo_labels')->where('organization_id',$organization);

                $name = $db->table('organizations')->where('id',$organization)->where('type','laboratory')->value('display_name');
                abort_unless($name !== null,403);
                $sections=($manager || $technician)?$this->sections($db,$organization):collect();
                if ((!$manager && $technician) || $request->query('work')==='1') {
                    abort_unless($manager || $technician,403);
                    return $this->workbench($db,$organization,$actor->id,$manager,$duty,$sections,$request,$name,$url);
                }
                $entries = $db->table('laboratory_workspace.demo_entries')->where('organization_id',$organization);
                $prices = $db->table('laboratory_workspace.demo_prices')->where('organization_id',$organization);
                $registry=$db->table('laboratory_workspace.patient_registry')->where('organization_id',$organization);
                $slot='patient_'.$organization.'_'.$actor->id;
                $intakes=$db->table('laboratory_workspace.intakes')->where('organization_id',$organization);
                $events=$db->table('laboratory_workspace.intake_events')->where('organization_id',$organization);
                $today=now('Asia/Baghdad')->startOfDay()->utc();
                $stamp=$intakes->count().'-'.($desk?$events->count():(clone $events)->where('kind','<>','payment')->count()).'-'.$today->timestamp;
                $appointments=$db->table('laboratory_workspace.bookings')->where('organization_id',$organization);
                if ($desk) $stamp.='-'.(clone $appointments)->count().'-'.(clone $appointments)->max('updated_at');
                if (!$write && $request->header('Accept')==='application/vnd.li.queue+json')
                    return response()->json(['stamp'=>$stamp])->header('Cache-Control','private, no-store');
                $patient=null;
                if (!$write && $desk && ($id=$session->pull($slot))) {
                    $record=(clone $registry)->where('id',$id)->first();
                    if ($record) {
                        $patient=\Illuminate\Support\Facades\Crypt::decryptString($record->payload);
                        $patient=json_decode($patient,true,8,JSON_THROW_ON_ERROR);
                        abort_unless($patient['org']===$organization && $patient['id']===$id,409);
                        Audit::record('laboratory.patient.viewed',$actor->id,$organization,$id);
                    }
                }
                if ($write) {
                    $age = time()-(int)$session->get('step_up_at',0);
                    if ($age<0 || $age>config('foundation.step_up_seconds')) {
                        return redirect($url,303)->with('lis_warning','انتهت مهلة التعديل. أعد تسجيل الدخول قبل الحفظ.');
                    }
                    $form = $request->post();
                    unset($form['_token']);
                    if (isset($form['booking_action'])) {
                        abort_unless($desk,403);
                        return $this->bookingDesk($db,$organization,$actor->id,$manager,$url,$form,$registry,$prices);
                    }
                    if (isset($form['open_visit'])) {
                        abort_unless($desk,403);
                        abort_unless(count($form)===1 && !Validator::make($form,['open_visit'=>'required|ulid'])->fails(),422);
                        $ref=(clone $intakes)->where('id',$form['open_visit'])->value('patient');
                        abort_unless($ref,404);
                        return redirect($url.'#patients',303)->with($slot,$ref);
                    }
                    if (isset($form['intake_action']))
                        return $this->intakeWrite($db,$organization,$actor->id,$desk,$labels,$form,$url,$prices,$registry,$slot);
                    if (isset($form['patient_action'])) {
                        abort_unless($desk,403);
                        $back=fn(string $message)=>redirect($url.'#patients',303)->with('lis_warning',$message);
                        $create=$form['patient_action']==='register';
                        $rules=['patient_action'=>'required|in:register,find',
                            'birth'=>'required|date_format:Y-m-d|after:1899-12-31|before_or_equal:'.now('Asia/Baghdad')->toDateString(),
                            'mobile'=>['required','string','regex:/^07[0-9]{9}$/D']];
                        $rules+=['full_name'=>['required','string','min:3','max:120',"regex:/^[\\p{L}\\p{M} .’'-]+$/u"]];
                        if ($create) {
                            $rules+=['consent_by'=>'required|in:self,guardian','notice'=>'required|in:2026-12-26.23','accepted'=>'required|accepted'];
                        }
                        if (is_string($form['mobile']??null)) {
                            $phone=strtr($form['mobile'],array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'),range(0,9)));
                            $form['mobile']=preg_replace('/^(?:[+]964|00964)7/','07',preg_replace('/[ -]/','',$phone));
                        }
                        if (array_diff_key($form,$rules) || Validator::make($form,$rules)->fails())
                            return $back('راجع الاسم وتاريخ الميلاد ورقم الهاتف والموافقة المطلوبة للتسجيل.');
                        $key=app('encrypter')->getKey();
                        $lookup=hash_hmac('sha256',implode('|',['patient',$organization,$form['mobile'],$form['birth'],mb_strtolower(preg_replace('/\s+/u',' ',trim($form['full_name'])))]),$key);
                        $id=(clone $registry)->where('lookup',$lookup)->value('id');
                        if ($id && $create) return $back('يوجد تطابق في الاسم والهاتف والميلاد. ابحث وتحقق من الهوية قبل المتابعة. لا تدمج ملفين مختلفين.');
                        if (!$create && !$id) {
                            Audit::record('laboratory.patient.miss',$actor->id,$organization);
                            return $back('لا يوجد ملف مطابق في هذا المختبر.');
                        }
                        if ($create) {
                            $id=(string) \Illuminate\Support\Str::ulid();
                            $data=['org'=>$organization,'id'=>$id,'full_name'=>trim($form['full_name']),
                                'birth'=>$form['birth'],'mobile'=>$form['mobile']];
                            $registry->insert(['organization_id'=>$organization,'id'=>$id,'lookup'=>$lookup,
                                'payload'=>\Illuminate\Support\Facades\Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),
                                'recorded_by'=>$actor->id,'consent_by'=>$form['consent_by'],'notice_version'=>$form['notice']]);
                            Audit::record('laboratory.patient.registered',$actor->id,$organization,$id);
                        }
                        return redirect($url.'#patients',303)->with($slot,$id);
                    }
                    if (isset($form['member'])) {
                        abort_unless($manager,403);
                        abort_if(array_diff_key($form,array_flip(['member','revision','duty'])) ||
                            Validator::make($form,['member'=>'required|ulid','revision'=>'required|integer|min:0','duty'=>['required',Rule::in(array_merge(['none','desk','labels','reviewer'],$sections->where('enabled',true)->keys()->map(fn($id)=>'result:'.$id)->all()))]])->fails(),422);
                        $target=$form['member'];
                        abort_unless($people->contains('id',$target),403);
                        $rev=(int)($roles->get($target)->revision ?? 0);
                        abort_unless($rev===(int)$form['revision'],409);
                        $db->table('laboratory_workspace.demo_roles')->insert(['organization_id'=>$organization,'member'=>$target,
                            'duty'=>$form['duty'],'revision'=>$rev+1,'granted_by'=>$actor->id]);
                        Audit::record('laboratory.demo.role.'.$form['duty'],$actor->id,$organization,$target);
                        return redirect($url.'#roles',303)->with('lis_success','تم تحديث صلاحية الموظف.');
                    }
                    if (isset($form['label'])) {
                        if (($form['operation'] ?? '')==='reprint') unset($form['scan']);
                        abort_unless($labels,403);
                        abort_if(array_diff_key($form,array_flip(['label','revision','operation','scan'])) ||
                            Validator::make($form,['label'=>'required|uuid','revision'=>'required|integer|min:0',
                            'operation'=>'required|in:issue,receive,reject,reprint','scan'=>'nullable|digits:14'])->fails(),422);
                        $key=['organization_id'=>$organization,'ticket'=>$form['label']];
                        abort_unless($db->table('laboratory_workspace.demo_orders')->where($key)->exists(),404);
                        $state=$db->table('laboratory_workspace.demo_steps')->where($key)->orderByDesc('stage')->value('action');
                        abort_if(in_array($state,['cancel','done'],true),409);
                        $log=(clone $labelTable)->where('ticket',$form['label'])->orderByDesc('revision')->get();
                        $rev=$log->count();
                        $op=$form['operation'];
                        $current=$log->first(fn($r)=>$r->action!=='reprint');
                        $permitted=match($current->action ?? null){
                            null=>['issue'],'issue'=>['receive','reject','reprint'],'receive'=>['reprint'],default=>[]
                        };
                        if ($rev!==(int)$form['revision'] || !in_array($op,$permitted,true))
                            return redirect($url.'#samples',303)->with('lis_warning','تغيرت حالة الملصق. راجع السجل.');
                        $barcode=$current->barcode ?? (string)random_int(10000000000000,99999999999999);
                        if (in_array($op,['receive','reject'],true) && ($form['scan'] ?? '')!==$barcode)
                            return redirect($url.'#samples',303)->with('lis_warning','الرمز غير مطابق. لم تتغير الحالة.');
                        $labelTable->insert($key+['barcode'=>$barcode,'revision'=>$rev+1,'action'=>$op,'actor'=>$actor->id]);
                        Audit::record('laboratory.demo.label.'.$op,$actor->id,$organization);
                        return redirect($url.'#samples',303)->with('lis_success','حُفظت حركة العينة.')->with('label_print',
                            in_array($op,['issue','reprint'],true)?$barcode:null);
                    }
                    abort_unless($desk,403);
                    if (isset($form['newfile'])) {
                        abort_unless(count($form)===1 && $form['newfile']==='yes',422);
                        $n=max(60,(int)(clone $entries)->max('scenario'))+1;
                        abort_if($n>32000,409);
                        $entries->insert(['organization_id'=>$organization,'scenario'=>$n]);
                        Audit::record('laboratory.demo.file_created',$actor->id,$organization);
                        return redirect($url.'#desk',303)->with('selected_demo',$n)->with('lis_success',"تم فتح الملف التجريبي DEMO-$n واختياره.");
                    }
                    if (!$manager) abort_if(isset($form['action']) || (!isset($form['ticket']) && !isset($form['scenario'])),403);

                    if (isset($form['ticket'])) {
                        $change = isset($form['action']);
                        $schema = ['ticket'=>'required|uuid'] + ($change ? [
                            'action'=>'required|in:start,done,cancel','stage'=>'required|integer|between:1,2',
                        ] : [
                            'scenario'=>'required|integer|between:1,32000','channel'=>'required|in:walk,referral',
                            'urgent'=>'required|in:0,1','tests'=>'required|array|min:1|max:12',
                            'tests.*'=>'required|integer|min:1',
                        ]);
                        abort_if(array_diff_key($form,$schema) || Validator::make($form,$schema)->fails(),422);
                        $key = ['organization_id'=>$organization,'ticket'=>$form['ticket']];
                        $orders = $db->table('laboratory_workspace.demo_orders');
                        $steps = $db->table('laboratory_workspace.demo_steps');
                        $warn = fn($message)=>redirect($url.'#desk',303)->with('lis_warning',$message);
                        if ($change) {
                            abort_unless($orders->where($key)->exists(),404);
                            $lastStep = (clone $steps)->where($key)->orderByDesc('stage')->first();
                            $next = ($lastStep->stage ?? 0)+1;
                            $allowed = !$lastStep ? ['start','cancel'] : ($lastStep->action==='start'?['done','cancel']:[]);
                            if ($next!=(int)$form['stage'] || !in_array($form['action'],$allowed,true)) {
                                return $warn('تغيّرت حالة الطلب. راجع القائمة.');
                            }
                            $steps->insert($key+['stage'=>$next,'action'=>$form['action']]);
                            $event = $form['action'];
                            $message = 'تم تحديث حالة الطلب.';
                        } else {
                            if ((clone $orders)->where($key)->exists()) return $warn('تم حفظ الطلب سابقاً.');
                            $n=(int)$form['scenario'];
                            abort_if($n>60 && !(clone $entries)->where('scenario',$n)->exists(),422);
                            $lines=[];
                            $total=0;
                            foreach ($form['tests'] as $id=>$version) {
                                abort_unless(is_int($id) && isset(self::ITEMS[$id]),422);
                                $price=(clone $prices)->where('item',$id)->orderByDesc('revision')->first();
                                if (!$price || !$price->enabled || $price->revision!=(int)$version) {
                                    return $warn('تغير سعر أو توفر أحد التحاليل. راجع الدليل وأعد الاختيار.');
                                }
                                $lines[]=['title'=>self::ITEMS[$id][1],'code'=>self::ITEMS[$id][0],
                                    'price'=>$price->price,'minutes'=>$price->minutes,'version'=>$price->revision];
                                $total+=$price->price;
                            }
                            $new=$entries->insertOrIgnore(['organization_id'=>$organization,'scenario'=>$n]);
                            $orders->insert($key+['scenario'=>$n,'channel'=>$form['channel'],'urgent'=>$form['urgent']==='1',
                                'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),'total'=>$total]);
                            $event='created';
                            $message=($new?'تم فتح ملف جديد':'تم استخدام الملف الموجود').' وحفظ الطلب '.strtoupper(substr($form['ticket'],0,8));
                        }
                        Audit::record('laboratory.demo.order.'.$event,$actor->id,$organization);
                        return redirect($url.'#queue',303)->with('lis_success',$message);
                    }
                    $register = array_key_exists('scenario',$form);
                    $rules = $register ? ['scenario'=>'required|integer|between:1,32000'] : [
                        'item'=>['required','integer',Rule::in(array_keys(self::ITEMS))],
                        'revision'=>'required|integer|between:0,2147483646',
                        'price'=>'required|integer|between:0,99999999',
                        'minutes'=>'required|integer|between:1,43200',
                        'enabled'=>'required|in:0,1',
                    ];
                    abort_if(array_diff_key($form,$rules) || Validator::make($form,$rules)->fails(),422);
                    if ($register) {
                        $n = (int)$form['scenario'];
                        abort_if($n>60,422);
                        $saved = $entries->insertOrIgnore(['organization_id'=>$organization,'scenario'=>$n]);
                        Audit::record($saved?'laboratory.demo.added':'laboratory.demo.duplicate',$actor->id,$organization);
                        $code = sprintf('DEMO-%03d',$n);
                        return redirect($url.'#registry',303)->with($saved?'lis_success':'lis_warning',
                            $saved ? "تم تسجيل $code." : "الملف $code مسجّل مسبقاً. لم ننشئ نسخة ثانية.");
                    }
                    $item = (int)$form['item'];
                    $rev = (int)$form['revision'];
                    if ((int)(clone $prices)->where('item',$item)->max('revision') !== $rev ||
                        !$prices->insertOrIgnore(['organization_id'=>$organization,'item'=>$item,
                            'revision'=>$rev+1,'price'=>(int)$form['price'],'minutes'=>(int)$form['minutes'],
                            'enabled'=>$form['enabled']==='1'])) {
                        return redirect($url.'#catalog',303)->with('lis_warning','تغير الإصدار. راجع آخر سعر قبل الحفظ.');
                    }
                    Audit::record('laboratory.demo.price_saved',$actor->id,$organization);
                    return redirect($url.'#catalog',303)->with('lis_success','تم حفظ إصدار جديد لتحليل '.self::ITEMS[$item][0]);
                }
                $pin=$manager?$db->table('laboratory_workspace.pins')->where('organization_id',$organization)->first():null;
                $calendar=$manager?$db->table('laboratory_workspace.openings')->where('organization_id',$organization)
                    ->where('starts','>',now()->utc())->whereNotIn('starts',(clone $appointments)->select('starts')->whereNotIn('state',['cancelled','declined']))
                    ->orderBy('starts')->get():collect();
                $capacity=$desk?PatientPortal::directory($db,now('Asia/Baghdad')->format('Y-m'))->get($organization):null;
                $appointments=$desk?$appointments->orderByDesc('starts')->get():collect();
                foreach($appointments as $appointment) {
                    $appointment->info=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($appointment->payload),true,12,JSON_THROW_ON_ERROR);
                    unset($appointment->info['pin']);
                }
                $cash=$desk?(clone $events)->where('kind','payment')->where('created_at','>=',$today)->orderByDesc('created_at')->get():collect();
                $daily=(clone $intakes)->where('created_at','>=',$today);
                $summary=['orders'=>$daily->count(),'gross'=>$desk?$daily->sum('gross'):0,'discount'=>$desk?$daily->sum('discount'):0];
                $flow=$intakes->orderByDesc('urgent')->orderByDesc('created_at')->get();
                if (!$desk) $events->where('kind','<>','payment');
                $ledger=$events->orderBy('created_at')->get()->groupBy('intake');
                foreach ($flow as $row) {
                    $log=$ledger->get($row->id,collect());
                    $row->paid=$log->sum('amount');
                    $row->due=$row->gross-$row->discount-$row->paid;
                    $row->samples=$log->whereNotNull('code')->groupBy('code');
                    $row->pending=!$log->contains('kind','receive') || $row->samples->contains(fn($set)=>!$set->contains('kind','receive') && !$set->contains('kind','reject'));
                    $row->items=json_decode($row->lines,true,16,JSON_THROW_ON_ERROR);
                }
                $flow=$flow->sortBy(fn($r)=>$r->pending?0:1);
                $past=$patient?$flow->where('patient',$patient['id'])->sortByDesc('created_at'):collect();
                $rows = $entries->orderByDesc('created_at')->get();
                $history = $db->query()->fromSub($prices->selectRaw('*, row_number() over (partition by item order by revision desc) as pos'),'versions')
                    ->where('pos','<=',5)->orderBy('item')->orderByDesc('revision')->get()->groupBy('item');
                $items = self::ITEMS;
                $open = $history->map(fn($versions)=>$versions->first())->filter(fn($p)=>$p->enabled);
                $orders = $db->table('laboratory_workspace.demo_orders as o')
                    ->leftJoin('laboratory_workspace.demo_steps as a',fn($j)=>$j->on('a.organization_id','=','o.organization_id')->on('a.ticket','=','o.ticket')->where('a.stage',1))
                    ->leftJoin('laboratory_workspace.demo_steps as b',fn($j)=>$j->on('b.organization_id','=','o.organization_id')->on('b.ticket','=','o.ticket')->where('b.stage',2))
                    ->where('o.organization_id',$organization)
                    ->selectRaw("o.*,coalesce(b.action,a.action,'wait') as state,a.created_at as first_at,b.created_at as last_at")
                    ->orderByRaw("CASE WHEN coalesce(b.action,a.action,'wait') IN ('done','cancel') THEN 1 ELSE 0 END")
                    ->orderByRaw("CASE WHEN coalesce(b.action,a.action,'wait') IN ('wait','start') THEN o.urgent END DESC")
                    ->orderByRaw("CASE WHEN coalesce(b.action,a.action,'wait') IN ('wait','start') THEN o.created_at END ASC")
                    ->orderByDesc('o.created_at')->get();
                $logs=$labels?$labelTable->orderByDesc('revision')->get()->groupBy('ticket'):collect();
                $states=['wait'=>'بانتظار الاستلام','start'=>'قيد التنفيذ','done'=>'مكتمل','cancel'=>'ملغي'];
                $date=fn($value)=>\Illuminate\Support\Carbon::parse($value)->tz('Asia/Baghdad')->format('Y/m/d H:i');
                $active = $history->filter(fn ($group)=>$group->first()->enabled)->count();
                Audit::record('laboratory.demo.viewed',$actor->id,$organization);
                return response()->view('lis-demo',compact('organization','url','name','rows','history','items','active','manager','desk','labels','people','roles','logs','open','orders','states','date','patient','cash','flow','ledger','past','stamp','summary','sections','appointments','capacity','calendar','pin'))
                    ->header('Cache-Control','private, no-store');
            });
    }
}
