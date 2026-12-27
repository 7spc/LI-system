<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>تم تفعيل المختبر التجريبي</title><link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4">
<h1>تم تفعيل المختبر التجريبي</h1>
<p>بدأ الاشتراك التجريبي بدون دفع. احفظ رموز الاسترجاع، تنعرض مرة وحدة.</p>
<ul dir="ltr">
@foreach ($codes as $code)
    <li><code>{{ $code }}</code></li>
@endforeach
</ul>
@if (\App\Domain\Iam\LaboratoryWorkspaceDirectory::enabled())
<p>احفظ الرموز قبل المتابعة. سجّل الدخول ببريد المدير وكلمة المرور اللي اخترتها، واستخدم رمزاً جديداً من تطبيق المصادقة.</p>
<a class="btn btn-primary" href="/identity?lab=1">الدخول إلى مختبري</a>
@else
<a href="/identity">روح لتسجيل الدخول</a>
@endif
</main>
</body>
</html>
