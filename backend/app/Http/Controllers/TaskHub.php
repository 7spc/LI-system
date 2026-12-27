<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamReader;
use App\Domain\Lis\{HubAlerts,WorkspaceAccess};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,Validator};

final class TaskHub
{
    public function handle($db,$org,$actor,$manager,Request $request,$url)
    {
        $home=$url.'?hub=1';
        $now=now('Asia/Baghdad');
        $today=$now->toDateString();
        $name=$db->table('organizations')->where('id',$org)->where('type','laboratory')->value('display_name');
        abort_unless($name!==null,403);
        $table=fn($rel)=>$db->table('laboratory_workspace.'.$rel)->where('organization_id',$org);
        $roster=app(LaboratoryTeamReader::class)->eligible($db,$org)->where('m.status','active');
        if (!$manager) $roster->where('m.user_id',$actor);
        $team=$roster->get(['m.id','m.user_id','u.email'])->keyBy('id');
        abort_unless($manager || $team->count()===1,403);
        $member=$team->firstWhere('user_id',$actor)?->id;
        $duty=$member?($table('demo_roles')->where('member',$member)->orderByDesc('revision')->value('duty')??'none'):'none';
        $events=$table('task_events');
        if (!$manager) $events->where('member',$member);
        $tasks=[];
        $verbs=['assign'=>'إسناد','begin'=>'بدء التنفيذ','submit'=>'تسليم للمراجعة','return'=>'إعادة للتعديل','close'=>'اعتماد الإنجاز','cancel'=>'إلغاء'];
        $states=['assign'=>'جديدة','begin'=>'قيد التنفيذ','submit'=>'بانتظار المدير','return'=>'معادة','close'=>'مكتملة','cancel'=>'ملغاة'];
        foreach ((clone $events)->orderBy('task')->orderBy('revision')->cursor() as $row) {
            $id=$row->task;
            $data=json_decode(Crypt::decryptString($row->payload),true,8,JSON_THROW_ON_ERROR);
            if ($row->kind==='assign') $tasks[$id]=$data+['log'=>[]];
            abort_unless(isset($tasks[$id]) && $tasks[$id]['member']===$row->member,409);
            $tasks[$id]['state']=$row->kind;
            $tasks[$id]['rev']=$row->revision;
            $tasks[$id]['log'][]=[\Illuminate\Support\Carbon::parse($row->created_at)->tz('Asia/Baghdad')->format('Y-m-d H:i'),
                $verbs[$row->kind],$data['note']??'',substr($row->actor,-10)];
        }
        $allowed=static function($task) use($manager,$member){
            $state=$task['state'];
            if (in_array($state,['close','cancel'],true)) return [];
            $ops=$manager?($state==='submit'?['close','return','cancel']:['cancel']):[];
            if ($member===$task['member'] && $state!=='submit') $ops[]=$state==='assign'?'begin':'submit';
            return $ops;
        };
        if ($request->isMethod('post')) {
            $fail=fn($msg)=>redirect($home,303)->with('hubError',$msg);
            if (!WorkspaceAccess::fresh($request->session())) return $fail('أعد تسجيل الدخول قبل الحفظ.');
            $f=$request->post();
            unset($f['_token']);
            $op=$f['op']??'';
            abort_unless(is_string($op) && isset($verbs[$op]),422);
            $new=$op==='assign';
            if ($new) abort_unless($manager,403);
            $rules=['op'=>'required|string','token'=>'required|ulid','note'=>($op==='begin'?'nullable':'required').'|string|max:400']+
                ($new?['member'=>'required|ulid','title'=>'required|string|max:100','due'=>'required|date_format:Y-m-d|after_or_equal:'.$today,
                    'priority'=>'required|string|in:normal,urgent']:['task'=>'required|ulid','rev'=>'required|integer|min:1']);
            if (array_diff_key($f,$rules)||Validator::make($f,$rules)->fails()) return $fail('راجع الموعد واسم المهمة ووصف الحركة.');
            $token=$f['token'];
            if ($table('task_events')->where('token',$token)->exists()) return $fail('سُجلت الحركة مسبقاً.');
            if ($new) {
                abort_unless($team->has($f['member']),403);
                $id=$token;
                $target=$f['member'];
                $rev=1;
            } else {
                $id=$f['task'];
                $task=$tasks[$id]??null;
                abort_unless($task,404);
                if ((int)$f['rev']!==(int)$task['rev']) return $fail('تغيّرت حالة المهمة. راجع آخر حركة.');
                abort_unless(in_array($op,$allowed($task),true),403);
                $target=$task['member'];
                $rev=$task['rev']+1;
            }
            $table('task_events')->insert(['organization_id'=>$org,'actor'=>$actor,'member'=>$target,'task'=>$id,'revision'=>$rev,
                'token'=>$token,'kind'=>$op,'payload'=>Crypt::encryptString(json_encode($f,JSON_THROW_ON_ERROR))]);
            Audit::record('laboratory.tasks.'.$op,$actor,$org,$token);
            return redirect($home.'#t'.$id,303)->with('hubSaved','تم الحفظ · '.$verbs[$op]);
        }
        $open=$late=$review=0;
        foreach ($tasks as $id=>$task) {
            $active=!in_array($task['state'],['close','cancel'],true);
            $tasks[$id]['active']=$active;
            $tasks[$id]['late']=$active && $task['due']<$today;
            $open+=(int)$active;
            $late+=(int)$tasks[$id]['late'];
            $review+=(int)($task['state']==='submit');
        }
        $alerts=HubAlerts::read($table,$manager,$member,$duty,$url,$now);
        $total=$open+array_sum(array_column($alerts,1));
        $stamp=hash('sha256',json_encode([$alerts,array_column($tasks,'rev')],JSON_THROW_ON_ERROR));
        $headers=['Cache-Control'=>'private, no-store','Vary'=>'Accept'];
        if ($request->header('Accept')==='application/vnd.li.hub+json') return response()->json(compact('total','stamp'),200,$headers);
        uasort($tasks,fn($a,$b)=>[!$a['active'],!$a['late'],$a['priority']!=='urgent',$a['due']]<=>[!$b['active'],!$b['late'],$b['priority']!=='urgent',$b['due']]);
        Audit::record('laboratory.hub.view',$actor,$org);
        return response()->view('hub',compact('stamp','home','name','org','manager','team','tasks','alerts','open','late','review','total','today','states','allowed','verbs'),200,$headers);
    }
}
