<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>بوابتي الشخصية · {{ $name }}</title>
<link rel="stylesheet" href="/identity/employee.css"><script defer src="/identity/employee.js"></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head><body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$token=fn()=>(string)\Illuminate\Support\Str::ulid();
$unread=count(array_diff_key($messages,$seen));
$upcoming=array_filter($shifts,fn($s)=>$s['end']>$moment);
$next=reset($upcoming);
$leaves=array_filter($requests,fn($r)=>$r['kind']==='leave');
$payroll=array_filter($requests,fn($r)=>$r['kind']==='payroll' && in_array($r['state'],['approve','void'],true));
$states=['pending'=>'قيد المراجعة','approve'=>'موافق عليه','reject'=>'مرفوض','void'=>'تم عكس الصرف'];
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span><a href="{{ route('laboratory.workspace',['organization'=>$org]) }}">عودة للمختبر ←</a></header>
<main>
@if(session('hrError'))<p data-event40 data-ui39 role="alert">{{ session('hrError') }}</p>@endif
@if(session('hrSaved'))<p data-event40 data-ui39 role="status">{{ session('hrSaved') }}</p>@endif
<div class="hero"><div><small>بوابتي الشخصية · {{ $today }}</small>
<h1>{{ $profile['name']??'مرحباً بك' }}</h1><p>{{ $profile['job']??'بانتظار استكمال الملف الوظيفي من الإدارة' }}</p>
@if($profile)
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}">
@if($open)<input type="hidden" name="ref" value="{{ $open[1] }}"><button data-ui39 name="kind" value="out">تسجيل الانصراف</button>
@else<button data-ui39 name="kind" value="in">تسجيل الحضور</button>@endif
</form>
@endif
</div><div class="clock"><svg viewBox="0 0 180 180" aria-hidden="true"><circle cx="90" cy="90" r="82" stroke-dasharray="2 6.587" stroke-width="5"/><circle cx="90" cy="90" r="72" stroke-dasharray="89 363" stroke-width="3"/></svg>
<time dir="ltr" id="clock">{{ substr($moment,11) }}</time><small data-ui39>توقيت بغداد</small></div></div>
<nav><a data-ui39 href="{{ route('laboratory.lis-demo',['organization'=>$org]) }}?hub=1">مركز المهام</a><a data-ui39 href="#attendance">دوامي</a><a data-ui39 href="#shifts">مناوباتي</a><a data-ui39 href="#requests">إجازاتي</a><a data-ui39 href="#pay">رواتبي</a><a data-ui39 href="#messages">الإشعارات <b>{{ $unread }}</b></a></nav>
<div class="cards">
<a data-ui39 href="#attendance">حالة الدوام<strong>{{ $open?'حاضر':'خارج الدوام' }}</strong><small>{{ $open?'منذ '.$open[0]->format('Y-m-d H:i'):'حسب سجل المختبر' }}</small></a>
<a data-ui39 href="#shifts">أقرب مناوبة<strong>{{ $next?str_replace('T',' ',$next['start']):'لا توجد' }}</strong><small>{{ count($upcoming) }} جارية أو قادمة</small></a>
<a data-ui39 href="#messages">صندوق الوارد<strong>{{ $unread }} غير مقروء</strong><small data-ui39>قرارات الإدارة وتحديثات الجدول</small></a>
</div>
<div class="grid">
<section id="shifts"><h2 data-ui39>جدول مناوباتي</h2>
@forelse($upcoming as $shift)
<article><bdi>{{ str_replace('T',' ',$shift['start']) }} ← {{ str_replace('T',' ',$shift['end']) }}</bdi><p>{{ $shift['note'] }}</p></article>
@empty<p data-ui39>لم تُجدول مناوبات قادمة.</p>@endforelse
<details><summary data-ui39>المناوبات السابقة</summary>
@foreach(array_diff_key($shifts,$upcoming) as $shift)<p><bdi>{{ str_replace('T',' ',$shift['start']) }} — {{ str_replace('T',' ',$shift['end']) }}</bdi></p>@endforeach
</details></section>
<section id="attendance"><h2 data-ui39>سجل الدوام</h2>
@if($open)<p>الحضور الحالي · {{ $open[0]->format('Y-m-d H:i') }}</p>@endif
@forelse(array_reverse($times) as [$member,$from,$to,$minutes])
<article><bdi>{{ $from }} — {{ $to }}</bdi><small>{{ intdiv($minutes,60) }} ساعة · {{ $minutes%60 }} دقيقة</small></article>
@empty<p data-ui39>لا توجد فترات مكتملة.</p>@endforelse</section>
<section id="requests"><h2 data-ui39>إجازاتي</h2>
@if($profile)
<form method="post" action="{{ $home }}" id="leave">@csrf
<input type="hidden" name="token" value="{{ $token() }}">
<label data-ui39>من<input name="start" type="date" required></label><label data-ui39>إلى<input name="end" type="date" required></label>
<label data-ui39>سبب الإجازة<input name="note" maxlength="250" required></label>
<button data-ui39 name="kind" value="leave">تقديم طلب إجازة</button></form>
@endif
@foreach(array_reverse($leaves) as $r)
<article><em data-ui39>{{ $states[$r['state']] }}</em><p>{{ $r['start'] }} — {{ $r['end'] }}</p><small>{{ $r['note'] }}</small></article>
@endforeach</section>
<section id="pay"><h2 data-ui39>كشوف الرواتب</h2>
@forelse(array_reverse($payroll,true) as $ref=>$pay)
<details><summary>راتب {{ $pay['month'] }} · {{ $pay['state']==='approve'?'معتمد':'معكوس' }}</summary>
@if($pay['state']==='approve')
@foreach(['الأساسي'=>$pay['base'],'المكافآت'=>$pay['bonus'],'الاستقطاعات'=>$pay['deduct'],'الصافي'=>$pay['net']] as $label=>$value)
<p class="row">{{ $label }} <bdi>{{ number_format($value) }} د.ع</bdi></p>
@endforeach
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="ref" value="{{ $ref }}"><input data-print40 type="hidden" name="language" value="ar"><button data-ui39 name="kind" value="pdf">تنزيل كشف الراتب PDF ↓</button>
</form>
@else<p data-ui39>تم عكس الصرف، راجع إدارة المختبر.</p>@endif
</details>
@empty<p data-ui39>ستظهر الكشوف هنا بعد تأكيد الصرف.</p>@endforelse</section></div>
<section id="messages"><div class="row"><h2 data-ui39>إشعارات الإدارة</h2><a data-ui39 href="{{ $home }}#messages">تحديث ↻</a></div>
@forelse(array_reverse($messages,true) as $ref=>$message)
<article class="row"><div><b>{{ $message['title'] }}</b><small>{{ $message['time'] }}</small><p>{{ $message['text'] }}</p></div>
@if(!isset($seen[$ref]))
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="ref" value="{{ $ref }}"><button data-ui39 name="kind" value="seen">تحديد كمقروء</button></form>
@else<small data-ui39>مقروء</small>@endif</article>
@empty<p data-ui39>لا توجد إشعارات بعد.</p>@endforelse</section>
<footer data-ui39>LI SYSTEM · نسخة محلية للبيانات التجريبية فقط</footer></main></body></html>
