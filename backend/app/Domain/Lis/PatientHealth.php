<?php

declare(strict_types=1);

namespace App\Domain\Lis;

use Illuminate\Support\Facades\{Crypt, Validator};

final class PatientHealth
{
    public static function save($db,$id,$form,$back)
    {
        $op=$form['action'];
        $health=$db->table('laboratory_workspace.mobile_profile')->where('account',$id);
        $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['patient:'.$id],false);
        $version=(int)((clone $health)->value('revision')??0);
        if (Validator::make($form,['revision'=>'required|integer|min:0','allergies'=>'nullable|string|max:300',
            'medications'=>'nullable|string|max:300','conditions'=>'nullable|string|max:300','contact'=>'nullable|string|max:80'])->fails()
            || (int)$form['revision']!==$version) return $back('راجع الحقول وأحدث إصدار للملف.');
        $data=$op==='clearHealth'?(object)[]:array_intersect_key($form,array_flip(['allergies','medications','conditions','contact']));
        $values=['payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),'revision'=>$version+1];
        if ($version) $health->update($values);
        else $health->insert(['account'=>$id]+$values);
        return $back($op==='clearHealth'?'مُسحت الملاحظات الشخصية.':'حُفظ الملف الصحي.');
    }
}
