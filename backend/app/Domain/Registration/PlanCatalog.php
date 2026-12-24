<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PlanCatalog
{
    public const FLAGS = [
        'walkins'=>'تسجيل حضوري غير محدود','results'=>'إدارة التحاليل والنتائج','delivery'=>'إرسال النتائج للتطبيق',
        'statistics'=>'إحصائيات أساسية','templates'=>'تصميم النتائج','offers'=>'العروض والخصومات',
        'finance'=>'تقارير مالية متقدمة','stock'=>'إدارة المخزون','ai'=>'تحليلات ذكية','home'=>'السحب المنزلي',
        'ads'=>'حملات إعلانية','devices'=>'ربط الأجهزة','api'=>'واجهة التكامل API','support'=>'أولوية الدعم الفني',
    ];

    public const NUMBERS = ['slots'=>'حجوزات التطبيق شهرياً','staff'=>'حسابات الموظفين','deputies'=>'نواب المدير ضمن الموظفين',
        'branches'=>'الفروع الإضافية','priority'=>'ترتيب الظهور (1 الأعلى)','discount'=>'خصم الباقة %'];

    public const MONEY = ['monthly_iqd'=>'شهري بالدينار','yearly_iqd'=>'سنوي بالدينار',
        'monthly_usd'=>'شهري بالدولار','yearly_usd'=>'سنوي بالدولار'];

    public static function prices(array $plan, string $term): string
    {
        $out = [];
        foreach (['iqd'=>'د.ع','usd'=>'USD'] as $currency=>$unit) {
            $amount = $plan[$term.'_'.$currency];
            if ($amount === null) {
                continue;
            }
            $value = ((float) $amount) * (100-$plan['discount']) / 100;
            $out[] = number_format($value, $currency === 'iqd' ? 0 : 2).' '.$unit;
        }

        return $out ? implode(' أو ', $out).($plan['discount'] ? ' بعد خصم '.$plan['discount'].'%' : '') : 'السعر غير محدد';
    }

    public static function all(bool $archived = false): array
    {
        $plans = [];
        foreach (DB::selectFromWriteConnection('SELECT * FROM lab_registration.current_plans ORDER BY (details->>\'slots\')::int,code') as $row) {
            $data = json_decode($row->details,true,8,JSON_THROW_ON_ERROR);
            if ($archived || $data['active']) {
                $plans[$row->code] = ['revision'=>(int) $row->revision] + $data;
            }
        }

        return $plans;
    }

    public static function limits(\Illuminate\Database\Connection $db, string $actor): ?array
    {
        $row = $db->selectOne('SELECT laboratory_workspace.member_plan(?) AS details',[$actor],false);

        return $row->details === null ? null : json_decode($row->details,true,8,JSON_THROW_ON_ERROR);
    }

    public static function manage(Request $request)
    {
        abort_unless(PlatformDashboard::enabled($request),404);
        $session = $request->session();
        $user = $request->user();
        abort_unless($user && $session->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $session->get('mfa_verified') === true && is_string($session->get('web_login_epoch')),403);
        if ($request->isMethod('POST') && $request->has('publication')) {
            return PortalPublication::save($request);
        }
        $args = [$user->id, $user->security_version, $session->get('web_login_epoch')];
        if ($request->isMethod('POST') && $request->has('boost')) {
            $input = $request->validate([
                'boost'=>'required|string|size:26', 'expected'=>'required|integer|min:0|max:2147483646',
                'amount'=>'required|integer|min:0|max:1000000', 'cycle'=>'required|date_format:Y-m-d',
            ]);
            $saved = DB::selectFromWriteConnection('SELECT * FROM lab_registration.boosts(?,?,?,?,?,?,?)',
                [...$args,$input['boost'],$input['expected'],$input['amount'],$input['cycle']]);
            return $saved ? redirect('/platform/plans')->with('plan_saved','حُفظت الزيادة لهذا الشهر.')
                : redirect('/platform/plans')->with('plan_error','تغيّرت حالة المختبر أو الحصة. راجع التفاصيل.');
        }
        $plans = self::all(true);
        if ($request->isMethod('GET')) {
            $boosts = DB::selectFromWriteConnection('SELECT * FROM lab_registration.boosts(?,?,?,NULL,NULL,NULL,NULL)', $args);
            return response()->view('platform-plans',compact('plans','boosts'));
        }
        $rules = [
            'code'=>['required','string','regex:/^(?:new|[a-z][a-z0-9_]{1,39})$/D'],
            'revision'=>'required|integer|min:0|max:2147483646',
            'ar'=>'required|string|max:45','en'=>'required|string|max:45','active'=>'required|boolean',
            'slots'=>'required|integer|min:1|max:1000000','staff'=>'required|integer|min:0|max:100000',
            'deputies'=>'required|integer|min:0|lte:staff','branches'=>'required|integer|min:0|max:10000',
            'priority'=>'required|integer|min:1|max:10000','discount'=>'required|integer|min:0|max:100',
            'extra'=>'nullable|string|max:500','features'=>'sometimes|array','features.*'=>['string','distinct',Rule::in(array_keys(self::FLAGS))],
        ];
        foreach (self::MONEY as $field=>$label) {
            $rules[$field] = str_ends_with($field,'iqd') ? ['nullable','regex:/^[0-9]{1,12}$/D'] : ['nullable','regex:/^[0-9]{1,9}(?:[.][0-9]{1,2})?$/D'];
        }
        $validator = Validator::make($request->post(),$rules);
        if ($validator->fails()) {
            return redirect('/platform/plans')->withInput()->with('plan_error','راجع الأسماء والأسعار والأعداد. عدد النواب لا يتجاوز عدد الموظفين.');
        }
        $data = $validator->validated();
        $key = $data['code'];
        $revision = (int) $data['revision'];
        if ($key === 'new' && $revision === 0) {
            $key = 'p_'.bin2hex(random_bytes(8));
        } elseif (!isset($plans[$key]) || $plans[$key]['revision'] !== $revision) {
            return redirect('/platform/plans')->with('plan_error','تغيّرت الباقة. راجع النسخة الحالية قبل الحفظ.');
        }
        unset($data['code'],$data['revision']);
        foreach ($plans as $other=>$stored) {
            if ($other !== $key && (mb_strtolower($stored['en']) === mb_strtolower($data['en']) || $stored['ar'] === $data['ar'])) {
                return redirect('/platform/plans')->withInput()->with('plan_error','اسم الباقة مستخدم. اختر اسماً مختلفاً.');
            }
        }
        $data['active'] = (bool) $data['active'];
        $data['features'] = array_values($data['features'] ?? []);
        foreach (self::NUMBERS as $k=>$label) {
            $data[$k] = (int) $data[$k];
        }
        foreach (self::MONEY as $k=>$label) {
            $data[$k] = $data[$k] ?? null;
        }
        $result = DB::selectFromWriteConnection('SELECT lab_registration.publish_plan(?,?,?,?,?,?::jsonb) AS rev',
            [$user->id,$user->security_version,$session->get('web_login_epoch'),$key,$revision,json_encode($data,JSON_THROW_ON_ERROR)])[0];
        if ($result->rev < 1) {
            return redirect('/platform/plans')->with('plan_error','يجب أن تبقى باقة متاحة. تأكد أيضاً من أحدث إصدار.');
        }

        return redirect('/platform/plans#'.$key)->with('plan_saved','حُفظت الباقة '.$data['ar'].' بالإصدار '.$result->rev.' وتحدّث دليل التسجيل.');
    }
}
