<?php
declare(strict_types=1);
namespace App\Domain\Lis;

use App\Services\Audit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class Registry
{
    public static function phone(string $input): string
    {
        $digits=array_merge(
            array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'),range(0,9)),
            array_combine(mb_str_split('۰۱۲۳۴۵۶۷۸۹'),range(0,9))
        );
        $local=preg_replace('/[ -]/','',strtr(trim($input),$digits));
        return preg_replace('/^(?:[+]964|00964)7/','07',$local);
    }

    public static function nameRules(int $limit): array
    {
        return ['required','string','min:3','max:'.$limit,"regex:/^[\p{L}\p{M} .’'-]+$/u",'regex:/\p{L}/u'];
    }

    // Keep V20/V25 lookup bytes stable. The controller holds the organisation write lock.
    private static function lookup(string $org, array $p): string
    {
        $name=mb_strtolower(preg_replace('/\s+/u',' ',trim($p['full_name'])));
        return hash_hmac('sha256',implode('|',['patient',$org,$p['mobile'],$p['birth'],$name]),app('encrypter')->getKey());
    }

    public static function find(Builder $registry,string $org,array $p): ?string
    {
        return (clone $registry)->where('organization_id',$org)->where('lookup',self::lookup($org,$p))->value('id');
    }

    public static function create(Builder $registry,string $org,array $p,string $actor,string $by,string $notice): string
    {
        $id=(string)Str::ulid();
        $data=['org'=>$org,'id'=>$id,'full_name'=>trim($p['full_name']),'birth'=>$p['birth'],'mobile'=>$p['mobile']];
        $registry->insert(['organization_id'=>$org,'id'=>$id,'lookup'=>self::lookup($org,$p),
            'payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),
            'recorded_by'=>$actor,'consent_by'=>$by,'notice_version'=>$notice]);
        Audit::record('laboratory.patient.registered',$actor,$org,$id);
        return $id;
    }
}
