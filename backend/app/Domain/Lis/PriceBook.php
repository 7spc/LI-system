<?php

declare(strict_types=1);

namespace App\Domain\Lis;

use App\Services\Audit;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PriceBook
{
    public static function save($prices,$organization,$actor,$manager,$url,$form,$sections)
    {
        abort_unless($manager,403);
        $defs=Catalogue::definitions($prices);
        $items=Catalogue::items($defs);
        $new=($form['item']??null)==='0';
        $rules = [
            'panel_editor'=>'required|in:29',
            'panel'=>'sometimes|array|max:32',
            'panel.*'=>'required|array:label,unit,range',
            'panel.*.label'=>'required|string|max:70|distinct:ignore_case',
            'panel.*.unit'=>'nullable|string|max:40',
            'panel.*.range'=>'nullable|string|max:100',
            'unit'=>'nullable|string|max:40',
            'bands'=>'required|array|size:8',
            'bands.*'=>'array:sex,min,max,value',
            'bands.*.sex'=>'required|in:all,m,f',
            'bands.*.min'=>'nullable|integer|between:0,150',
            'bands.*.max'=>'nullable|integer|between:0,150',
            'bands.*.value'=>'nullable|string|max:100',
            'item'=>['required','integer',Rule::in(array_merge([0],array_keys($items)))],
            'revision'=>'required|integer|between:0,2147483646',
            'price'=>'required|integer|between:0,99999999',
            'minutes'=>'required|integer|between:1,43200',
            'types'=>'required|array|min:1|max:7',
            'types.*'=>['required','string','distinct:strict',Rule::in(ReceivedSamples::TYPES)],
            'enabled'=>'required|in:0,1',
        ];
        if ($new) $rules+=['code'=>['required','string','regex:/^[A-Za-z][A-Za-z0-9_-]{0,23}$/D'],
            'title'=>'required|string|max:100','section'=>'required|string|max:26'];
        if (empty($form['types'])) return redirect($url.'#catalog',303)->with('lis_warning','اختر نوع عينة واحداً على الأقل قبل الحفظ.');
        abort_if(array_diff_key($form,$rules),422);
        if (Validator::make($form,$rules)->fails())
            return redirect($url.'#catalog',303)->with('lis_warning','راجع بيانات التحليل وأسماء المؤشرات. لا تكرر الاسم أو تتركه فارغاً.');
        $item = (int)$form['item'];
        $warn=fn($msg)=>redirect($url.'#catalog',303)->with('lis_warning',$msg);
        if ($new) {
            $item=max(array_keys($items))+1;
            $section=$sections->get($form['section']);
            if ($item>32767 || !$section?->enabled || in_array(strtoupper($form['code']),array_map('strtoupper',array_column($items,0)),true))
                return $warn('راجع القسم وتأكد من عدم تكرار الرمز.');
            $def=['code'=>$form['code'],'title'=>$form['title'],'section'=>$form['section'],'department'=>$section->title];
        } else {
            abort_unless(isset($items[$item]),422);
            $def=$defs[$item]??[];
        }
        $def['panel']=array_values($form['panel']??[]);
        $def['unit']=$form['unit']??'';
        $def['bands']=[];
        foreach ($form['bands']??[] as $band) {
            if (!isset($band['value'],$band['min'],$band['max'])) {
                if (isset($band['value']) || isset($band['min']) || isset($band['max'])) return $warn('أكمل العمرين والمجال لكل فئة.');
                continue;
            }
            if ($band['min']>$band['max']) return $warn('راجع ترتيب الأعمار.');
            foreach ($def['bands'] as $prior)
                if (($prior['sex']===$band['sex'] || in_array('all',[$prior['sex'],$band['sex']],true))
                    && $prior['min']<=$band['max'] && $band['min']<=$prior['max']) return $warn('توجد فئات عمرية متداخلة.');
            $def['bands'][]=$band;
        }
        if ($def['panel'] && ($def['bands'] || $def['unit']!==''))
            return $warn('للتحليل المركب، اترك وحدة التحليل والفئات العامة فارغة واضبط كل مؤشر على حدة.');
        $rev = (int)$form['revision'];
        if ((int)(clone $prices)->where('item',$item)->max('revision') !== $rev ||
            !$prices->insertOrIgnore(['organization_id'=>$organization,'item'=>$item,
                'revision'=>$rev+1,'price'=>(int)$form['price'],'minutes'=>(int)$form['minutes'],
                'definition'=>json_encode($def,JSON_THROW_ON_ERROR),
                'specimen_types'=>json_encode(array_values($form['types']),JSON_THROW_ON_ERROR),
                'enabled'=>$form['enabled']==='1'])) {
            return redirect($url.'#catalog',303)->with('lis_warning','تغير الإصدار. راجع آخر سعر قبل الحفظ.');
        }
        Audit::record('laboratory.demo.price_saved',$actor->id,$organization);
        return redirect($url.'#catalog',303)->with('lis_success','تم حفظ إصدار جديد لتحليل '.($def['code']??$items[$item][0]));
    }

    public static function read($db,$prices): array
    {
        $history = $db->query()->fromSub($prices->selectRaw('*, row_number() over (partition by item order by revision desc) as pos'),'versions')
            ->where('pos','<=',5)->orderBy('item')->orderByDesc('revision')->get()->groupBy('item');
        $defs=$history->map(fn($rows)=>json_decode($rows->first()->definition??'{}',true,16,JSON_THROW_ON_ERROR))->all();
        $items=Catalogue::items($defs);
        $open = $history->map(fn($versions)=>$versions->first())->filter(fn($p)=>$p->enabled);
        $active = $history->filter(fn ($group)=>$group->first()->enabled)->count();
        $specimens=self::specimens($history->map(fn($rows)=>$rows->first()));
        return compact('defs','specimens','history','items','open','active');
    }

    public static function specimens($latest): array
    {
        $rules=[];
        $defs=$latest->map(fn($row)=>json_decode($row->definition??'{}',true,16,JSON_THROW_ON_ERROR))->all();
        foreach (Catalogue::items($defs) as $id=>$item) {
            $entry=$latest->get($id);
            $rules[$item[0]]=[
                'revision'=>$entry->revision??0,
                'types'=>json_decode($entry->specimen_types??'[]',true,8,JSON_THROW_ON_ERROR),
            ];
        }
        return $rules;
    }
}
