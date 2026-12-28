<!doctype html><html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>الموارد البشرية · {{ $name }}</title>
<link rel="stylesheet" href="/identity/hr.css"><script defer src="/identity/hr.js"></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head><body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$token=fn()=>(string)\Illuminate\Support\Str::ulid();
$personName=fn($id)=>$profiles[$id]['name']??$team->get($id)?->email??substr($id,-10);
$states=['pending'=>'بانتظار المدير','approve'=>'معتمد','reject'=>'مرفوض','void'=>'معكوس'];
$ratio=$team->count()?round(100*count(array_intersect_key($present,$team->all()))/$team->count()):0;
uasort($shifts,fn($a,$b)=>$a['start']<=>$b['start']);
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span><a href="{{ $manager?$url:route('laboratory.workspace',['organization'=>$org]) }}">عودة للمختبر ←</a></header>
<main>
@if(session('hrError'))<p data-event40 data-ui39 role="alert">{{ session('hrError') }}</p>@endif
@if(session('hrSaved'))<p data-event40 data-ui39 role="status">{{ session('hrSaved') }}</p>@endif
<section class="hero"><div><small>{{ $manager?'مدير المختبر':'مسؤول الموارد البشرية' }} / {{ $today }} · بغداد</small>
<h1 data-ui39>فريق المختبر</h1><p data-ui39>الملفات الوظيفية والحضور والرواتب</p>
<a href="#requests">طلبات بانتظار القرار · {{ $pendingCount }}</a></div>
<svg viewBox="0 0 190 190" aria-label="نسبة الحضور المفتوح">
<circle cx="95" cy="95" r="86" stroke="#97ffdf" stroke-dasharray="2 8" fill="none" class="orbit"/>
<circle cx="95" cy="95" r="70" stroke="#ffffff20" fill="none" stroke-width="11"/>
<circle cx="95" cy="95" r="70" stroke="#92f2d6" fill="none" stroke-width="11" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ $ratio }} 100" transform="rotate(-90 95 95)" class="ring"/>
<text x="95" y="96" text-anchor="middle" font-size="31" fill="white">{{ $ratio }}٪</text><text x="95" y="119" text-anchor="middle" font-size="12" fill="white" data-ui39>حضور مفتوح</text></svg></section>
<nav><a data-ui39 href="#people">الفريق</a><a data-ui39 href="#schedule">المناوبات</a><a data-ui39 href="#attendance">الدوام</a><a data-ui39 href="#requests">الإجازات والرواتب</a><a data-ui39 href="#log">السجل</a></nav>
<div class="cards">
@foreach(['أعضاء نشطون'=>$team->count(),'حضور مفتوح'=>count($present),'مناوبات اليوم'=>count(array_filter($shifts,fn($s)=>substr($s['start'],0,10)===$today)),'رواتب '.$month.' · د.ع'=>number_format($paid)] as $label=>$value)
<article><small>{{ $label }}</small><strong>{{ $value }}</strong></article>
@endforeach
</div>
<section id="people"><div class="line"><h2 data-ui39>الملفات الوظيفية</h2><input type="search" id="search" placeholder="الاسم أو الوظيفة أو البريد" aria-label="بحث عن موظف"></div>
<p data-ui39>افتح بطاقة الموظف لتسجيل عقده أو مناوبته أو إعداد طلب باسمه. التسجيل يدوي بتوقيت بغداد.</p>
@forelse($team as $id=>$person)
@php($p=$profiles[$id]??[])
<details class="member" id="staff38-{{ $id }}"><summary><span class="avatar">{{ mb_substr($personName($id),0,1) }}</span>
<span class="grow">{{ $personName($id) }}<small>{{ $p['job']??'بانتظار الملف' }} · <bdi>{{ $person->email }}</bdi></small></span>
@if(!empty($p['end']) && $p['end']<=$soon)<em>{{ $p['end']<$today?'عقد منتهٍ':'ينتهي قريباً' }} · {{ $p['end'] }}</em>@endif
<b>{{ isset($present[$id])?'حاضر':'خارج الدوام' }}</b></summary>
<details><summary data-ui39>إشعار شخصي للموظف</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="member" value="{{ $id }}">
<label data-ui39>نص الإشعار<input name="note" required maxlength="250"></label><button data-ui39 name="kind" value="notice">إرسال إلى بوابة الموظف</button>
</form></details>
@if($manager || $person->user_id!==$actor)
<details @if(!$p) open @endif><summary data-ui39>البيانات والعقد</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="member" value="{{ $id }}"><input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="rev" value="{{ $p['rev']??'new' }}">
@foreach(['name'=>'الاسم الكامل','job'=>'المسمى الوظيفي','contract'=>'رقم العقد أو مرجعه'] as $field=>$caption)
<label>{{ $caption }}<input name="{{ $field }}" required maxlength="{{ $field==='name'?100:80 }}" value="{{ $p[$field]??'' }}"></label>
@endforeach
<label data-ui39>الراتب الأساسي بالدينار<input type="number" name="base" required min="0" max="1000000000" value="{{ $p['base']??'' }}"></label>
<label data-ui39>بداية العقد<input name="start" type="date" required value="{{ $p['start']??'' }}"></label>
<label data-ui39>النهاية · اختياري<input name="end" type="date" value="{{ $p['end']??'' }}"></label>
<button data-ui39 name="kind" value="profile">حفظ نسخة العقد</button></form></details>
@else
<p data-ui39>تعديل عقدك من صلاحية المدير.</p>
@endif
@if($p)
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="member" value="{{ $id }}"><input type="hidden" name="token" value="{{ $token() }}">
@if(isset($present[$id]))<input type="hidden" name="ref" value="{{ $present[$id][1] }}"><span>منذ {{ $present[$id][0]->format('Y-m-d H:i') }}</span><button data-ui39 name="kind" value="out">تسجيل الانصراف</button>
@else<button data-ui39 name="kind" value="in">تسجيل الحضور الآن</button>@endif
</form>
@foreach(['shift'=>'جدولة مناوبة','leave'=>'طلب إجازة','payroll'=>'إعداد راتب'] as $op=>$label)
<details><summary>{{ $label }}</summary>
<form method="post" action="{{ $home }}" class="{{ $op }}">@csrf
<input type="hidden" name="member" value="{{ $id }}"><input type="hidden" name="token" value="{{ $token() }}">
@if($op==='payroll')
<input type="hidden" name="rev" value="{{ $p['rev'] }}">
<label data-ui39>شهر الاستحقاق<input type="month" name="month" required max="{{ $month }}" value="{{ $month }}"></label>
<label data-ui39>المكافآت<input type="number" name="bonus" min="0" max="1000000000" value="0" required></label>
<label data-ui39>الاستقطاعات<input type="number" name="deduct" min="0" max="1000000000" value="0" required></label>
<span>الأساسي {{ number_format($p['base']) }} د.ع</span><output data-base="{{ $p['base'] }}"></output>
@else
@foreach(['start'=>'من','end'=>'إلى'] as $field=>$caption)
<label>{{ $caption }}<input name="{{ $field }}" required type="{{ $op==='shift'?'datetime-local':'date' }}"></label>
@endforeach
@endif
<label data-ui39>التفاصيل<input required name="note" maxlength="250"></label><button name="kind" value="{{ $op }}">{{ $label }}</button></form>
</details>
@endforeach
@endif
</details>
@empty<p data-ui39>أضف موظفاً من إدارة الفريق وفعّل عضويته أولاً.</p>@endforelse
</section>
<section id="schedule"><h2 data-ui39>جدول المناوبات</h2>
@forelse($shifts as $ref=>$s)
<details><summary>{{ $personName($s['member']) }} · <bdi>{{ str_replace('T',' ',$s['start']) }} — {{ str_replace('T',' ',$s['end']) }}</bdi></summary>
<p>{{ $s['note'] }}</p>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="ref" value="{{ $ref }}"><input type="hidden" name="member" value="{{ $s['member'] }}">
<label data-ui39>سبب الإلغاء<input name="note" required maxlength="250"></label><button data-ui39 class="alt" name="kind" value="cancel">إلغاء المناوبة</button></form></details>
@empty<p data-ui39>لا توجد مناوبات مسجّلة.</p>@endforelse</section>
<section id="attendance"><h2 data-ui39>سجل الدوام</h2>
@foreach($present as $id=>$open)
<p>{{ $personName($id) }} · حضور مفتوح منذ {{ $open[0]->format('Y-m-d H:i') }}</p>
@if($manager && !$team->has($id))
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="member" value="{{ $id }}"><input type="hidden" name="ref" value="{{ $open[1] }}">
<button data-ui39 name="kind" value="out">إنهاء حضور عضوية غير نشطة</button></form>
@endif
@endforeach
@foreach(array_reverse($times) as [$id,$from,$to,$minutes])
<div class="line"><b>{{ $personName($id) }}</b><bdi>{{ $from }} — {{ $to }}</bdi><span>{{ intdiv($minutes,60) }} س · {{ $minutes%60 }} د</span></div>
@endforeach
@if(!$times && !$present)<p data-ui39>لا توجد سجلات دوام.</p>@endif</section>
<section id="requests"><h2 data-ui39>الإجازات والرواتب</h2><p data-ui39>تأكيد صرف الراتب يسجّل مصروفاً بتاريخ اليوم. لا ينفّذ تحويلاً مالياً.</p>
@forelse(array_reverse($requests,true) as $ref=>$r)
<details><summary>{{ $personName($r['member']) }} · {{ $r['kind']==='leave'?'إجازة':('راتب '.$r['month']) }} · <em data-ui39>{{ $states[$r['state']] }}</em></summary>
@if($r['kind']==='leave')<p>من {{ $r['start'] }} إلى {{ $r['end'] }}</p>
@else<p>الأساسي {{ number_format($r['base']) }} · مكافآت {{ number_format($r['bonus']) }} · استقطاعات {{ number_format($r['deduct']) }} · الصافي {{ number_format($r['net']) }} د.ع</p>@endif
<p>{{ $r['note'] }} · <bdi>{{ $ref }}</bdi></p>
@if($manager && $r['state']==='pending')
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="ref" value="{{ $ref }}">
<label data-ui39>سبب القرار أو مرجع الدفع<input required name="note" maxlength="250"></label>
<button name="kind" value="approve">{{ $r['kind']==='leave'?'اعتماد الإجازة':'تأكيد الصرف وتسجيل المصروف' }}</button>
<button data-ui39 name="kind" value="reject" class="alt">رفض الطلب</button></form>
@endif</details>
@empty<p data-ui39>لا توجد طلبات.</p>@endforelse</section>
<section id="log"><h2 data-ui39>سجل التغييرات</h2>
@foreach(array_reverse($history) as [$at,$id,$verb,$detail,$user,$ref])
<div class="line"><small>{{ $at }}</small><b>{{ $personName($id) }} · {{ $verb }}</b><span>{{ $detail }}</span><small>الحساب {{ $user }} · {{ $ref }}</small></div>
@endforeach</section>
<footer data-ui39>LI SYSTEM · نسخة محلية للبيانات التجريبية فقط</footer></main></body></html>
