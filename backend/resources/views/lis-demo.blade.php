<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title data-ui39>سجل المرضى ودليل التحاليل | LI System</title>
<link rel="stylesheet" href="/identity/lis-demo.css">
<script src="/identity/lis-demo.js" defer></script>
<link rel="stylesheet" href="/identity/intake.css">
<script src="/identity/intake.js" defer></script>
<link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head>
<body class="shell38">
@include('shell38',['dashboard38'=>false])
<header><div class="wrap bar"><b dir="ltr">LI <span>+</span> SYSTEM</b>
<a href="{{ route('laboratory.workspace',['organization'=>$organization]) }}">العودة إلى المختبر ←</a></div></header>
<main class="wrap">
<section class="hero">
<svg viewBox="0 0 200 140" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="2">
<circle cx="95" cy="68" r="60" stroke-dasharray="3 6"/><circle cx="95" cy="68" r="48"/>
<path d="M22 70H72L84 46 98 94 111 62 118 70H173" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
<circle cx="155" cy="68" r="5" fill="currentColor"/></g></svg>
<small data-ui39>مساحة المختبر · LIS</small><h1>{{ $name }}</h1>
<p><bdi data-ui39>منصة الاستقبال</bdi> · {{ now('Asia/Baghdad')->format('Y/m/d') }} · <bdi data-ui39>توقيت بغداد</bdi></p>
<div class="stats"><div><b>{{ $summary['orders'] }}</b> <bdi data-ui39>طلب اليوم</bdi></div><div><b>{{ $flow->where('pending',true)->count() }}</b> <bdi data-ui39>بانتظار الاستلام</bdi></div><div><b>{{ $active }}</b> <bdi data-ui39>تحليل متاح</bdi></div></div>
</section>
<nav><a data-ui39 href="{{ $url }}?hub=1">الإشعارات والمهام</a><a data-ui39 href="#flow">طابور الزيارات</a>
@if($desk)<a href="#appointments"><bdi data-ui39>الحجوزات</bdi> ({{ $appointments->where('state','pending')->count() }})</a><a data-ui39 href="#patients">ملف المريض</a><a data-ui39 href="#cash">الصندوق</a>@endif
<a data-ui39 href="{{ $url }}?training=1">التدريب</a>
@if($manager)<a data-ui39 href="{{ $url }}?hr=1">الموارد البشرية ↗</a><a data-ui39 href="{{ $url }}?docs=1">الوثائق ↗</a><a data-ui39 href="{{ $url }}?qc=1">الجودة QC ↗</a><a data-ui39 href="{{ $url }}?stock=insights-now">الإحصائيات ↗</a><a data-ui39 href="{{ $url }}?stock=now">المخزن والمالية ↗</a><a data-ui39 href="{{ $url }}?work=1">الأقسام والنتائج ↗</a><a data-ui39 href="#catalog">التحاليل</a><a data-ui39 href="#roles">الصلاحيات</a>@endif</nav>
<div class="dash26">@if($desk)<a href="#appointments"><bdi data-ui39>حجوزات جديدة</bdi> · {{ $appointments->where('state','pending')->count() }}</a><a data-ui39 href="#patients">فتح ملف</a>@endif<a href="#flow"><bdi data-ui39>طلبات عاجلة</bdi> · {{ $flow->where('urgent',true)->where('pending',true)->count() }}</a><button data-ui39 type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
@foreach (['lis_success','lis_warning'] as $flash)
@if(session($flash))
<div class="{{ $flash }}" data-event40 data-ui39 role="status">{{ session($flash) }}</div>
@endif
@endforeach
@include('intake-flow')
@if($desk)
@include('appointments')
@include('patient-register')
@endif
@include('intake-roles')
@if($manager)
<section id="catalog"  class="panel">
<small data-ui39>02 / إعداد الخدمات</small><h2 data-ui39>دليل التحاليل</h2>
<p data-ui39>اختر تحليلاً وحدّد السعر ووقت الإنجاز التقديري للمختبر. تقدر توقفه وتعيد تفعيله مع حفظ تاريخ التعديلات.</p>
<div class="row filters" hidden>
<label data-ui39 class="search">بحث بالاسم أو الاختصار<input type="search" dir="auto" autocomplete="off" placeholder="مثلاً CBC"></label>
<label data-ui39>الحالة<select id="state"><option data-ui39 value="">الكل</option><option data-ui39 value="active">متاح</option><option data-ui39 value="off">متوقف</option><option data-ui39 value="new">غير مضبوط</option></select></label>
</div>
<div class="list">
@foreach(([0=>['＋','إضافة تحليل جديد','خاص بهذا المختبر']]+$items) as $id=>$item)
@php($versions = $history->get($id,collect()))
@php($last = $versions->first())
<details id="test38-{{ $id }}" data-search="{{ implode(' ',$item) }}" data-state="{{ !$last?'new':($last->enabled?'active':'off') }}">
<summary><bdi class="code">{{ $item[0] }}</bdi><div class="grow"><strong>{{ $item[1] }}</strong><small>{{ $item[2] }}</small><small>{{ implode(' · ',($specimens[$item[0]]['types'] ?? [])) ?: 'لم تُضبط العينات' }}</small></div>
@if($last)<div class="cost">{{ number_format($last->price) }} د.ع<small>{{ $last->minutes }} <bdi data-ui39>دقيقة</bdi></small></div>@endif
<span class="pill">{{ !$last?'غير مضبوط':($last->enabled?'متاح':'متوقف') }}</span></summary>
<form method="post" action="{{ $url }}" class="row edit">
@csrf
<input type="hidden" name="item" value="{{ $id }}"><input type="hidden" name="revision" value="{{ $last->revision ?? 0 }}">
@if(!$id)
<label data-ui39>الرمز الثابت<input required name="code" dir="ltr" maxlength="24" pattern="[A-Za-z][A-Za-z0-9_\-]{0,23}" placeholder="TEST_01"></label>
<label data-ui39>اسم التحليل<input required name="title" maxlength="100"></label>
<label data-ui39>القسم الأولي<select name="section" required>
@foreach($sections as $key=>$dep)
@if($dep->enabled)<option value="{{ $key }}">{{ $dep->title }}</option>@endif
@endforeach
</select></label>
@endif
<label data-ui39>الوحدة<input name="unit" maxlength="40" dir="auto" value="{{ $defs[$id]['unit']??'' }}"></label>
<label data-ui39>السعر بالدينار العراقي<input name="price" required type="number" min="0" max="99999999" value="{{ $last->price ?? '' }}"></label>
<label data-ui39>مدة الإنجاز بالدقائق<input name="minutes" required type="number" min="1" max="43200" value="{{ $last->minutes ?? '' }}"></label>
<label data-ui39>الحالة<select name="enabled"><option data-ui39 value="1">متاح</option><option value="0" @selected($last && !$last->enabled)>متوقف</option></select></label>
<fieldset class="types28"><legend data-ui39>أنواع العينات المسموحة · اختر واحداً أو أكثر</legend>
@foreach(\App\Domain\Lis\ReceivedSamples::TYPES as $type)
<label data-ui39><input type="checkbox" name="types[]" value="{{ $type }}" @checked(in_array($type,($specimens[$item[0]]['types'] ?? []),true))>{{ $type }}</label>
@endforeach
</fieldset>
<fieldset class="panel29">
<legend data-ui39>مؤشرات التحليل المركّب · اختياري</legend>
<input type="hidden" name="panel_editor" value="29">
<p data-ui39>رتّب المؤشرات حسب ظهورها في التقرير. لكل مؤشر وحدة ومجال ثابت اختياري. اترك الوحدة والفئات العامة فارغة عند استخدام المؤشرات.</p>
<div data-components>
@foreach(($defs[$id]['panel']??[]) as $n=>$part)
@include('component-row',['pos'=>$n,'part29'=>$part])
@endforeach
</div>
<template>@include('component-row',['pos'=>0,'part29'=>[]])</template>
<button data-ui39 type="button" data-append>＋ إضافة مؤشر</button>
<output aria-live="polite"></output>
</fieldset>
<fieldset class="bands29"><legend data-ui39>المجالات المرجعية حسب العمر والجنس</legend>
<p data-ui39>العمر بالسنوات المكتملة والحدّان مشمولان. اترك الصف فارغاً إذا لم يُعتمد مجال.</p>
@for($n=0;$n<8;$n++)
@php($band=$defs[$id]['bands'][$n]??[])
<div>
<select aria-label="الجنس" name="bands[{{ $n }}][sex]">
@foreach(['all'=>'الجميع','m'=>'ذكر','f'=>'أنثى'] as $k=>$caption)
<option value="{{ $k }}" @selected(($band['sex']??'all')===$k)>{{ $caption }}</option>
@endforeach
</select>
@foreach(['min'=>'من عمر','max'=>'إلى عمر'] as $k=>$caption)
<input aria-label="{{ $caption }}" placeholder="{{ $caption }}" type="number" min="0" max="150" name="bands[{{ $n }}][{{ $k }}]" value="{{ $band[$k]??'' }}">
@endforeach
<input aria-label="المجال" placeholder="المجال المرجعي" dir="auto" maxlength="100" name="bands[{{ $n }}][value]" value="{{ $band['value']??'' }}">
</div>
@endfor
</fieldset>
<button>{{ $id?'حفظ '.$item[0]:'إضافة التحليل' }}</button>
</form>
@if($last)
<section class="history"><strong data-ui39>آخر خمسة إصدارات · توقيت بغداد</strong>
@foreach($versions as $v)
<p>إصدار {{ $v->revision }} · {{ implode("، ",json_decode($v->specimen_types ?? "[]",true)) ?: "غير مضبوط" }} · {{ number_format($v->price) }} د.ع · {{ $v->minutes }} دقيقة · {{ $v->enabled?'متاح':'متوقف' }} · <bdi>{{ \Illuminate\Support\Carbon::parse($v->created_at)->tz('Asia/Baghdad')->format('Y/m/d H:i') }}</bdi></p>
@endforeach
</section>
@endif
</details>
@endforeach
</div>
<p data-ui39 class="empty none" hidden>ماكو تحليل مطابق. جرّب تغيير البحث أو الحالة.</p>
</section>
@endif
<footer data-ui39>LI System · نسخة محلية. لا توجد نتائج طبية أو فواتير فعلية.</footer>
</main></body></html>
