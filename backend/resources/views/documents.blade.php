<!doctype html><html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>مكتبة الوثائق · {{ $name }}</title>
<link rel="stylesheet" href="/identity/documents.css"><script defer src="/identity/documents.js"></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head><body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$fresh=fn()=>(string)\Illuminate\Support\Str::ulid();
$labels=['active'=>'سارية أو بلا تاريخ','soon'=>'تنتهي خلال 30 يوماً','expired'=>'منتهية','archive'=>'مؤرشفة'];
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span><a href="{{ $manager?$url:route('laboratory.workspace',['organization'=>$org]) }}">عودة للمختبر ←</a></header>
<main>
@if(session('docError'))<p data-event40 data-ui39 role="alert">{{ session('docError') }}</p>@endif
@if(session('docSaved'))<p data-event40 data-ui39 role="status">{{ session('docSaved') }}</p>@endif
<section class="hero"><div><small>{{ $manager?'مدير المختبر':'مسؤول الوثائق' }} &nbsp; / &nbsp; {{ $today }} · بغداد</small>
<h1 data-ui39>مكتبة الوثائق</h1><p data-ui39>كل الإصدارات والمرفقات في سجل واحد</p>
<a data-ui39 href="#new" id="open">＋ إيداع وثيقة</a></div>
<svg viewBox="0 0 280 190" aria-hidden="true"><defs><linearGradient id="cover" x2=".8" y2="1"><stop stop-color="#94f0d2"/><stop offset="1" stop-color="#26aeaa"/></linearGradient></defs>
<circle cx="144" cy="95" r="87" fill="none" stroke="#ffffff33" stroke-dasharray="3 8"/>
<path d="M42 156V54Q42 42 54 42H103L121 57H215Q224 57 224 68V156Z" fill="#17848d"/>
<g class="papers"><rect x="83" y="28" width="123" height="124" rx="9" transform="rotate(9 145 90)" fill="#a1cbd6"/><rect x="71" y="32" width="128" height="118" rx="10" fill="#f8ffff"/>
<path d="M89 52H130M89 66H173M89 80H150" stroke="#6893aa" stroke-width="5" stroke-linecap="round"/></g>
<path d="M42 154 57 96Q59 87 70 87H232Q244 87 240 100L224 155Q222 165 210 165H55Q40 165 42 154" fill="url(#cover)"/>
<path d="M77 110H115" stroke="#0c5b61" stroke-width="7" stroke-linecap="round"/></svg></section>
<div class="stats">
@foreach($labels as $key=>$label)
<button data-ui39 type="button" data-state="{{ $key }}" aria-pressed="false"><strong>{{ $counts[$key] }}</strong>{{ $label }}</button>
@endforeach
</div>
@if($counts['expired']+$counts['soon']>0)
<p class="notice">تنبيه الانتهاء · {{ $counts['expired'] }} منتهية و{{ $counts['soon'] }} تستحق التجديد خلال 30 يوماً. اختر البطاقة لتصفية القائمة.</p>
@endif
<details id="new"><summary data-ui39>إضافة وثيقة إلى المكتبة</summary>
@include('document-form',['action'=>'create','doc'=>[]])
</details>
<section class="library"><div class="tools"><input type="search" id="find" placeholder="ابحث بالعنوان أو المرجع أو وصف المرفق" aria-label="بحث">
<select id="category" aria-label="التصنيف"><option data-ui39 value="">كل التصنيفات</option>
@foreach($categories as $category)<option data-ui39 value="{{ $category }}">{{ $category }}</option>@endforeach
</select><button data-ui39 id="reset">عرض الكل</button><output aria-live="polite">{{ count($docs) }} وثيقة</output></div>
@foreach($docs as $id=>$doc)
<details class="record" id="d{{ $id }}" data-kind="{{ $doc['category'] }}" data-status="{{ $doc['state'] }}">
<summary><span class="file">{{ strtoupper($doc['history'][$doc['current']]['ext']) }}</span>
<span class="title"><b>{{ $doc['title'] }}</b><small>{{ $doc['category'] }} · إصدار {{ $doc['version'] }} · {{ $doc['scope']==='private'?'خاص بالمدير':'مشترك' }}</small></span>
<span data-ui39 class="badge">{{ $labels[$doc['state']] }}</span><bdi>{{ $doc['expiry']??'بلا تاريخ' }}</bdi></summary>
<p data-ui39>مرجع الوثيقة <bdi>{{ $id }}</bdi></p>
@if(!$doc['archived'])
@foreach(['revise','attach'] as $action)
<details><summary>{{ $action==='revise'?'رفع إصدار جديد':'إضافة مرفق للإصدار الحالي' }}</summary>
@include('document-form',['action'=>$action])
</details>
@endforeach
@endif
@if($manager)
<details><summary>{{ $doc['archived']?'استعادة الوثيقة':'نقل إلى الأرشيف' }}</summary>
@include('document-form',['action'=>$doc['archived']?'restore':'archive'])
</details>
@endif
<h3 data-ui39>سجل الإصدارات والتعديلات</h3>
@foreach(array_reverse($doc['history'],true) as $ref=>$entry)
<div class="event"><span><b>{{ $verbs[$entry['kind']] }} · إصدار {{ $entry['version'] }}</b> {{ $entry['note'] }}
@if(isset($entry['title']))<small>{{ $entry['title'] }} · {{ $entry['category'] }} · {{ $entry['expiry']??'بلا تاريخ' }}</small>@endif
<small>{{ $entry['date'] }} · الحساب <bdi>{{ $entry['actor'] }}</bdi></small></span>
@if(isset($entry['ext']))
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="op" value="download"><input type="hidden" name="token" value="{{ $ref }}"><input type="hidden" name="document" value="{{ $id }}">
<button>تنزيل {{ strtoupper($entry['ext']) }} · {{ ceil($entry['size']/1024) }} ك.ب</button></form>
@endif</div>
@endforeach
</details>
@endforeach
<p data-ui39 id="empty" @if($docs) hidden @endif>لا توجد وثائق مطابقة. غيّر التصفية أو أضف وثيقة.</p></section>
<footer data-ui39>تطوير محلي · ملفات إدارية تجريبية موثوقة فقط · لا يوجد فحص للبرمجيات الضارة</footer>
</main></body></html>
