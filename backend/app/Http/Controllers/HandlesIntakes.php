<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class HandlesIntakes
{
    public function intakeWrite($db, $org, $actor, $desk, $labels, $form, $url, $prices, $registry, $slot)
    {
        $op=$form['intake_action'];
        if ($op==='reprint') unset($form['scan']);
        $create=$op==='create';
        abort_unless(in_array($op,['create','payment'],true) ? $desk : $labels,403);
        $rules=['intake_action'=>'required|in:create,payment,issue,reprint,receive,reject','token'=>'required|ulid'];
        if (!$create) $rules['intake']='required|ulid';
        if ($create) {
            $rules+=['consent'=>'required|in:23','patient'=>'required|ulid','tests'=>'required|array|min:1|max:12','tests.*'=>'required|integer|min:1',
                'doctor'=>'nullable|string|max:100','notes'=>'nullable|string|max:350','urgent'=>'required|in:0,1',
                'discount'=>'required|integer|min:0|max:1200000000','amount'=>'required|integer|min:0|max:1200000000'];
        } elseif ($op==='payment') {
            $rules+=['amount'=>'required|integer|min:1|max:1200000000','balance'=>'required|integer|min:1'];
        } elseif ($op==='issue') {
            $rules+=['specimen'=>['required','string',\Illuminate\Validation\Rule::in(\App\Domain\Lis\ReceivedSamples::TYPES)],
                'assays'=>'required|array|min:1|max:12','assays.*'=>'required|string|distinct:strict'];
        } else {
            $rules['code']='required|digits:14';
            if ($op!=='reprint') $rules['scan']='required|string|digits:14';
        }
        $warn=fn($msg)=>redirect($url.'#flow',303)->with('lis_warning',$msg);
        if (array_diff_key($form,$rules) || Validator::make($form,$rules)->fails())
            return $warn('راجع الحقول والمبالغ واختيار التحاليل أو رقم الملصق.');
        $id=$create?$form['token']:$form['intake'];
        $orders=$db->table('laboratory_workspace.intakes')->where('organization_id',$org);
        $events=$db->table('laboratory_workspace.intake_events')->where('organization_id',$org);
        $order=(clone $orders)->where('id',$id)->first();
        if (($create && $order) || (clone $events)->where('token',$form['token'])->exists())
            return $warn('تم حفظ هذه الحركة سابقاً.');
        $base=['organization_id'=>$org,'actor'=>$actor];
        $event=$base+['intake'=>$id,'token'=>$form['token']];
        $result=redirect($url.'#flow',303);
        if ($create) {
            abort_unless((clone $registry)->where('id',$form['patient'])->exists(),404);
            $retry=fn($msg)=>redirect($url.'#patients',303)->with($slot,$form['patient'])->with('lis_warning',$msg);
            $lines=[];
            $gross=0;
            $catalog=\App\Domain\Lis\Catalogue::items(\App\Domain\Lis\Catalogue::definitions($prices));
            foreach ($form['tests'] as $item=>$revision) {
                abort_unless(is_int($item) && isset($catalog[$item]),422);
                $price=(clone $prices)->where('item',$item)->orderByDesc('revision')->first();
                if (!$price || !$price->enabled || (int)$revision!==(int)$price->revision)
                    return $retry('تغيّر الدليل. راجع الأسعار واختر التحاليل مجدداً.');
                $lines[]=['code'=>$catalog[$item][0],'title'=>$catalog[$item][1],'price'=>$price->price,'revision'=>$revision];
                $gross+=$price->price;
            }
            if ($form['discount']+$form['amount']>$gross) return $retry('الخصم والمدفوع يتجاوزان الإجمالي.');
            $memo=Crypt::encryptString(json_encode([$form['doctor']??'', $form['notes']??''],JSON_THROW_ON_ERROR));
            $orders->insert($base+['id'=>$id,'patient'=>$form['patient'],'urgent'=>$form['urgent']==='1','memo'=>$memo,
                'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),'gross'=>$gross,'discount'=>$form['discount']]);
            if ($form['amount']>0) $events->insert($event+['kind'=>'payment','amount'=>$form['amount']]);
            $result->with($slot,$form['patient']);
        } else {
            abort_unless($order,404);
            $log=(clone $events)->where('intake',$id);
            if ($op==='payment') {
                $due=$order->gross-$order->discount-$log->sum('amount');
                if ($due!==(int)$form['balance'] || $form['amount']>$due) return $warn('راجع الرصيد الحالي قبل القبض.');
                $events->insert($event+['kind'=>$op,'amount'=>$form['amount']]);
            } else {
                if ($op==='issue') {
                    $codes=array_column(json_decode($order->lines,true,16,JSON_THROW_ON_ERROR),'code');
                    if (array_diff($form['assays'],$codes)) return $warn('اختر تحاليل من نفس الطلب.');
                    $latest=(clone $prices)->orderByDesc('revision')->get()->unique('item')->keyBy('item');
                    $rulesByCode=\App\Domain\Lis\PriceBook::specimens($latest);
                    $revisions=[];
                    foreach ($form['assays'] as $assay) {
                        $rule=$rulesByCode[$assay]??null;
                        if (!$rule || !in_array($form['specimen'],$rule['types'],true))
                            return $warn('نوع العينة غير مسموح لهذا التحليل أو لم يضبطه المدير. حدّث الصفحة وراجع الدليل.');
                        $revisions[$assay]=$rule['revision'];
                    }
                    $event['specimen']=json_encode(['revisions'=>$revisions,'type'=>$form['specimen'],'assays'=>array_values($form['assays'])],JSON_THROW_ON_ERROR);
                    do { $code=(string)random_int(10000000000000,99999999999999); }
                    while ((clone $events)->where('code',$code)->exists());
                } else {
                    $code=$form['code'];
                    $actions=$log->where('code',$code)->pluck('kind');
                    if (!$actions->contains('issue') || $actions->contains('reject') ||
                        ($op!=='reprint' && ($actions->contains('receive') || $form['scan']!==$code)))
                        return $warn('الرمز غير مطابق أو حالة العينة لا تسمح بهذه الحركة.');
                }
                $events->insert($event+['kind'=>$op,'code'=>$code]);
                if (in_array($op,['issue','reprint'],true)) $result->with('print21',$code);
            }
        }
        if ($op==='receive') \App\Services\MobileSignal::changed($db,$org,$id);
        Audit::record('laboratory.intake.'.$op,$actor,$org,$id);
        return $result->with('lis_success','حُفظت الحركة للطلب '.substr($id,-10))->with('focus21',$id);
    }
}
