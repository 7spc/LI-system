@php
$english=$english??false;
@endphp
<!doctype html>
<html lang="{{ $english ? 'en' : 'ar' }}" dir="{{ $english ? 'ltr' : 'rtl' }}"><head>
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
<nav><button id="lang40" type="button" hidden>English</button><a href="{{ $home }}{{ !empty($patientView)?'#visits':'#reports' }}"><bdi data-ar="عودة ←" data-en="Back →">{{ $english ? 'Back →' : 'عودة ←' }}</bdi></a>
<button type="button" id="print"><bdi data-ar="طباعة A4" data-en="Print A4">{{ $english ? 'Print A4' : 'طباعة A4' }}</bdi></button>
@if(empty($patientView))
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" id="export40" name="language" value="{{ $english ? 'en' : 'ar' }}"><input type="hidden" name="intake" value="{{ $report['intake'] }}"><button name="op" value="pdf"><bdi data-ar="تنزيل PDF ↓" data-en="Download PDF ↓">{{ $english ? 'Download PDF ↓' : 'تنزيل PDF ↓' }}</bdi></button></form>
@endif
@if(!empty($fallback))<p><bdi data-ar="تعذّر إنشاء الملف مباشرة. اختر طباعة ثم الحفظ بصيغة PDF." data-en="Direct export unavailable. Choose Print and save as PDF.">{{ $english ? 'Direct export unavailable. Choose Print and save as PDF.' : 'تعذّر إنشاء الملف مباشرة. اختر طباعة ثم الحفظ بصيغة PDF.' }}</bdi></p>@endif
</nav>
@endif
<main>
<header>
@if($b['logo'])<img src="data:image/jpeg;base64,{{ $b['logo'] }}" alt="">@else<strong class="mark">LI+</strong>@endif
<div dir="auto"><h1>{{ $b['headline'] }}</h1><p>{{ $b['sub'] }}</p><p>{{ $b['contact'] }}</p></div>
</header>
<div class="stripe"><bdi data-ar="نسخة تطوير تجريبية · غير صالحة للاستخدام الطبي" data-en="Development preview · Not for clinical use">{{ $english ? 'Development preview · Not for clinical use' : 'نسخة تطوير تجريبية · غير صالحة للاستخدام الطبي' }}</bdi></div>
<h2><bdi data-ar="تقرير نتائج التحاليل" data-en="Laboratory report">{{ $english ? 'Laboratory report' : 'تقرير نتائج التحاليل' }}</bdi> <span dir="ltr">LI CARE &nbsp; / &nbsp; LAB</span></h2>
<section class="info">
<div><small><bdi data-ar="اسم المراجع" data-en="Patient">{{ $english ? 'Patient' : 'اسم المراجع' }}</bdi></small><b dir="auto">{{ $report['patient'] }}</b></div>
<div><small><bdi data-ar="تاريخ الميلاد" data-en="Date of birth">{{ $english ? 'Date of birth' : 'تاريخ الميلاد' }}</bdi></small><bdi>{{ $report['birth'] }}</bdi></div>
<div><small><bdi data-ar="رقم الملف" data-en="File reference">{{ $english ? 'File reference' : 'رقم الملف' }}</bdi></small><bdi>{{ substr($report['file'],-10) }}</bdi></div>
</section>
<section class="info">
<div><small><bdi data-ar="رقم الطلب" data-en="Order reference">{{ $english ? 'Order reference' : 'رقم الطلب' }}</bdi></small><bdi>{{ substr($report['intake'],-10) }}</bdi></div>
<div><small><bdi data-ar="تاريخ الطلب" data-en="Ordered">{{ $english ? 'Ordered' : 'تاريخ الطلب' }}</bdi></small><bdi>{{ $time($report['ordered']) }}</bdi></div>
<div><small><bdi data-ar="الإصدار · بغداد" data-en="Issued · Baghdad">{{ $english ? 'Issued · Baghdad' : 'الإصدار · بغداد' }}</bdi></small><bdi>{{ $time($report['issued']) }}</bdi></div>
</section>
@foreach($report['tests'] as $test)
<table>
<thead><tr><th colspan="4">{{ $test['department'] }} / {{ $test['title'] }} · <bdi>{{ $test['code'] }}</bdi><span><bdi data-ar="عينة" data-en="Sample">{{ $english ? 'Sample' : 'عينة' }}</bdi> {{ $test['sample'] }}</span></th></tr>
<tr><th><bdi data-ar="المؤشر" data-en="Analyte">{{ $english ? 'Analyte' : 'المؤشر' }}</bdi></th><th><bdi data-ar="النتيجة" data-en="Result">{{ $english ? 'Result' : 'النتيجة' }}</bdi></th><th><bdi data-ar="الوحدة" data-en="Unit">{{ $english ? 'Unit' : 'الوحدة' }}</bdi></th><th><bdi data-ar="المجال المرجعي" data-en="Reference interval">{{ $english ? 'Reference interval' : 'المجال المرجعي' }}</bdi></th></tr></thead>
<tbody>
@foreach($test['rows'] as $row)
<tr><td><bdi>{{ $row['label'] }}</bdi></td><td><bdi>{{ $row['value'] }}</bdi></td><td><bdi>{{ $row['unit']??'—' }}</bdi></td><td><bdi>{{ $row['range']??'—' }}</bdi></td></tr>
@endforeach
</tbody></table>
<aside><bdi data-ar="اعتماد داخلي · المدقّق" data-en="Internal approval · Reviewer">{{ $english ? 'Internal approval · Reviewer' : 'اعتماد داخلي · المدقّق' }}</bdi> <bdi>{{ substr($test['by'],-10) }}</bdi> · <bdi data-ar="نسخة" data-en="Revision">{{ $english ? 'Revision' : 'نسخة' }}</bdi> {{ $test['revision'] }} · <bdi>{{ $time($test['time']) }}</bdi></aside>
@endforeach
<footer><b>{{ $report['lab'] }}</b><p>{{ $b['footer'] }}</p><bdi data-ar="رقم التقرير" data-en="Report ID">{{ $english ? 'Report ID' : 'رقم التقرير' }}</bdi> <bdi>{{ $report['serial'] }}</bdi></footer>
</main></body></html>
