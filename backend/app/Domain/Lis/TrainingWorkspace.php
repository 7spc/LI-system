<?php

declare(strict_types=1);

namespace App\Domain\Lis;

use App\Services\Audit;
use Illuminate\Support\Facades\Validator;

final class TrainingWorkspace
{
    public static function write($db,$organization,$actor,$manager,$desk,$labels,$form,$url,$prices)
    {
        abort_unless(app()->environment('testing') && $db->getDatabaseName()==='li_browser_pilot_test',404);
        $labelTable=$db->table('laboratory_workspace.demo_labels')->where('organization_id',$organization);
        $entries = $db->table('laboratory_workspace.demo_entries')->where('organization_id',$organization);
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
                    abort_unless(is_int($id) && isset(Catalogue::ITEMS[$id]),422);
                    $price=(clone $prices)->where('item',$id)->orderByDesc('revision')->first();
                    if (!$price || !$price->enabled || $price->revision!=(int)$version) {
                        return $warn('تغير سعر أو توفر أحد التحاليل. راجع الدليل وأعد الاختيار.');
                    }
                    $lines[]=['title'=>Catalogue::ITEMS[$id][1],'code'=>Catalogue::ITEMS[$id][0],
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
        abort_unless(array_keys($form)===['scenario'] && !Validator::make($form,['scenario'=>'required|integer|between:1,60'])->fails(),422);
        $n = (int)$form['scenario'];
        abort_if($n>60,422);
        $saved = $entries->insertOrIgnore(['organization_id'=>$organization,'scenario'=>$n]);
        Audit::record($saved?'laboratory.demo.added':'laboratory.demo.duplicate',$actor->id,$organization);
        $code = sprintf('DEMO-%03d',$n);
        return redirect($url.'#registry',303)->with($saved?'lis_success':'lis_warning',
            $saved ? "تم تسجيل $code." : "الملف $code مسجّل مسبقاً. لم ننشئ نسخة ثانية.");
    }

    public static function read($db,$organization,$labels): array
    {
        $labelTable=$db->table('laboratory_workspace.demo_labels')->where('organization_id',$organization);
        $entries = $db->table('laboratory_workspace.demo_entries')->where('organization_id',$organization);
        $rows = $entries->orderByDesc('created_at')->get();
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
        return compact('rows','orders','logs','states');
    }
}
