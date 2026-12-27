<?php
declare(strict_types=1);
namespace App\Domain\Lis;

use App\Services\Audit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class AutoIssue
{
    // Called inside the existing laboratory transaction and advisory lock.
    public static function apply($table,$org,$actor,$visit,$code): bool
    {
        $lots=$required=[];
        foreach ($table('operations')->whereIn('kind',['recipe','buy','issue','loss'])->orderBy('created_at')->orderBy('token')->get() as $event) {
            $data=json_decode(Crypt::decryptString($event->payload),true,12,JSON_THROW_ON_ERROR);
            if ($event->kind==='recipe') {
                if ($data['assay']===$code) $required=$data['required'];
            } elseif ($event->kind==='buy') {
                foreach ($data['lines'] as $index=>$line)
                    $lots[$event->token.'-'.$index]=$line+['remaining'=>(int)$line['qty']];
            } else {
                if (($data['intake']??null)===$visit && ($data['assay']??null)===$code) return true;
                $lots[$data['lot']]['remaining']-=$data['qty'];
            }
        }
        if (!$required) return true;
        $plan=StockAllocation::plan($lots,$required,now('Asia/Baghdad')->toDateString());
        if (!$plan) return false;
        $group=(string)Str::ulid();
        foreach ($plan as $index=>$move) {
            $move+=['intake'=>$visit,'assay'=>$code,'group'=>$group,'note'=>'تلقائي · '.$code.' · '.$visit];
            $table('operations')->insert(['organization_id'=>$org,'actor'=>$actor,'kind'=>'issue',
                'token'=>$index?(string)Str::ulid():$group,'payload'=>Crypt::encryptString(json_encode($move,JSON_THROW_ON_ERROR))]);
        }
        Audit::record('laboratory.operations.issue',$actor,$org,$group);
        return true;
    }
}
