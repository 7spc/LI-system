<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>مراجعة طلب المختبر | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
@include('design39',['surface39'=>'entry'])
</head>
<body class="review-page">
@include('platform-form-header')
<main class="container py-4">
<a href="/platform/laboratory-applications">رجوع لقائمة الطلبات</a>
<h1 class="my-3">مراجعة طلب المختبر</h1>
<p><bdi dir="ltr">{{ $case }}</bdi></p>
@if (isset($candidate->laboratory_name))
<h2 class="h4 text-break">{{ $candidate->laboratory_name }}</h2>
@endif
@if (isset($candidate->profile))
@php($profile = $candidate->profile)
<p class="alert alert-warning">{{ match ($candidate->location_basis) {
    'catalog' => 'العنوان يطابق أسماء السجل الإداري المحلي.',
    'centre' => 'القضاء موجود في السجل، والمركز خيار إحصائي.',
    'statistical' => 'العنوان من دليل التعداد ويحتاج تأكيداً إدارياً.',
    'parent_review' => 'تبعية هذه الناحية للقضاء تحتاج سنداً إدارياً.',
    default => 'هذا العنوان قديم أو تغيّرت تسميته. أعد الطلب للتصحيح عند الحاجة.'
} }} طابق المحافظة والقضاء والناحية مع وثائق المختبر قبل الموافقة.</p>
<section class="card p-3 my-3 text-break">
<h3 class="h5">اختيار مقدّم الطلب</h3>
<p class="alert alert-success">{{ $profile['plan']['ar'] ?? \App\Domain\Registration\LaboratoryApproval::TIERS[$profile['tier']] }} · {{ \App\Domain\Registration\LaboratoryApproval::TERMS[$profile['term']] }} · {{ number_format($profile['slots']) }} حجز شهرياً</p>
@isset($profile['plan'])
@isset($profile['offer'])
<p>كوبون {{ $profile['offer'][1] }} · خصم إضافي {{ $profile['offer'][2] }}٪</p>
@endisset
<p>السعر عند التقديم {{ $profile['price'] }} · إصدار {{ $profile['plan']['revision'] }}</p>
<p>الموظفون {{ $profile['plan']['staff'] }} · النواب {{ $profile['plan']['deputies'] }} · الفروع الإضافية {{ $profile['plan']['branches'] }} · أولوية البحث {{ $profile['plan']['priority'] }}</p>
<p>المزايا المخطط لها · {{ implode('، ',array_intersect_key(\App\Domain\Registration\PlanCatalog::FLAGS,array_flip($profile['plan']['features']))) ?: 'لا توجد' }}</p>
@if (!empty($profile['plan']['extra']))
<p>{{ $profile['plan']['extra'] }}</p>
@endif
@endisset
<dl class="row">
@foreach (\App\Domain\Registration\LaboratoryProfile::FIELDS as $key => $label)
<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8"><bdi>{{ $profile[$key] ?? '—' }}</bdi></dd>
@endforeach
</dl>
@foreach (\App\Domain\Registration\LaboratoryProfile::IMAGES as $key => $label)
@if (isset($profile[$key]))
<details><summary>{{ $label }}</summary><img class="img-fluid" src="{{ $profile[$key] }}" alt="{{ $label }}"></details>
@endif
@endforeach
</section>
@endif
@if ($candidate === null)
<p role="status">تسجّلت الموافقة. المختبر والاشتراك بانتظار التفعيل.</p>
@if (\App\Domain\Registration\LaboratoryIntake::enabled(request()))
<p>إذا تستخدم نفس المتصفح للتجربة، اطلع من حساب مسؤول المنصة أولاً. ارجع إلى صندوق التجربة وافتح رسالة إعداد المدير.</p>
<form method="post" action="/platform/sign-out">
@csrf
<button class="btn btn-outline-primary" type="submit">خروج مسؤول المنصة</button>
</form>
@endif
@elseif ($candidate->needs_invalidation)
<p role="status">تغيّرت إثباتات الطلب بعد الموافقة. لازم تنلغي الموافقة السابقة قبل اتخاذ قرار جديد.</p>
@elseif ($candidate->duplicate_held)
<p role="status">الطلب موقوف للمطابقة، ما تگدر توافق عليه هسه.</p>
@elseif (!$candidate->evidence_complete)
<p role="status">تأكيد الإيميل وحده ما يكفي. لازم يكتمل التحقق من الإجازة وصفة مقدّم الطلب والمطابقة.</p>
@if (\App\Domain\Registration\LaboratoryApproval::evidenceEnabled())
<form method="post" action="/platform/laboratory-applications/{{ $case }}/evidence" autocomplete="off">
@csrf
<input type="hidden" name="revision" value="{{ $candidate->review_revision }}">
<label class="form-label" for="issuer">معرّف الجهة المصدرة المعتمدة</label>
<input class="form-control mb-2" id="issuer" name="issuer" maxlength="26" required>
<label class="form-label" for="licence">رقم الإجازة كما هو، بما في ذلك الأصفار</label>
<input class="form-control mb-2" id="licence" @isset($profile) value="{{ $profile['licence'] }}" readonly @endisset name="licence" maxlength="64" required>
@isset($profile)
<p><label><input type="checkbox" name="address_checked" value="yes" required> طابقت العنوان والتبعية الإدارية مع وثائق المختبر</label></p>
@endisset
<p><label><input type="checkbox" name="licence_checked" value="yes" required> راجعت صحة الإجازة عند الجهة المصدرة</label></p>
<p><label><input type="checkbox" name="authority_checked" value="yes" required> تحققت بصورة منفصلة من صلاحية مقدّم الطلب</label></p>
<button class="btn btn-primary" type="submit">سجّل نتيجة التحقق</button>
</form>
@endif
@else
<p>إثباتات المراجعة مكتملة. الموافقة ما تبدأ الاشتراك.</p>
<form method="post" action="/platform/laboratory-applications/{{ $case }}/approval">
@csrf
<input type="hidden" name="revision" value="{{ $candidate->review_revision }}">
@isset($profile)
<input type="hidden" id="tier" name="tier" value="{{ $profile['tier'] }}">
<input type="hidden" id="term" name="term" value="{{ $profile['term'] }}">
@else
<label class="form-label" for="tier">الباقة</label>
<select class="form-select mb-2" name="tier" id="tier" required>
<option value="">اختار باقة</option>
@foreach (\App\Domain\Registration\LaboratoryApproval::TIERS as $key => $label)
<option value="{{ $key }}">{{ $label }}</option>
@endforeach
</select>
<label class="form-label" for="term">مدة الاشتراك</label>
<select class="form-select mb-2" name="term" id="term" required>
<option value="">اختار المدة</option>
@foreach (\App\Domain\Registration\LaboratoryApproval::TERMS as $key => $label)
<option value="{{ $key }}">{{ $label }}</option>
@endforeach
</select>
@endisset
<button class="btn btn-primary" type="submit">سجّل الموافقة</button>
</form>
@endif
@if (isset($candidate->laboratory_name) && ! $candidate->needs_invalidation)
<details class="my-4 border-top pt-3">
<summary class="text-danger">رفض الطلب</summary>
<form method="post" action="/platform/laboratory-applications/{{ $case }}/reject" autocomplete="off">
@csrf
<input type="hidden" name="revision" value="{{ $candidate->review_revision }}">
<label class="form-label mt-3" for="reason">سبب الرفض</label>
<select class="form-select mb-2" id="reason" name="reason" required>
<option value="">اختر السبب</option>
@foreach (\App\Domain\Registration\LaboratoryApproval::REASONS as $key => $label)
<option value="{{ $key }}">{{ $label }}</option>
@endforeach
</select>
<p>راح ينغلق هذا الطلب وما راح يتفعّل حساب المدير.</p>
<button type="submit" class="btn btn-outline-danger">تأكيد الرفض</button>
</form>
</details>
@endif
</main></body></html>
