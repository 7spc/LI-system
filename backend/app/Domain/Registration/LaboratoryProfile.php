<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class LaboratoryProfile
{
    public const FIELDS = [
        'owner' => 'اسم صاحب المختبر الكامل', 'capacity' => 'صفة مقدّم الطلب',
        'phone' => 'هاتف صاحب المختبر', 'email' => 'بريد المدير',
        'laboratory_name' => 'اسم المختبر بالعربية', 'english_name' => 'اسم المختبر بالإنجليزية',
        'lab_phone' => 'هاتف المختبر', 'lab_email' => 'بريد المختبر',
        'licence' => 'رقم الإجازة', 'governorate' => 'المحافظة', 'district' => 'القضاء',
        'subdistrict' => 'الناحية', 'address' => 'العنوان التفصيلي',
        'hours' => 'أيام وساعات العمل', 'location' => 'إحداثيات الموقع',
    ];

    public const IMAGES = ['logo' => 'شعار المختبر', 'permit' => 'صورة الإجازة', 'authority' => 'الملكية أو التخويل'];

    public static function seal(Request $request, string $id, string $email, array $plan): ?string
    {
        $data = $request->all();
        $data['email'] = $email;
        $rules = array_fill_keys(array_keys(self::FIELDS), ['required', 'string', 'min:2', 'max:160', 'regex:/[\pL\pN]/u']);
        $rules['phone'] = $rules['lab_phone'] = ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/D'];
        $rules['lab_email'] = ['required', 'string', 'max:100', 'email:rfc', 'ends_with:@example.test'];
        $rules['licence'] = ['required', 'string', 'regex:~^[A-Za-z0-9][A-Za-z0-9./-]{0,63}$~D'];
        $rules['location'] = ['nullable', 'string', 'regex:/^(?:[0-8]?\d(?:\.\d{1,8})?|90),\s*(?:1[0-7]\d|\d{1,2})(?:\.\d{1,8})?$/D'];
        $rules['tier'] = ['required', 'string'];
        $rules['plan_revision'] = ['required','integer','min:1'];
        $rules['term'] = ['required', 'string', Rule::in(array_keys(LaboratoryApproval::TERMS))];
        $rules['correction'] = ['nullable','string','regex:/^[a-f0-9]{64}$/D'];
        $rules['offer_version'] = ['nullable','integer','min:1'];
        $rules['coupon'] = ['nullable','string','max:24'];
        $rules['consent'] = ['required', 'accepted'];
        foreach (self::IMAGES as $key => $label) {
            $rules[$key] = ['nullable', 'file', 'max:512', 'mimes:jpg,jpeg,png', 'dimensions:max_width=3000,max_height=3000'];
        }
        if (array_diff_key($data, $rules, ['_token' => true]) || Validator::make($data, $rules)->fails()
            || ! \App\Domain\Geography\RegistrationDirectory::contains($data)) {
            return null;
        }
        $profile = array_intersect_key($data, self::FIELDS);
        $profile['tier'] = $data['tier'];
        $profile['term'] = $data['term'];
        $profile['slots'] = $plan['slots'];
        $profile['plan'] = $plan;
        $quote = $plan;
        if (($data['coupon'] ?? '') !== '') {
            $offer = PortalPublication::current();
            abort_unless((string) $offer['revision'] === ($data['offer_version'] ?? null), 409);
            if (strtoupper($data['coupon']) !== ($offer['coupon'] ?? null)
                || ($offer['until'] ?? '') < now('Asia/Baghdad')->toDateString()) {
                abort(422);
            }
            $profile['offer'] = [$offer['revision'], $offer['coupon'], $offer['percent']];
            $quote = PortalPublication::quote($plan, $offer);
        }
        $profile['price'] = PlanCatalog::prices($quote, $data['term']);
        $profile['request'] = $id;
        foreach (self::IMAGES as $key => $label) {
            if ($file = $request->file($key)) {
                $media = $file->getMimeType();
                if (! in_array($media, ['image/jpeg', 'image/png'], true)) {
                    return null;
                }
                $profile[$key] = 'data:'.$media.';base64,'.base64_encode($file->get());
            }
        }

        return Crypt::encryptString(json_encode($profile, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public static function open(string $sealed, string $id): array
    {
        $profile = json_decode(Crypt::decryptString($sealed), true, 8, JSON_THROW_ON_ERROR);
        abort_unless(($profile['request'] ?? null) === $id, 409);

        return $profile;
    }
}
