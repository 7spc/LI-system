<?php
declare(strict_types=1);

namespace App\Services;

final class MobileSignal
{
    public static function channel(string $account): string
    {
        return hash_hmac('sha256','mobile26:'.$account,app('encrypter')->getKey());
    }

    public static function changed($db,string $org,string $intake): void
    {
        $owner=$db->table('laboratory_workspace.bookings')->where('organization_id',$org)->where('intake',$intake)->value('account');
        if ($owner) request()->attributes->set('li.changed',self::channel($owner));
    }
}
