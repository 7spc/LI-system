<!doctype html><html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>إحصائيات المدير | {{ $name }}</title>
<link rel="stylesheet" href="/identity/insights.css"><script defer src="/identity/insights.js"></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head>
<body class="shell38">
@include('shell38',['dashboard38'=>false])<main>
<header><strong dir="ltr">LI <span>+</span> SYSTEM</strong><b>{{ $name }}</b><a data-ui39 href="{{ $url }}">الاستقبال</a><a data-ui39 href="{{ $url }}?stock={{ $month }}">المالية والمخزن ↗</a></header>
<section class="hero"><div><small data-ui39>لوحة المدير · توقيت بغداد</small><h1 data-ui39>أداء المختبر</h1>
<p data-ui39>الفترة <bdi>{{ $month }}</bdi> · المبالغ بالدينار العراقي</p></div>
<nav>
@foreach([$today=>'اليوم',$current=>'الشهر',substr($current,0,4)=>'السنة'] as $key=>$label)
<a href="{{ $url }}?stock=insights-{{ $key }}" @if((string)$key===$month) aria-current="page" @endif>{{ $label }}</a>
@endforeach
<button data-ui39 id="print" type="button">طباعة</button></nav></section>
<form id="period" hidden><label data-ui39>فترة أخرى <select id="scale"><option data-ui39 value="month">شهر</option><option data-ui39 value="date">يوم</option><option data-ui39 value="number">سنة</option></select></label>
<input id="when" aria-label="الفترة" type="month" value="{{ substr($month.'-01',0,7) }}" data-today="{{ substr($month.'-01-01',0,10) }}" required><button data-ui39>عرض</button></form>
<div class="cards">
@foreach(['صافي الفواتير'=>$sales,'المقبوضات'=>$receipts,'الربح التشغيلي التقديري'=>$profit,'صافي النقد'=>$net] as $label=>$amount)
<article><small>{{ $label }}</small><strong dir="ltr" class="{{ $amount<0?'loss':'' }}">{{ number_format($amount) }}</strong></article>
@endforeach
</div>
<div class="grid"><article><div class="row"><h2 data-ui39>حركة المختبر</h2><select id="metric" aria-label="مقياس الرسم"><option data-ui39 value="sales">صافي الفواتير</option><option data-ui39 value="orders">عدد الطلبات</option></select></div>
<p>{{ number_format($orders) }} طلب · {{ number_format($count) }} تحليل · المحور حسب {{ $axis }}</p>
<div class="chart">
@foreach($series as $key=>$bucket)
<button type="button" data-sales="{{ $bucket['sales'] }}" data-orders="{{ $bucket['orders'] }}" data-tick="{{ $key }}" aria-label="{{ $axis }} {{ $key }} · {{ $bucket['orders'] }} طلب · {{ $bucket['sales'] }} دينار">
<progress max="{{ max(1,max(array_column($series,'sales'))) }}" value="{{ $bucket['sales'] }}"></progress><small>{{ $key }}</small></button>
@endforeach
</div><output id="point" aria-live="polite"></output></article>
<article><small>حجوزات التطبيق · {{ $current }} دائماً</small><h2 data-ui39>رصيد الباقة</h2>
@if($capacity)
<p>{{ $capacity->plan }}</p><strong>{{ $capacity->used }} من {{ $capacity->quota }}</strong>
<progress aria-label="الحجوزات المستخدمة" max="{{ max(1,$capacity->quota) }}" value="{{ min($capacity->used,$capacity->quota) }}"></progress>
<p>{{ max(0,$capacity->quota-$capacity->used) }} متاح · {{ $capacity->quota>0?round(100*$capacity->used/$capacity->quota):0 }}٪ مستخدم</p>
@else
<p data-ui39>بيانات الباقة غير متاحة حالياً.</p>
@endif
<a href="{{ $url }}?stock=now#alerts">تنبيهات المخزون اليوم · {{ count($warnings) }} ↗</a></article></div>
<div class="grid"><article><h2 data-ui39>التحاليل الأكثر طلباً</h2>
@forelse(array_slice($tests,0,8,true) as $code=>$total)
<div class="rank"><bdi>{{ $code }}</bdi><progress aria-label="{{ $code }}" max="{{ max($tests) }}" value="{{ $total }}"></progress><b>{{ $total }}</b></div>
@empty <p data-ui39>ماكو طلبات مسجّلة بهاي الفترة.</p> @endforelse
</article><article><h2 data-ui39>حساب الربح التقديري</h2>
@foreach(['صافي الفواتير'=>$sales,'المواد المصروفة'=>$usage,'التالف'=>$loss,'المصاريف'=>$expenses,'النتيجة'=>$profit] as $key=>$value)
<p class="row">{{ $key }} <bdi>{{ number_format($value) }}</bdi></p>
@endforeach
<small>ديون المرضى الحالية · {{ number_format($debts) }} د.ع</small></article></div>
<article><h2 data-ui39>نشاط الفريق</h2><p data-ui39>عدد الحركات لكل حساب. يشمل الإرسال المتكرر بعد التصحيح، ولا يقيس جودة العمل.</p>
<div class="scroll"><table><thead><tr><th data-ui39>آخر 10 رموز للحساب</th>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>@forelse($staff as $id=>$metrics)
<tr><td><bdi>{{ substr($id,-10) }}</bdi></td>@foreach($columns as $key=>$label)<td>{{ $metrics[$key]??0 }}</td>@endforeach</tr>
@empty<tr><td colspan="6" data-ui39>لا توجد حركات خلال الفترة</td></tr>@endforelse</tbody></table></div></article>
<footer data-ui39>LI SYSTEM · تطوير محلي · بيانات تجريبية فقط</footer></main></body></html>
