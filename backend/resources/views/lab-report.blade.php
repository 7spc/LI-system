<!doctype html>
<html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>LI · {{ $report['serial'] }}</title>
@if($pdf)
<style>{!! file_get_contents(public_path('identity/report.css')) !!}</style>
@else
<link rel="stylesheet" href="/identity/report.css"><script src="/identity/report.js" defer></script>
@endif
</head>
@php
$b=$report['brand'];
$time=fn($date)=>Illuminate\Support\Carbon::parse($date)->tz('Asia/Baghdad')->format('Y/m/d H:i');
@endphp
<body class="{{ $b['theme'] }}">
@if(!$pdf)
<nav><a href="{{ $home }}{{ !empty($patientView)?'#visits':'#reports' }}">عودة ←</a>
<button type="button" id="print">طباعة A4</button>
@if(empty($patientView))
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="intake" value="{{ $report['intake'] }}"><button name="op" value="pdf">تنزيل PDF ↓</button></form>
@endif
@if(!empty($fallback))<p>تعذّر إنشاء الملف مباشرة. اختر طباعة ثم الحفظ بصيغة PDF.</p>@endif
</nav>
@endif
<main>
<header>
@if($b['logo'])<img src="data:image/jpeg;base64,{{ $b['logo'] }}" alt="">@else<strong class="mark">LI+</strong>@endif
<div><h1>{{ $b['headline'] }}</h1><p>{{ $b['sub'] }}</p><p>{{ $b['contact'] }}</p></div>
</header>
<div class="stripe">نسخة تطوير تجريبية · غير صالحة للاستخدام الطبي</div>
<h2>تقرير نتائج التحاليل <span dir="ltr">LABORATORY REPORT</span></h2>
<section class="info">
<div><small>اسم المراجع</small><b>{{ $report['patient'] }}</b></div>
<div><small>تاريخ الميلاد</small><bdi>{{ $report['birth'] }}</bdi></div>
<div><small>رقم الملف</small><bdi>{{ substr($report['file'],-10) }}</bdi></div>
</section>
<section class="info">
<div><small>رقم الطلب</small><bdi>{{ substr($report['intake'],-10) }}</bdi></div>
<div><small>تاريخ الطلب</small><bdi>{{ $time($report['ordered']) }}</bdi></div>
<div><small>الإصدار · بغداد</small><bdi>{{ $time($report['issued']) }}</bdi></div>
</section>
@foreach($report['tests'] as $test)
<table>
<thead><tr><th colspan="4">{{ $test['department'] }} / {{ $test['title'] }} · <bdi>{{ $test['code'] }}</bdi><span>عينة {{ $test['sample'] }}</span></th></tr>
<tr><th>المؤشر</th><th>النتيجة</th><th>الوحدة</th><th>المجال المرجعي</th></tr></thead>
<tbody>
@foreach($test['rows'] as $row)
<tr><td><bdi>{{ $row['label'] }}</bdi></td><td><bdi>{{ $row['value'] }}</bdi></td><td><bdi>{{ $row['unit']??'—' }}</bdi></td><td><bdi>{{ $row['range']??'—' }}</bdi></td></tr>
@endforeach
</tbody></table>
<aside>اعتماد داخلي · المدقّق <bdi>{{ substr($test['by'],-10) }}</bdi> · نسخة {{ $test['revision'] }} · <bdi>{{ $time($test['time']) }}</bdi></aside>
@endforeach
<footer><b>{{ $report['lab'] }}</b><p>{{ $b['footer'] }}</p>رقم التقرير <bdi>{{ $report['serial'] }}</bdi></footer>
</main></body></html>
