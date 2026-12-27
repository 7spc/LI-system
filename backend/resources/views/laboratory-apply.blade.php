<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>طلب مختبر جديد | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/laboratory-apply.css">
<link rel="stylesheet" href="/identity/steps.css">
<link rel="stylesheet" href="/identity/entry.css">@include('design39',['surface39'=>'entry'])
</head>
<body>
<header><div class="wrap"><a class="brand" href="/" dir="ltr">LI<span>+</span> SYSTEM</a><a href="/identity?lab=1">دخول المختبر</a></div></header>
<main class="wrap card-form">
<div class="intro">
<p class="kicker">إدارة المختبرات &nbsp; / &nbsp; تجربة محلية</p>
<h1>{{ $submitted ? 'تأكيد بريد المدير' : 'تسجيل مختبر جديد' }}</h1>
<ol aria-label="مراحل التسجيل">
<li class="done">الطلب</li><li @if ($submitted) class="done" @endif>البريد</li><li>المراجعة</li><li>التفعيل</li>
</ol>
</div>
@if ($full ?? false)
<p role="alert">امتلأ صندوق التجربة بـ ٢٥ طلباً. توقّف استقبال طلبات جديدة في هذه التجربة. إيقاف Docker لا يمسح الطلبات.</p>
<a class="btn btn-primary" href="/">العودة للرئيسية</a>
@elseif ($submitted)
<div role="status">
<p class="lead fw-semibold">استلمنا طلبك.</p>
<p>ارجع إلى صندوق التجربة واضغط «تحديث الرسائل»، ثم افتح رسالة تأكيد الطلب. إذا قدّمت بنفس البريد سابقاً، تابع الطلب الأول.</p>
<p>بعد تأكيد البريد يراجع مسؤول المنصة إجازة المختبر وصلاحيتك كمدير. بعد الموافقة، افتح رسالة الإعداد حتى تختار كلمة المرور وتربط تطبيق المصادقة.</p>
</div>
<a class="btn btn-primary" href="/">العودة للرئيسية</a>
@else
<p>للتجربة المحلية فقط. استخدم بيانات وصوراً وهمية وبريداً ينتهي بـ <bdi dir="ltr">@example.test</bdi>.</p>
@if ($invalid)
<p class="alert alert-danger" role="alert">تعذّر قبول الطلب. راجع الحقول وأحجام الصور، واستخدم بريداً تجريبياً مختلفاً عن بريد مسؤول المنصة.</p>
@endif
<p id="send-status" role="alert" class="alert alert-warning" hidden></p>
<div hidden id="iraq-directory" data-tree="{{ json_encode(\App\Domain\Geography\RegistrationDirectory::tree(), JSON_UNESCAPED_UNICODE) }}"></div>
<form id="apply" method="post" action="/registration/laboratory" enctype="multipart/form-data" autocomplete="off">
@csrf
<progress id="progress" value="1" max="5" aria-label="تقدّم تعبئة الطلب"></progress>
@foreach (['مالك المختبر' => ['owner','capacity','phone','email'], 'تفاصيل المختبر' => ['laboratory_name','english_name','lab_phone','lab_email','licence','governorate','district','subdistrict','address','hours','location']] as $section => $keys)
<fieldset><legend>{{ $section }}</legend>
@foreach ($keys as $key)
@php
    $mail = in_array($key, ['email','lab_email']);
    $phone = in_array($key, ['phone','lab_phone']);
    $id = ['email'=>'manager-email','laboratory_name'=>'laboratory-name'][$key] ?? $key;
@endphp
<label for="{{ $id }}">{{ \App\Domain\Registration\LaboratoryProfile::FIELDS[$key] }}</label>
@if (in_array($key, ['governorate','district','subdistrict'], true))
<select class="form-control mb-3" name="{{ $key }}" id="{{ $key }}" required></select>
@if ($key === 'subdistrict')
<p>دليل إحصائي للتسجيل يستند إلى تعداد ٢٠٢٤ مع فصل حلبجة. اكتب أي اختلاف إداري في العنوان التفصيلي للتدقيق.</p>
@endif
@else
<input class="form-control mb-3" name="{{ $key }}" id="{{ $id }}" dir="auto"
    type="{{ $mail ? 'email' : ($phone ? 'tel' : 'text') }}"
    maxlength="{{ ['email'=>76,'laboratory_name'=>80,'lab_email'=>100,'licence'=>64][$key] ?? 160 }}"
    @if ($mail) pattern="[^@]+@example\.test" placeholder="manager@example.test"
    @elseif ($phone) pattern="\+?[0-9]{8,15}" placeholder="07700000000"
    @elseif ($key === 'licence') pattern="[A-Za-z0-9][A-Za-z0-9.\/\-]{0,63}" placeholder="DEMO-101"
    @elseif ($key === 'location') placeholder="اختياري · 33.42, 43.30" pattern="(?:[0-8]?\d(?:\.\d{1,8})?|90),\s*(?:1[0-7]\d|\d{1,2})(?:\.\d{1,8})?"
    @elseif ($key === 'laboratory_name') minlength="3" placeholder="مختبر النور"
    @else minlength="2" @endif
    @if ($key !== 'location') required @endif>
@if ($key === 'location')
<a hidden id="show-point" target="_blank" rel="noopener noreferrer">عرض النقطة على OpenStreetMap (يرسل الإحداثيات عند الضغط)</a>
@endif
@endif
@endforeach
</fieldset>
@endforeach
<fieldset><legend>المرفقات</legend>
<p>اختيارية للتجربة. صور JPG أو PNG فقط، بحد أقصى 512 كيلوبايت و3000 بكسل لكل بُعد.</p>
@foreach (\App\Domain\Registration\LaboratoryProfile::IMAGES as $key => $label)
<label for="{{ $key }}">{{ $label }}</label>
<input class="form-control mb-3" id="{{ $key }}" name="{{ $key }}" type="file" accept="image/png,image/jpeg">
@endforeach
</fieldset>
<fieldset><legend>الباقة والمدة</legend>
<p>اختر الباقة لعرض تفاصيلها. الأرقام تبيّن عدد حجوزات تطبيق المريض في الشهر.</p>
<div id="plan-options">
@include('plan-choices',['plans'=>\App\Domain\Registration\PlanCatalog::all()])
</div>
<input type="hidden" id="plan-revision" name="plan_revision">
<p role="status" id="plan-change" class="alert alert-warning" hidden></p>
<label for="term">مدة الاشتراك</label>
<select id="term" name="term" class="form-select" required><option value="">اختر المدة</option>
@foreach (\App\Domain\Registration\LaboratoryApproval::TERMS as $key => $label)
<option value="{{ $key }}" @selected(request()->query('term') === $key)>{{ $label }}</option>
@endforeach
</select>
<section class="plan-detail" aria-live="polite" aria-atomic="true">
<h2 id="plan-title">تفاصيل الباقة</h2>
<p id="plan-capacity">اختر إحدى الباقات أعلاه لمعاينة السعة.</p>
<p id="plan-daily" class="plan-note"></p>
<p id="plan-period"></p>
<input type="hidden" name="offer_version" id="offer-version">
<label for="coupon">رمز خصم اختياري</label>
<input name="coupon" id="coupon" dir="ltr" maxlength="24" pattern="[A-Za-z0-9\-]{3,24}" class="form-control">
<p>إذا كان الرمز صالحاً يظهر السعر النهائي أدناه بعد الخصمين.</p>
<div id="plan-price"></div>
<p id="plan-staff"></p>
<p id="plan-flags" class="plan-note"></p>
<ul>
<li>تُحسب الزيارة المحجوزة عبر التطبيق مرة واحدة مهما تعددت التحاليل.</li>
<li>المراجعون حضورياً من دون حجز عبر التطبيق لا يستهلكون الحصة.</li>
<li>تبدأ المدة بعد موافقة الإدارة وإكمال تفعيل الحساب.</li>
</ul>
<p class="plan-note">حجوزات التطبيق قيد التطوير. لا يوجد دفع في التجربة.</p>
</section>
</fieldset>
<fieldset><legend>مراجعة الطلب</legend>
<dl id="summary"></dl>
<p>بعد الإرسال أكّد بريدك من صندوق التجربة. عند الموافقة تصلك رسالة إعداد كلمة المرور وتفعيل الحساب.</p>
<label><input type="checkbox" name="consent" required value="yes"> أؤكد صحة الاختيارات وأوافق على إرسال البيانات إلى إدارة المنصة للمراجعة.</label>
<button class="btn btn-primary w-100 mt-3" type="submit">إرسال طلب التسجيل</button>
</fieldset>
<div class="steps"><button type="button" id="back" class="btn btn-outline-secondary">السابق</button>
<span id="counter" role="status"></span><button type="button" id="next" class="btn btn-primary">التالي</button></div>
</form>
<script src="/identity/apply.js"></script>
@endif
</main></body></html>
