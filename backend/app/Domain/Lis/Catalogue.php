<?php
declare(strict_types=1);
namespace App\Domain\Lis;

final class Catalogue
{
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


    public static function definitions($prices): array
    {
        $definitions=[];
        foreach ((clone $prices)->orderByDesc('revision')->get()->unique('item') as $row)
            $definitions[$row->item]=json_decode($row->definition??'{}',true,16,JSON_THROW_ON_ERROR);
        return $definitions;
    }

    public static function items(array $definitions): array
    {
        $items=self::ITEMS;
        foreach ($definitions as $id=>$def)
            if (!isset($items[$id])) $items[$id]=[$def['code'],$def['title'],$def['department']];
        ksort($items);
        return $items;
    }
}
