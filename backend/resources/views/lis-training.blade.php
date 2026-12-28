<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title data-ui39>سجل المرضى ودليل التحاليل | LI System</title>
<link rel="stylesheet" href="/identity/lis-demo.css">
<script src="/identity/lis-demo.js" defer></script>
<link rel="stylesheet" href="/identity/intake.css">
<link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head>
<body class="shell38">
@include('shell38',['dashboard38'=>false])
<header><div class="wrap bar"><b dir="ltr">LI <span>+</span> SYSTEM</b>
<a href="{{ route('laboratory.workspace',['organization'=>$organization]) }}">العودة إلى المختبر ←</a></div></header>
<main class="wrap">
<section class="hero"><small data-ui39>بيانات وهمية فقط</small><h1>مساحة التدريب · {{ $name }}</h1>
<p data-ui39>السجلات والطلبات هنا منفصلة عن الاستقبال. تُقرأ الأسعار من دليل المختبر.</p></section>
<nav><a data-ui39 href="{{ $url }}">العودة للاستقبال</a>
@if($desk)<a data-ui39 href="#desk">التدريب</a><a data-ui39 href="#registry">السجل</a><a data-ui39 href="#queue">الطلبات</a>@endif
@if($labels)<a data-ui39 href="#samples">العينات</a>@endif
@if($manager)<a data-ui39 href="{{ $url }}#catalog">دليل المختبر</a>@endif</nav>
@foreach (['lis_success','lis_warning'] as $flash)
@if(session($flash))
<div class="{{ $flash }}" data-event40 data-ui39 role="status">{{ session($flash) }}</div>
@endif
@endforeach
@php
    $alias = static function ($id) {
        if ($id>60) return "ملف تجريبي $id";
        $given = ['نور','علي','سارة','عمر','مريم','سيف','هدى','زيد','رنا','حسن'];
        $family = ['الأول','الثاني','الثالث','الرابع','الخامس','السادس'];
        return $given[($id-1)%10].' · نموذج '.$family[intdiv($id-1,10)];
    };
    $visits = $orders->sortByDesc('created_at')->groupBy('scenario');
@endphp
@if($desk)
@include('lis-desk')
<section id="registry" class="panel">
<small data-ui39>01 / الاستقبال</small><h2 data-ui39>سجل المرضى التجريبي</h2>
<p data-ui39>اختر هوية جاهزة. إذا كانت مسجّلة، يرجع لك رقم ملفها بدون إنشاء ملف مكرر.</p>
<form action="{{ $url }}?training=1" method="post" class="row">
@csrf
<label data-ui39>الهوية التجريبية
<select name="scenario" required>
<option data-ui39 value="">اختر من ٦٠ هوية تجريبية</option>
@for($n=1;$n<=60;$n++)
<option value="{{ $n }}">{{ $alias($n) }} · {{ $n }} {{ $rows->contains('scenario',$n) ? '· مسجّل' : '' }}</option>
@endfor
</select></label>
<button data-ui39>تسجيل المراجع</button>
</form>
@if($rows->isNotEmpty())
<label data-ui39 class="search" hidden>بحث بالاسم أو رقم الملف<input type="search" autocomplete="off" placeholder="مثلاً DEMO-003" dir="auto"></label>
<div class="list">
@foreach($rows as $entry)
<details data-search="{{ $alias($entry->scenario) }} DEMO-{{ sprintf('%03d',$entry->scenario) }}">
<summary><strong>{{ $alias($entry->scenario) }}</strong><bdi class="code">DEMO-{{ sprintf('%03d',$entry->scenario) }}</bdi></summary>
<p>@if($entry->scenario<=60) العمر الافتراضي {{ 18+($entry->scenario*13)%58 }} سنة · {{ $entry->scenario%2?'أنثى':'ذكر' }} · @endif عدد الطلبات {{ $visits->get($entry->scenario,collect())->count() }}</p>
<button type="button" data-ui39 data-visit="{{ $entry->scenario }}">زيارة جديدة</button>
@foreach($visits->get($entry->scenario,collect()) as $previous)
<p><a href="#queue" data-open="{{ $previous->ticket }}">{{ $date($previous->created_at) }} · {{ $states[$previous->state] }} · {{ number_format($previous->total) }} د.ع</a></p>
@endforeach
<p data-ui39>تاريخ فتح الملف بتوقيت بغداد <bdi>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->tz('Asia/Baghdad')->format('Y/m/d H:i') }}</bdi></p>
</details>
@endforeach
</div>
@else
<p data-ui39 class="empty">ماكو ملفات بعد. اختر أول هوية بالأعلى حتى تظهر هنا.</p>
@endif
<p data-ui39 class="empty none" hidden>ماكو ملف مطابق لهذا البحث.</p>
</section>
@endif
@include('lis-labels')
</main></body></html>
