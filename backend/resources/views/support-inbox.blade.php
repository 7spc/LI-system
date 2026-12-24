<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>رسائل الدعم | LI System</title><link rel="stylesheet" href="/identity/bootstrap.rtl.min.css"><link rel="stylesheet" href="/identity/plan-admin.css"></head>
<body><main class="container py-4"><a href="/platform/dashboard">لوحة الإدارة</a><h1>رسائل الدعم</h1>
<p>رسائل التجربة المحلية فقط. البريد الخارجي غير مفعّل.</p>
@forelse ($items as $item)
<details><summary><strong>{{ ['registration'=>'التسجيل','plans'=>'الباقات','access'=>'الدخول','other'=>'أخرى'][$item['topic']] }}</strong>
<span dir="ltr">{{ $item['email'] }}</span>
<small>{{ \Carbon\Carbon::parse($item['received'])->timezone('Asia/Baghdad')->format('Y-m-d H:i') }} · {{ $item['id'] }}</small></summary>
<p class="p-4 text-break" dir="auto">{{ $item['message'] }}</p></details>
@empty
<p>ماكو رسائل لحد الآن.</p>
@endforelse
@if ($next)
<a href="/platform/support?after={{ $next }}">رسائل أقدم</a>
@endif
</main></body></html>
