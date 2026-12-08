<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>تم تفعيل المختبر التجريبي</title><link rel="stylesheet" href="/identity/bootstrap.rtl.min.css"></head>
<body>
<main class="container py-4">
<h1>تم تفعيل المختبر التجريبي</h1>
<p>بدأ الاشتراك التجريبي بدون دفع. احفظ رموز الاسترجاع، تنعرض مرة وحدة.</p>
<ul dir="ltr">
@foreach ($codes as $code)
    <li><code>{{ $code }}</code></li>
@endforeach
</ul>
<a href="/identity">روح لتسجيل الدخول</a>
</main>
</body>
</html>
