<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title data-ui39>رسائل الدعم | LI System</title><link rel="stylesheet" href="/identity/bootstrap.rtl.min.css"><link rel="stylesheet" href="/identity/plan-admin.css">@include('design39',['surface39'=>'entry'])
</head>
<body><main class="container py-4"><a href="/platform/dashboard" data-ui39>لوحة الإدارة</a><h1 data-ui39>رسائل الدعم</h1>
<p data-ui39>رسائل التجربة المحلية فقط. البريد الخارجي غير مفعّل.</p>
@forelse ($items as $item)
<details><summary><strong>{{ ['registration'=>'التسجيل','plans'=>'الباقات','access'=>'الدخول','other'=>'أخرى'][$item['topic']] }}</strong>
<span dir="ltr">{{ $item['email'] }}</span>
<small>{{ \Carbon\Carbon::parse($item['received'])->timezone('Asia/Baghdad')->format('Y-m-d H:i') }} · {{ $item['id'] }}</small></summary>
<div class="p-4 text-break" dir="auto">{{ $item['message'] }}</div></details>
@empty
<p data-ui39>ماكو رسائل لحد الآن.</p>
@endforelse
@if ($next)
<a href="/platform/support?after={{ $next }}" data-ui39>رسائل أقدم</a>
@endif
</main></body></html>
