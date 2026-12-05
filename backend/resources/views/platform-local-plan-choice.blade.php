<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>قرار الاشتراك التجريبي | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
</head>
<body><main class="content">
<a href="/platform/dashboard">رجوع إلى الداشبورد</a>
<section class="panel">
<h1>اختيار الباقة والمدة</h1>
<p>{{ $lab->lab_name }} · <bdi>{{ $lab->id }}</bdi></p>
<p>تجربة محلية فقط. ماكو دفع أو تفعيل حساب.</p>
@if ($choice)
<p role="status">مقبول بانتظار التفعيل</p>
<p>الباقة: {{ $choice->tier === 'gold' ? 'الذهبية' : 'الفضية' }} · {{ $choice->term === 'yearly' ? 'سنوي' : 'شهري' }}</p>
<p>بداية الاشتراك: ما بدأ.</p>
@else
<form method="post" action="/platform/dashboard/local-review/{{ $lab->id }}">
@csrf
<fieldset class="mb-3"><legend>مراجعة الأهلية التجريبية</legend>
<label class="d-block"><input type="checkbox" name="licence" value="yes" required> تم التحقق من الإجازة</label>
<label class="d-block"><input type="checkbox" name="authority" value="yes" required> تم التحقق من صفة مقدّم الطلب</label>
</fieldset>
<label for="tier" class="form-label">الباقة</label>
<select id="tier" name="tier" class="form-select mb-3" required>
<option value="">اختر الباقة</option><option value="silver">الفضية</option><option value="gold">الذهبية</option>
</select>
<label for="term" class="form-label">المدة</label>
<select id="term" name="term" class="form-select mb-3" required>
<option value="">اختر المدة</option><option value="monthly">شهري</option><option value="yearly">سنوي</option>
</select>
<button class="btn btn-primary" type="submit">حفظ الموافقة التجريبية</button>
</form>
@endif
</section>
</main></body>
</html>
