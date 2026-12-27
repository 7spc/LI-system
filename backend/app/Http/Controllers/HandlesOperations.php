<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class HandlesOperations
{
    public function operations($db,$org,$actor,$request,$url)
    {
        $name=$db->table('organizations')->where('id',$org)->where('type','laboratory')->value('display_name');
        abort_unless($name!==null,403);
        $now=now('Asia/Baghdad');
        $today=$now->toDateString();
        $soon=$now->copy()->addDays(30)->toDateString();
        $month=$request->query('stock');
        if ($month==='now') $month=$now->format('Y-m');
        abort_unless(is_string($month) && preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month),422);
        $start=$now->copy()->setDate((int)substr($month,0,4),(int)substr($month,5),1)->startOfDay();
        $end=$start->copy()->addMonth()->utc();
        $start->utc();
        $home=$url.'?stock=now';
        $table=fn($name)=>$db->table('laboratory_workspace.'.$name)->where('organization_id',$org);
        $stock=$table('operations');
        $linked=$usageByAssay=[];
        $suppliers=$items=$lots=$bills=$history=$costs=[];
        $categories=['rent'=>'إيجار','salary'=>'رواتب','utilities'=>'خدمات','maintenance'=>'صيانة','other'=>'أخرى'];
        $verbs=['item'=>'تعريف صنف','supplier'=>'إضافة مجهّز','buy'=>'شراء','issue'=>'صرف','loss'=>'تالف','pay'=>'تسديد','expense'=>'مصروف'];
        $purchases=$paid=$usage=$loss=$expenses=0;
        foreach ((clone $stock)->orderBy('created_at')->orderBy('token')->get() as $event) {
            $id=$event->token;
            $kind=$event->kind;
            $date=\Illuminate\Support\Carbon::parse($event->created_at)->tz('Asia/Baghdad');
            $inside=$date->format('Y-m')===$month;
            $data=json_decode(Crypt::decryptString($event->payload),true,12,JSON_THROW_ON_ERROR);
            $value=0;
            if ($kind==='supplier') {
                $suppliers[$id]=$data+['due'=>0];
                $detail=$data['name'];
            } elseif ($kind==='item') {
                $items[$id]=$data+['available'=>0,'total'=>0];
                $detail=$data['name'];
            } elseif ($kind==='buy') {
                foreach($data['lines'] as $i=>$line) {
                    $lots[$id.'-'.$i]=$line+['remaining'=>(int)$line['qty'],'bill'=>$id];
                    $value+=$line['qty']*$line['cost'];
                }
                $due=$value-$data['paid'];
                $bills[$id]=$data+['due'=>$due,'total'=>$value,'date'=>$date->toDateString()];
                $suppliers[$data['supplier']]['due']+=$due;
                $detail=$suppliers[$data['supplier']]['name'].' · '.$data['invoice'].' · دفع '.number_format($data['paid']);
                if ($inside) { $purchases+=$value; $paid+=$data['paid']; }
            } elseif ($kind==='pay') {
                $value=(int)$data['amount'];
                $bill=$data['bill'];
                $bills[$bill]['due']-=$value;
                $supplier=$bills[$bill]['supplier'];
                $suppliers[$supplier]['due']-=$value;
                $detail=$suppliers[$supplier]['name'].' · '.$bills[$bill]['invoice'];
                if ($inside) $paid+=$value;
            } elseif ($kind==='expense') {
                $value=(int)$data['amount'];
                $cat=$categories[$data['category']];
                $detail=$cat.' · '.$data['note'];
                if ($inside) { $expenses+=$value; $costs[$cat]=($costs[$cat]??0)+$value; }
            } else {
                $key=$data['lot'];
                $lots[$key]['remaining']-=$data['qty'];
                $value=$lots[$key]['cost']*$data['qty'];
                $detail=$items[$lots[$key]['item']]['name'].' × '.$data['qty'].' · '.$lots[$key]['batch'].' · '.$data['note'];
                if ($kind==='issue' && isset($data['intake'],$data['assay'])) {
                    $code=$data['assay'];
                    $linked[$data['intake']][$code]=true;
                    if ($inside) {
                        $usageByAssay[$code]['orders'][$data['intake']]=true;
                        $usageByAssay[$code]['cost']=($usageByAssay[$code]['cost']??0)+$value;
                    }
                }
                if ($inside) {
                    if ($kind==='loss') $loss+=$value;
                    else $usage+=$value;
                }
            }
            if ($inside) $history[]=[$date->format('d/m H:i'),$verbs[$kind],$detail,$value,$event->actor];
        }
        if ($request->isMethod('post')) {
            $fail=fn($message)=>redirect($home,303)->with('warning24',$message);
            if (!\App\Domain\Lis\WorkspaceAccess::fresh($request->session())) return $fail('انتهت مهلة التعديل. أعد تسجيل الدخول.');
            $f=$request->post();
            unset($f['_token']);
            $kind=$f['kind']??'';
            abort_unless(is_string($kind) && (isset($verbs[$kind]) || $kind==='consume'),422);
            $money='required|integer|min:1|max:10000000000000';
            $qty='required|integer|min:1|max:100000';
            $rules=['kind'=>'required|string','token'=>'required|ulid']+match($kind) {
                'consume'=>['target'=>'required|string|max:51','materials'=>'required|array|max:20',
                    'materials.*'=>'array:item,qty','materials.*.item'=>'required|ulid|distinct:strict','materials.*.qty'=>$qty],
                'supplier'=>['name'=>'required|string|max:80','phone'=>'nullable|string|max:24'],
                'item'=>['name'=>'required|string|max:80','unit'=>'required|string|max:25','threshold'=>'required|integer|min:0|max:1000000'],
                'buy'=>['supplier'=>'required|ulid','invoice'=>'required|string|max:60','paid'=>'required|integer|min:0|max:10000000000000',
                    'lines'=>'required|array|min:1|max:20','lines.*'=>'array:item,batch,qty,cost,expiry',
                    'lines.*.item'=>'required|ulid','lines.*.batch'=>'required|string|max:50',
                    'lines.*.qty'=>$qty,'lines.*.cost'=>'required|integer|min:1|max:100000000',
                    'lines.*.expiry'=>'nullable|date_format:Y-m-d|after_or_equal:'.$today],
                'pay'=>['bill'=>'required|ulid','amount'=>$money,'expected'=>'required|integer|min:1'],
                'expense'=>['amount'=>$money,'category'=>['required','string',Rule::in(array_keys($categories))],'note'=>'required|string|max:150'],
                default=>['lot'=>'required|string|max:32','qty'=>$qty,'note'=>'required|string|max:150','expected'=>'required|integer|min:1']
            };
            if (array_diff_key($f,$rules)||Validator::make($f,$rules)->fails()) return $fail('راجع البيانات والكميات والتواريخ. لم تُحفظ الحركة.');
            $token=$f['token'];
            unset($f['token'],$f['kind']);
            if ((clone $stock)->where('token',$token)->exists()) return $fail('هذه الحركة مسجلة سابقاً.');
            if ($kind==='consume') {
                [$visit,$code]=array_pad(explode(':',$f['target'],2),2,'');
                abort_unless(Str::isUlid($visit) && $code!=='',422);
                $order=$table('intakes')->where('id',$visit)->first();
                abort_unless($order && in_array($code,array_column(json_decode($order->lines,true,16,JSON_THROW_ON_ERROR),'code'),true),422);
                if (isset($linked[$visit][$code])) return $fail('سُجل استهلاك هذا التحليل للطلب سابقاً.');
                $required=[];
                foreach ($f['materials'] as $line) {
                    abort_unless(isset($items[$line['item']]),422);
                    $required[$line['item']]=(int)$line['qty'];
                }
                $plan=\App\Domain\Lis\StockAllocation::plan($lots,$required,$today);
                if (!$plan) return $fail('الرصيد الصالح غير كافٍ لجميع المواد. لم يُخصم أي صنف.');
                $total=0;
                foreach ($plan as $index=>$move) {
                    $movement=$index===0?$token:(string)Str::ulid();
                    $total+=$lots[$move['lot']]['cost']*$move['qty'];
                    $move+=['intake'=>$visit,'assay'=>$code,'group'=>$token,'note'=>$code.' · '.$visit];
                    $stock->insert(['organization_id'=>$org,'actor'=>$actor,'token'=>$movement,'kind'=>'issue',
                        'payload'=>Crypt::encryptString(json_encode($move,JSON_THROW_ON_ERROR))]);
                }
                Audit::record('laboratory.operations.issue',$actor,$org,$token);
                return redirect($home.'#consumption',303)->with('saved24','تم صرف مواد '.$code.' · '.number_format($total).' د.ع');
            }
            if ($kind==='supplier'||$kind==='item') {
                foreach(($kind==='supplier'?$suppliers:$items) as $existing)
                    if (mb_strtolower($existing['name'])===mb_strtolower($f['name'])) return $fail('الاسم موجود مسبقاً.');
            } elseif ($kind==='buy') {
                abort_unless(isset($suppliers[$f['supplier']]),422);
                foreach($bills as $bill)
                    if ($bill['supplier']===$f['supplier'] && mb_strtolower($bill['invoice'])===mb_strtolower($f['invoice']))
                        return $fail('رقم الفاتورة مستخدم لهذا المجهّز.');
                $total=0;
                $f['lines']=array_values($f['lines']);
                foreach($f['lines'] as $line) {
                    abort_unless(isset($items[$line['item']]),422);
                    $total+=$line['qty']*$line['cost'];
                }
                if ($f['paid']>$total) return $fail('المدفوع أعلى من قيمة الشراء.');
            } elseif ($kind==='pay') {
                $due=$bills[$f['bill']]['due']??0;
                if ($due!==(int)$f['expected']||$f['amount']>$due) return $fail('تغيّر الرصيد أو تجاوز التسديد الدين.');
            } elseif ($kind!=='expense') {
                $lot=$lots[$f['lot']]??null;
                if (!$lot || $lot['remaining']!==(int)$f['expected'] || $f['qty']>$lot['remaining']) return $fail('راجع الرصيد الحالي للدفعة.');
                if ($kind==='issue' && !empty($lot['expiry']) && $lot['expiry']<$today) return $fail('الدفعة منتهية. الصرف غير متاح.');
            }
            $stock->insert(['organization_id'=>$org,'actor'=>$actor,'token'=>$token,'kind'=>$kind,
                'payload'=>Crypt::encryptString(json_encode($f,JSON_THROW_ON_ERROR))]);
            Audit::record('laboratory.operations.'.$kind,$actor,$org,$token);
            return redirect($home,303)->with('saved24','تم تسجيل الحركة · '.$verbs[$kind]);
        }
        $warnings=[];
        $inventory=$expired=0;
        foreach ($lots as $lot) {
            if (!$lot['remaining']) continue;
            $iid=$lot['item'];
            $items[$iid]['total']+=$lot['remaining'];
            $price=$lot['remaining']*$lot['cost'];
            $date=$lot['expiry']??null;
            if ($date && $date<=$soon) $warnings[]=[$items[$iid]['name'].' · '.$lot['batch'],$date<$today?'منتهية':'تنتهي قريباً',$date];
            if ($date && $date<$today) { $expired+=$price; continue; }
            $items[$iid]['available']+=$lot['remaining'];
            $inventory+=$price;
        }
        foreach($items as $item) if ($item['available']<=$item['threshold'])
            $warnings[]=[$item['name'],'مخزون منخفض',$item['available'].' '.$item['unit']];
        $period=fn($query)=>$query->where('created_at','>=',$start)->where('created_at','<',$end);
        $targets=[];
        foreach ($period($table('intakes'))->orderByDesc('created_at')->get(['id','lines']) as $order) {
            foreach (json_decode($order->lines,true,16,JSON_THROW_ON_ERROR) as $line) {
                if (!isset($linked[$order->id][$line['code']]))
                    $targets[$order->id.':'.$line['code']]=$line['code'].' · '.$line['title'].' · '.$order->id;
            }
        }
        $sales=$period($table('intakes'))->sum($db->raw('gross - discount'));
        $receipts=$period($table('intake_events')->where('kind','payment'))->sum('amount');
        $debts=$table('intakes')->sum($db->raw('gross - discount'))-$table('intake_events')->where('kind','payment')->sum('amount');
        $profit=$sales-$usage-$loss-$expenses;
        $net=$receipts-$paid-$expenses;
        Audit::record('laboratory.operations.view',$actor,$org);
        return response()->view('operations',compact('targets','usageByAssay','name','url','home','today','month','categories','history','items','suppliers','bills','lots',
            'costs','purchases','paid','usage','loss','expenses','profit','net','sales','receipts','debts','inventory','expired','warnings'))->header('Cache-Control','private, no-store');
    }
}
