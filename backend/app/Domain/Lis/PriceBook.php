<?php

declare(strict_types=1);

namespace App\Domain\Lis;

use App\Services\Audit;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PriceBook
{
    public static function save($prices,$organization,$actor,$manager,$url,$form)
    {
        abort_unless($manager,403);
        $rules = [
            'item'=>['required','integer',Rule::in(array_keys(Catalogue::ITEMS))],
            'revision'=>'required|integer|between:0,2147483646',
            'price'=>'required|integer|between:0,99999999',
            'minutes'=>'required|integer|between:1,43200',
            'types'=>'required|array|min:1|max:7',
            'types.*'=>['required','string','distinct:strict',Rule::in(ReceivedSamples::TYPES)],
            'enabled'=>'required|in:0,1',
        ];
        if (empty($form['types'])) return redirect($url.'#catalog',303)->with('lis_warning','اختر نوع عينة واحداً على الأقل قبل الحفظ.');
        abort_if(array_diff_key($form,$rules) || Validator::make($form,$rules)->fails(),422);
        $item = (int)$form['item'];
        $rev = (int)$form['revision'];
        if ((int)(clone $prices)->where('item',$item)->max('revision') !== $rev ||
            !$prices->insertOrIgnore(['organization_id'=>$organization,'item'=>$item,
                'revision'=>$rev+1,'price'=>(int)$form['price'],'minutes'=>(int)$form['minutes'],
                'specimen_types'=>json_encode(array_values($form['types']),JSON_THROW_ON_ERROR),
                'enabled'=>$form['enabled']==='1'])) {
            return redirect($url.'#catalog',303)->with('lis_warning','تغير الإصدار. راجع آخر سعر قبل الحفظ.');
        }
        Audit::record('laboratory.demo.price_saved',$actor->id,$organization);
        return redirect($url.'#catalog',303)->with('lis_success','تم حفظ إصدار جديد لتحليل '.Catalogue::ITEMS[$item][0]);
    }

    public static function read($db,$prices): array
    {
        $history = $db->query()->fromSub($prices->selectRaw('*, row_number() over (partition by item order by revision desc) as pos'),'versions')
            ->where('pos','<=',5)->orderBy('item')->orderByDesc('revision')->get()->groupBy('item');
        $items = Catalogue::ITEMS;
        $open = $history->map(fn($versions)=>$versions->first())->filter(fn($p)=>$p->enabled);
        $active = $history->filter(fn ($group)=>$group->first()->enabled)->count();
        $specimens=self::specimens($history->map(fn($rows)=>$rows->first()));
        return compact('specimens','history','items','open','active');
    }

    public static function specimens($latest): array
    {
        $rules=[];
        foreach (Catalogue::ITEMS as $id=>$item) {
            $entry=$latest->get($id);
            $rules[$item[0]]=[
                'revision'=>$entry->revision??0,
                'types'=>json_decode($entry->specimen_types??'[]',true,8,JSON_THROW_ON_ERROR),
            ];
        }
        return $rules;
    }
}
