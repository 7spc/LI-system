<!doctype html><html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>إدارة الجودة | {{ $name }}</title>
<link rel="stylesheet" href="/identity/quality.css"><script defer src="/identity/quality.js"></script>
<link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head><body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$token=fn()=>(string)\Illuminate\Support\Str::ulid();
$active=array_filter($devices,fn($item)=>$item['active']);
$waiting=count(array_filter($pending,fn($item)=>$item['state']==='review'));
@endphp
<header><strong dir="ltr">LI <i>+</i> SYSTEM</strong><b>{{ $name }}</b>
<a href="{{ $manager?$url:route('laboratory.workspace',['organization'=>$org]) }}">عودة للمختبر ←</a></header>
<main>
@if(session('qcError'))<p data-event40 data-ui39 role="alert">{{ session('qcError') }}</p>@endif
@if(session('qcSaved'))<p data-event40 data-ui39 role="status">{{ session('qcSaved') }}</p>@endif
<section class="hero"><div><small>{{ $manager?'مدير المختبر':'مسؤول الجودة' }} / {{ $today }} · بغداد</small>
<h1 data-ui39>إدارة الجودة <bdi>QC</bdi></h1>
<p data-ui39>سجل داخلي للتطوير المحلي · بيانات تجريبية فقط</p>
<a data-ui39 class="cta" href="#new">＋ تسجيل فحص</a> <a data-ui39 href="#cases">مراجعة الحالات ↓</a></div>
<svg viewBox="0 0 240 200" aria-hidden="true"><g fill="none" stroke="currentColor">
<circle cx="120" cy="100" r="94" opacity=".18"/><circle class="orbit" cx="120" cy="100" r="82" stroke-width="3" stroke-dasharray="2 9"/>
<circle cx="120" cy="100" r="68" opacity=".3"/><path stroke-width="3" d="M120 48 162 64V98Q162 130 120 153Q78 130 78 98V64Z"/>
<path class="tick" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" d="M100 98 115 113 142 83"/></g></svg></section>
<nav><a data-ui39 href="#new">الفحوصات</a><a data-ui39 href="#devices">الأجهزة والمعايرة</a><a data-ui39 href="#cases">الإجراءات التصحيحية</a><a data-ui39 href="#log">السجل</a><button data-ui39 id="print" type="button">طباعة</button></nav>
<div class="stats">
@foreach(['الأجهزة العاملة'=>count($active),'الفحوصات المسجّلة'=>count($checks),'تنبيهات المعايرة'=>count($alerts),'المتابعات المفتوحة'=>count($pending)] as $text=>$value)
<article><small>{{ $text }}</small><strong>{{ $value }}</strong></article>
@endforeach
</div>
<div class="split">
<section id="new"><small data-ui39>01 / ضبط الجودة</small><h2 data-ui39>تسجيل فحص</h2>
@if($active)
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="check"><input type="hidden" name="token" value="{{ $token() }}">
<label data-ui39>الجهاز<select name="device" required><option data-ui39 value="">اختر الجهاز</option>
@foreach($active as $key=>$row)
<option value="{{ $key }}:{{ $row['rev'] }}">{{ $row['name'] }} · {{ $row['serial'] }} · موعد المعايرة {{ $row['due'] }}</option>
@endforeach
</select></label>
<label data-ui39>التحليل<select name="assay" required><option data-ui39 value="">اختر التحليل</option>
@foreach($catalog as $test)<option value="{{ $test[0] }}">{{ $test[0] }} · {{ $test[1] }}</option>@endforeach
</select></label>
<label data-ui39>رقم الدفعة<input required name="lot" maxlength="60" dir="auto"></label>
<label data-ui39>القراءة والوحدة<input required name="reading" maxlength="120" dir="auto"></label>
<label data-ui39 class="wide">قرار المسؤول · يدوي<select required name="decision"><option data-ui39 value="">حدّد القرار</option><option data-ui39 value="ok">مقبول</option><option data-ui39 value="flag">فتح متابعة تصحيحية</option></select></label>
<label data-ui39 class="wide">ملاحظات دون معلومات مرضى<textarea name="note" maxlength="500"></textarea></label>
<button data-ui39>حفظ الفحص</button></form>
@else
<p data-ui39>لا يوجد جهاز عامل. يضيف المدير الجهاز من قسم الأجهزة أو يعيد تشغيل جهاز مسجّل.</p>
@endif
</section>
<section><small data-ui39>02 / مركز التنبيهات</small><h2 data-ui39>الأسبوع القادم والمتأخرات</h2>
@forelse($alerts as $alert)<a class="alert" href="#devices">{{ $alert }}</a>
@empty<p data-ui39>لا توجد معايرات متأخرة أو مستحقة خلال سبعة أيام.</p>@endforelse
<hr><a href="#cases">{{ count($pending)-$waiting }} بانتظار إجراء · {{ $waiting }} بانتظار مراجعة المدير</a>
<p data-ui39>التنبيهات داخل اللوحة فقط. لا تتغيّر حالة الجهاز أو نتائج المرضى تلقائياً.</p></section></div>
<section id="devices"><small data-ui39>03 / سجل الأجهزة</small><h2 data-ui39>الأجهزة والمعايرة</h2>
@if($manager)
<details><summary data-ui39>＋ إضافة جهاز</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="device"><input type="hidden" name="token" value="{{ $token() }}">
<label data-ui39>اسم الجهاز<input name="name" maxlength="80" required></label><label data-ui39>الرقم التسلسلي<input name="serial" maxlength="60" required></label>
<label data-ui39>موعد المعايرة<input type="date" name="due" min="{{ $today }}" required></label><button data-ui39>إضافة الجهاز</button></form></details>
@endif
@forelse($devices as $id=>$device)
<details><summary>{{ $device['name'] }} · <bdi>{{ $device['serial'] }}</bdi> <em>{{ $device['active']?'عامل':'متوقف' }}</em> · الموعد {{ $device['due'] }}</summary>
<p>آخر تسجيل معايرة {{ $device['last'] }}</p>
@foreach(($manager?['calibrate','status']:['calibrate']) as $op)
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="{{ $op }}">
<input type="hidden" name="device" value="{{ $id }}"><input type="hidden" name="rev" value="{{ $device['rev'] }}">
<label>{{ $op==='status'?'سبب تغيير الحالة':'توثيق المعايرة ومرجعها' }}<input name="note" required minlength="3" maxlength="500"></label>
@if($op==='calibrate')
<label data-ui39>الموعد التالي<input type="date" name="due" min="{{ $today }}" required></label><button data-ui39>تسجيل المعايرة</button>
@else
<input type="hidden" name="active" value="{{ $device['active']?'0':'1' }}"><button class="alt">{{ $device['active']?'إيقاف الجهاز':'إعادة التشغيل' }}</button>
@endif
</form>
@endforeach
</details>
@empty<p data-ui39>سجل الأجهزة فارغ حالياً.</p>@endforelse
</section>
<section id="cases"><small data-ui39>04 / المتابعة</small><h2 data-ui39>الإجراءات التصحيحية</h2>
@forelse($pending as $id=>$case)
<article><em>{{ $case['state']==='review'?'بانتظار المدير':'بانتظار إجراء' }}</em>
<h3>{{ $devices[$case['device']]['name'] }} · {{ $case['assay'] }} · {{ $case['lot'] }}</h3>
<small>{{ $case['date'] }} · <bdi>{{ $id }}</bdi></small>
<p>{{ $case['reading'] }} · {{ $case['note']??'' }}</p>
@if(isset($case['latest']))<p>آخر تحديث · {{ $case['latest'] }}</p>@endif
@if($manager || $case['state']==='open')
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="case" value="{{ $id }}"><input type="hidden" name="rev" value="{{ $case['rev'] }}">
<label class="wide">{{ $case['state']==='open'?'الإجراء المتخذ وتوثيق المتابعة':'نتيجة المراجعة وسبب القرار' }}<textarea name="note" minlength="3" maxlength="500" required></textarea></label>
@if($case['state']==='open')<button data-ui39 name="kind" value="action">إرسال للمدير</button>
@else<button data-ui39 name="kind" value="close">اعتماد الإغلاق</button><button data-ui39 class="alt" name="kind" value="return">إعادة للمتابعة</button>@endif
</form>
@endif
</article>
@empty<p data-ui39>لا توجد حالات مفتوحة.</p>@endforelse
</section>
<section id="log"><small data-ui39>05 / الأثر التدقيقي</small><h2 data-ui39>سجل الجودة</h2>
<input id="filter" type="search" aria-label="بحث بالسجل" placeholder="ابحث بالجهاز أو التحليل أو رقم الدفعة أو الحالة">
<div class="scroll"><table><thead><tr><th data-ui39>التوقيت</th><th data-ui39>الحركة</th><th data-ui39>الجهاز</th><th data-ui39>التفاصيل</th><th data-ui39>الحساب</th><th data-ui39>المرجع</th></tr></thead><tbody>
@forelse(array_reverse($history) as $entry)
<tr>@foreach($entry as $cell)<td><bdi>{{ $cell }}</bdi></td>@endforeach</tr>
@empty<tr><td colspan="6">لا توجد حركات بعد.</td></tr>@endforelse
</tbody></table></div></section>
</main></body></html>
