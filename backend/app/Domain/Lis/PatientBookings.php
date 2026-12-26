<?php

declare(strict_types=1);

namespace App\Domain\Lis;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Crypt, Validator};

final class PatientBookings
{
    public static function reserve($db,$id,$form,$profile,$back)
    {
        $mine=$db->table('laboratory_workspace.bookings')->where('account',$id);
        $items=Catalogue::ITEMS;
        if (Validator::make($form,['org'=>'required|ulid','token'=>'required|ulid','time'=>'required|date_format:Y-m-d H:i',
            'tests'=>'required|array|min:1|max:12','tests.*'=>'required|integer|min:1','consent'=>'accepted'])->fails())
            return $back('اختر الموعد والتحاليل وأكّد الموافقة.');
        $org=$form['org'];
        $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['patient:'.$id],false);
        $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['demo:'.$org],false);
        $time=Carbon::createFromFormat('!Y-m-d H:i',$form['time'],'Asia/Baghdad');
        $lab=\App\Domain\Lis\BookingDirectory::forMonth($db,$time->format('Y-m'))->get($org);
        if (!BookingDirectory::available($lab,$time) ||
            !BookingDirectory::openings($db)->get($org,collect())->contains(fn($slot)=>Carbon::parse($slot->starts)->equalTo($time)))
            return $back('الموعد لم يعد متاحاً أو اكتمل رصيد الشهر.');
        if ((clone $mine)->where('id',$form['token'])->exists() ||
            (clone $mine)->where('starts',$time->copy()->utc())->whereNotIn('state',['cancelled','declined'])->exists())
            return $back('سبق تسجيل الطلب أو لديك حجز بنفس الموعد.');
        $prices=BookingDirectory::prices($db)->get($org,collect())->keyBy('item');
        $tests=[];
        foreach ($form['tests'] as $i=>$rev) {
            abort_unless(is_int($i) && isset($items[$i]),422);
            $p=$prices->get($i);
            if (!$p || (int)$rev!==(int)$p->revision) return $back('تغيّر دليل التحاليل. راجع الأسعار مجدداً.');
            $tests[$i]=['code'=>$items[$i][0],'title'=>$items[$i][1],'price'=>$p->price,'revision'=>$p->revision];
        }
        $data=['tests'=>$tests,'profile'=>$profile,'lab'=>$lab->title,'pin'=>(string)random_int(10000000,99999999)];
        $mine->insert(['organization_id'=>$org,'account'=>$id,'id'=>$form['token'],'starts'=>$time->utc(),
            'payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR))]);
        return redirect('/patient#visits',303)->with('message25','وصل الحجز إلى المختبر بانتظار التأكيد.');
    }

    public static function cancel($db,$id,$form,$back)
    {
        $mine=$db->table('laboratory_workspace.bookings')->where('account',$id);
        $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['patient:'.$id],false);
        abort_unless(!Validator::make($form,['booking'=>'required|ulid'])->fails(),422);
        $booking=(clone $mine)->where('id',$form['booking'])->first();
        abort_unless($booking,404);
        $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',['demo:'.$booking->organization_id],false);
        $ok=$mine->where('id',$booking->id)->whereIn('state',['pending','confirmed'])->where('starts','>',now()->utc())
            ->update(['state'=>'cancelled','updated_at'=>now()->utc()]);
        return $back($ok?'أُلغي الحجز وتحرر الموعد.':'لا يمكن إلغاء هذا الموعد.');
    }
}
