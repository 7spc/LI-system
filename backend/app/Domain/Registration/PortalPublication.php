<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class PortalPublication
{
    public const LABELS = [
        'mark'=>'حروف الشعار', 'headline'=>'العنوان العربي', 'english'=>'العنوان الإنجليزي',
        'contact'=>'بيانات التواصل', 'android'=>'رابط Google Play', 'ios'=>'رابط App Store',
        'coupon'=>'رمز الخصم العام', 'percent'=>'نسبة الخصم من السعر بعد خصم الباقة', 'until'=>'آخر يوم للعرض بتوقيت بغداد',
    ];

    public static function current(): array
    {
        $row = DB::selectFromWriteConnection('SELECT revision,details FROM lab_registration.live_portal')[0];
        return ['revision'=>(int) $row->revision] + json_decode($row->details, true, 6, JSON_THROW_ON_ERROR);
    }

    public static function quote(array $plan, array $offer): array
    {
        $plan['discount'] = round(100 - (100 - $plan['discount']) * (100 - $offer['percent']) / 100, 2);
        return $plan;
    }

    public static function save(Request $request)
    {
        $v = Validator::make($request->all(), [
            'badge'=>['nullable','file','max:96','mimes:png','dimensions:max_width=512,max_height=512,ratio=1/1'],
            'clear_badge'=>'sometimes|accepted',
            'publication'=>'required|integer|min:1|max:2147483646',
            'mark'=>['nullable','string','regex:/^[\pL\pN]{1,4}$/uD'],
            'headline'=>'nullable|string|max:70','english'=>'nullable|string|max:70',
            'contact'=>'nullable|string|max:140',
            'android'=>['nullable','string','max:300','regex:~^https://play\.google\.com/store/apps/details\?id=[A-Za-z0-9_.]+$~D'],
            'ios'=>['nullable','string','max:300','regex:~^https://apps\.apple\.com/(?:[a-z]{2}/)?app/(?:[A-Za-z0-9._%-]+/)?id[0-9]+$~D'],
            'coupon'=>['nullable','required_with:percent,until','string','regex:/^[A-Z0-9-]{3,24}$/D'],
            'percent'=>'nullable|required_with:coupon|integer|min:1|max:100',
            'until'=>'nullable|required_with:coupon|date_format:Y-m-d',
        ]);
        if ($v->fails()) {
            return redirect('/platform/plans')->withInput()->with('plan_error','راجع حجم الشعار وروابط المتاجر وحقول الخصم. استخدم رمزاً من ٣ إلى ٢٤ حرفاً إنجليزياً كبيراً أو رقماً.');
        }
        $data = $v->validated();
        $revision = $data['publication'];
        $prior = self::current();
        $data['logo'] = isset($data['clear_badge']) ? null : ($prior['logo'] ?? null);
        if ($file = $request->file('badge')) {
            abort_unless($file->getMimeType() === 'image/png',422);
            $data['logo'] = 'data:image/png;base64,'.base64_encode($file->get());
        }
        unset($data['publication'],$data['badge'],$data['clear_badge']);
        $actor = $request->user();
        $row = DB::selectFromWriteConnection('SELECT lab_registration.publish_portal(?,?,?,?,?::jsonb) AS rev',
            [$actor->id,$actor->security_version,$request->session()->get('web_login_epoch'),$revision,json_encode($data,JSON_THROW_ON_ERROR)])[0];
        return $row->rev > 0 ? redirect('/platform/plans')->with('plan_saved','تم نشر التعديلات.')
            : redirect('/platform/plans')->with('plan_error','تم تعديل الصفحة في جلسة أخرى. راجع آخر إصدار.');
    }
}
