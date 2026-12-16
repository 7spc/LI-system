<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>طلب مختبر جديد | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/laboratory-apply.css">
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
<p role="alert">امتلأ صندوق التجربة بـ ٢٥ طلباً. أكمل الطلبات الحالية أولاً. يمكنك بعدها إيقاف النسخة وتشغيلها لبدء جلسة جديدة ببيانات فارغة.</p>
<a class="btn btn-primary" href="/">العودة للرئيسية</a>
@elseif ($submitted)
<div role="status">
<p class="lead fw-semibold">استلمنا طلبك.</p>
<p>ارجع إلى صندوق التجربة واضغط «تحديث الرسائل»، ثم افتح رسالة تأكيد الطلب. إذا قدّمت بنفس البريد سابقاً، تابع الطلب الأول.</p>
<p>بعد تأكيد البريد يراجع مسؤول المنصة إجازة المختبر وصلاحيتك كمدير. بعد الموافقة، افتح رسالة الإعداد حتى تختار كلمة المرور وتربط تطبيق المصادقة.</p>
</div>
<a class="btn btn-primary" href="/">العودة للرئيسية</a>
@else
<p>استخدم اسماً وهمياً وبريداً تجريبياً ينتهي بـ <bdi dir="ltr">@example.test</bdi>. كل الرسائل تبقى في صندوق التجربة على جهازك.</p>
@if ($invalid)
<p class="alert alert-danger" role="alert">استخدم بريداً للمدير يختلف عن بريد السوبر أدمن. تأكّد أن الاسم يبدأ بحرف وطوله بين ٣ و٨٠ حرفاً، وأن البريد بصيغة <bdi dir="ltr">manager@example.test</bdi>.</p>
@endif
<form method="post" action="/registration/laboratory" autocomplete="off">
@csrf
<label class="form-label" for="laboratory-name">اسم المختبر</label>
<input class="form-control mb-3" id="laboratory-name" name="laboratory_name" placeholder="مختبر النور" minlength="3" maxlength="80" required>
<label class="form-label" for="manager-email">بريد مدير المختبر</label>
<input class="form-control" id="manager-email" name="email" type="email" inputmode="email" dir="ltr"
       placeholder="manager@example.test" pattern="[^@]+@example\.test" maxlength="76" required>
<p class="form-text">راح تستخدم نفس هذا البريد من تدخل لمختبرك بعد التفعيل.</p>
<button class="btn btn-primary w-100 mt-3" type="submit">إرسال طلب التسجيل</button>
</form>
@endif
</main>
</body></html>
