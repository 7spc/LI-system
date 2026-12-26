<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>سجل المرضى ودليل التحاليل | LI System</title>
<link rel="stylesheet" href="/identity/lis-demo.css">
<script src="/identity/lis-demo.js" defer></script>
<link rel="stylesheet" href="/identity/intake.css">
<script src="/identity/intake.js" defer></script>
<link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script></head>
<body>
<header><div class="wrap bar"><b dir="ltr">LI <span>+</span> SYSTEM</b>
<a href="{{ route('laboratory.workspace',['organization'=>$organization]) }}">العودة إلى المختبر ←</a></div></header>
<main class="wrap">
<section class="hero">
<svg viewBox="0 0 200 140" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="2">
<circle cx="95" cy="68" r="60" stroke-dasharray="3 6"/><circle cx="95" cy="68" r="48"/>
<path d="M22 70H72L84 46 98 94 111 62 118 70H173" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
<circle cx="155" cy="68" r="5" fill="currentColor"/></g></svg>
<small>مساحة المختبر · LIS</small><h1>{{ $name }}</h1>
<p>منصة الاستقبال · {{ now('Asia/Baghdad')->format('Y/m/d') }} · توقيت بغداد</p>
<div class="stats"><div><b>{{ $summary['orders'] }}</b> طلب اليوم</div><div><b>{{ $flow->where('pending',true)->count() }}</b> بانتظار الاستلام</div><div><b>{{ $active }}</b> تحليل متاح</div></div>
</section>
<nav><a href="#flow">طابور الزيارات</a>
@if($desk)<a href="#appointments">الحجوزات ({{ $appointments->where('state','pending')->count() }})</a><a href="#patients">ملف المريض</a><a href="#cash">الصندوق</a>@endif
<a href="#legacy">التدريب</a>
@if($manager)<a href="{{ $url }}?stock=now">المخزن والمالية ↗</a><a href="{{ $url }}?work=1">الأقسام والنتائج ↗</a><a href="#catalog">التحاليل</a><a href="#roles">الصلاحيات</a>@endif</nav>
<div class="dash26">@if($desk)<a href="#appointments">حجوزات جديدة · {{ $appointments->where('state','pending')->count() }}</a><a href="#patients">فتح ملف</a>@endif<a href="#flow">طلبات عاجلة · {{ $flow->where('urgent',true)->where('pending',true)->count() }}</a><button type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
@foreach (['lis_success','lis_warning'] as $flash)
@if(session($flash))
<div class="{{ $flash }}" role="status">{{ session($flash) }}</div>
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
@include('intake-flow')
@if($desk)
@include('appointments')
@include('patient-register')
@endif
<details id="legacy" class="panel"><summary>مساحة التدريب المستقلة · ملفات وهمية فقط</summary>
@if($desk)
@include('lis-desk')
<section id="registry" class="panel">
<small>01 / الاستقبال</small><h2>سجل المرضى التجريبي</h2>
<p>اختر هوية جاهزة. إذا كانت مسجّلة، يرجع لك رقم ملفها بدون إنشاء ملف مكرر.</p>
<form action="{{ $url }}" method="post" class="row">
@csrf
<label>الهوية التجريبية
<select name="scenario" required>
<option value="">اختر من ٦٠ هوية تجريبية</option>
@for($n=1;$n<=60;$n++)
<option value="{{ $n }}">{{ $alias($n) }} · {{ $n }} {{ $rows->contains('scenario',$n) ? '· مسجّل' : '' }}</option>
@endfor
</select></label>
<button>تسجيل المراجع</button>
</form>
@if($rows->isNotEmpty())
<label class="search" hidden>بحث بالاسم أو رقم الملف<input type="search" autocomplete="off" placeholder="مثلاً DEMO-003" dir="auto"></label>
<div class="list">
@foreach($rows as $entry)
<details data-search="{{ $alias($entry->scenario) }} DEMO-{{ sprintf('%03d',$entry->scenario) }}">
<summary><strong>{{ $alias($entry->scenario) }}</strong><bdi class="code">DEMO-{{ sprintf('%03d',$entry->scenario) }}</bdi></summary>
<p>@if($entry->scenario<=60) العمر الافتراضي {{ 18+($entry->scenario*13)%58 }} سنة · {{ $entry->scenario%2?'أنثى':'ذكر' }} · @endif عدد الطلبات {{ $visits->get($entry->scenario,collect())->count() }}</p>
<button type="button" data-visit="{{ $entry->scenario }}">زيارة جديدة</button>
@foreach($visits->get($entry->scenario,collect()) as $previous)
<p><a href="#queue" data-open="{{ $previous->ticket }}">{{ $date($previous->created_at) }} · {{ $states[$previous->state] }} · {{ number_format($previous->total) }} د.ع</a></p>
@endforeach
<p>تاريخ فتح الملف بتوقيت بغداد <bdi>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->tz('Asia/Baghdad')->format('Y/m/d H:i') }}</bdi></p>
</details>
@endforeach
</div>
@else
<p class="empty">ماكو ملفات بعد. اختر أول هوية بالأعلى حتى تظهر هنا.</p>
@endif
<p class="empty none" hidden>ماكو ملف مطابق لهذا البحث.</p>
</section>
@endif
@include('lis-labels')
</details>
@include('intake-roles')
@if($manager)
<section id="catalog"  class="panel">
<small>02 / إعداد الخدمات</small><h2>دليل التحاليل</h2>
<p>اختر تحليلاً وحدّد السعر ووقت الإنجاز التقديري للمختبر. تقدر توقفه وتعيد تفعيله مع حفظ تاريخ التعديلات.</p>
<div class="row filters" hidden>
<label class="search">بحث بالاسم أو الاختصار<input type="search" dir="auto" autocomplete="off" placeholder="مثلاً CBC"></label>
<label>الحالة<select id="state"><option value="">الكل</option><option value="active">متاح</option><option value="off">متوقف</option><option value="new">غير مضبوط</option></select></label>
</div>
<div class="list">
@foreach($items as $id=>$item)
@php($versions = $history->get($id,collect()))
@php($last = $versions->first())
<details data-search="{{ implode(' ',$item) }}" data-state="{{ !$last?'new':($last->enabled?'active':'off') }}">
<summary><bdi class="code">{{ $item[0] }}</bdi><div class="grow"><strong>{{ $item[1] }}</strong><small>{{ $item[2] }}</small></div>
@if($last)<div class="cost">{{ number_format($last->price) }} د.ع<small>{{ $last->minutes }} دقيقة</small></div>@endif
<span class="pill">{{ !$last?'غير مضبوط':($last->enabled?'متاح':'متوقف') }}</span></summary>
<form method="post" action="{{ $url }}" class="row edit">
@csrf
<input type="hidden" name="item" value="{{ $id }}"><input type="hidden" name="revision" value="{{ $last->revision ?? 0 }}">
<label>السعر بالدينار العراقي<input name="price" required type="number" min="0" max="99999999" value="{{ $last->price ?? '' }}"></label>
<label>مدة الإنجاز بالدقائق<input name="minutes" required type="number" min="1" max="43200" value="{{ $last->minutes ?? '' }}"></label>
<label>الحالة<select name="enabled"><option value="1">متاح</option><option value="0" @selected($last && !$last->enabled)>متوقف</option></select></label>
<button>حفظ {{ $item[0] }}</button>
</form>
@if($last)
<section class="history"><strong>آخر خمسة إصدارات · توقيت بغداد</strong>
@foreach($versions as $v)
<p>إصدار {{ $v->revision }} · {{ number_format($v->price) }} د.ع · {{ $v->minutes }} دقيقة · {{ $v->enabled?'متاح':'متوقف' }} · <bdi>{{ \Illuminate\Support\Carbon::parse($v->created_at)->tz('Asia/Baghdad')->format('Y/m/d H:i') }}</bdi></p>
@endforeach
</section>
@endif
</details>
@endforeach
</div>
<p class="empty none" hidden>ماكو تحليل مطابق. جرّب تغيير البحث أو الحالة.</p>
</section>
@endif
<footer>LI System · نسخة محلية. لا توجد نتائج طبية أو فواتير فعلية.</footer>
</main></body></html>
