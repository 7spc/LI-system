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
@if(session('qcError'))<p role="alert">{{ session('qcError') }}</p>@endif
@if(session('qcSaved'))<p role="status">{{ session('qcSaved') }}</p>@endif
<section class="hero"><div><small>{{ $manager?'مدير المختبر':'مسؤول الجودة' }} / {{ $today }} · بغداد</small>
<h1>إدارة الجودة <bdi>QC</bdi></h1>
<p>سجل داخلي للتطوير المحلي · بيانات تجريبية فقط</p>
<a class="cta" href="#new">＋ تسجيل فحص</a> <a href="#cases">مراجعة الحالات ↓</a></div>
<svg viewBox="0 0 240 200" aria-hidden="true"><g fill="none" stroke="currentColor">
<circle cx="120" cy="100" r="94" opacity=".18"/><circle class="orbit" cx="120" cy="100" r="82" stroke-width="3" stroke-dasharray="2 9"/>
<circle cx="120" cy="100" r="68" opacity=".3"/><path stroke-width="3" d="M120 48 162 64V98Q162 130 120 153Q78 130 78 98V64Z"/>
<path class="tick" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" d="M100 98 115 113 142 83"/></g></svg></section>
<nav><a href="#new">الفحوصات</a><a href="#devices">الأجهزة والمعايرة</a><a href="#cases">الإجراءات التصحيحية</a><a href="#log">السجل</a><button id="print" type="button">طباعة</button></nav>
<div class="stats">
@foreach(['الأجهزة العاملة'=>count($active),'الفحوصات المسجّلة'=>count($checks),'تنبيهات المعايرة'=>count($alerts),'المتابعات المفتوحة'=>count($pending)] as $text=>$value)
<article><small>{{ $text }}</small><strong>{{ $value }}</strong></article>
@endforeach
</div>
<div class="split">
<section id="new"><small>01 / ضبط الجودة</small><h2>تسجيل فحص</h2>
@if($active)
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="check"><input type="hidden" name="token" value="{{ $token() }}">
<label>الجهاز<select name="device" required><option value="">اختر الجهاز</option>
@foreach($active as $key=>$row)
<option value="{{ $key }}">{{ $row['name'] }} · {{ $row['serial'] }} · موعد المعايرة {{ $row['due'] }}</option>
@endforeach
</select></label>
<label>التحليل<select name="assay" required><option value="">اختر التحليل</option>
@foreach($catalog as $test)<option value="{{ $test[0] }}">{{ $test[0] }} · {{ $test[1] }}</option>@endforeach
</select></label>
<label>رقم الدفعة<input required name="lot" maxlength="60" dir="auto"></label>
<label>القراءة والوحدة<input required name="reading" maxlength="120" dir="auto"></label>
<label class="wide">قرار المسؤول · يدوي<select required name="decision"><option value="">حدّد القرار</option><option value="ok">مقبول</option><option value="flag">فتح متابعة تصحيحية</option></select></label>
<label class="wide">ملاحظات دون معلومات مرضى<textarea name="note" maxlength="500"></textarea></label>
<button>حفظ الفحص</button></form>
@else
<p>لا يوجد جهاز عامل. يضيف المدير الجهاز من قسم الأجهزة أو يعيد تشغيل جهاز مسجّل.</p>
@endif
</section>
<section><small>02 / مركز التنبيهات</small><h2>الأسبوع القادم والمتأخرات</h2>
@forelse($alerts as $alert)<a class="alert" href="#devices">{{ $alert }}</a>
@empty<p>لا توجد معايرات متأخرة أو مستحقة خلال سبعة أيام.</p>@endforelse
<hr><a href="#cases">{{ count($pending)-$waiting }} بانتظار إجراء · {{ $waiting }} بانتظار مراجعة المدير</a>
<p>التنبيهات داخل اللوحة فقط. لا تتغيّر حالة الجهاز أو نتائج المرضى تلقائياً.</p></section></div>
<section id="devices"><small>03 / سجل الأجهزة</small><h2>الأجهزة والمعايرة</h2>
@if($manager)
<details><summary>＋ إضافة جهاز</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="device"><input type="hidden" name="token" value="{{ $token() }}">
<label>اسم الجهاز<input name="name" maxlength="80" required></label><label>الرقم التسلسلي<input name="serial" maxlength="60" required></label>
<label>موعد المعايرة<input type="date" name="due" min="{{ $today }}" required></label><button>إضافة الجهاز</button></form></details>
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
<label>الموعد التالي<input type="date" name="due" min="{{ $today }}" required></label><button>تسجيل المعايرة</button>
@else
<input type="hidden" name="active" value="{{ $device['active']?'0':'1' }}"><button class="alt">{{ $device['active']?'إيقاف الجهاز':'إعادة التشغيل' }}</button>
@endif
</form>
@endforeach
</details>
@empty<p>سجل الأجهزة فارغ حالياً.</p>@endforelse
</section>
<section id="cases"><small>04 / المتابعة</small><h2>الإجراءات التصحيحية</h2>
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
@if($case['state']==='open')<button name="kind" value="action">إرسال للمدير</button>
@else<button name="kind" value="close">اعتماد الإغلاق</button><button class="alt" name="kind" value="return">إعادة للمتابعة</button>@endif
</form>
@endif
</article>
@empty<p>لا توجد حالات مفتوحة.</p>@endforelse
</section>
<section id="log"><small>05 / الأثر التدقيقي</small><h2>سجل الجودة</h2>
<input id="filter" type="search" aria-label="بحث بالسجل" placeholder="ابحث بالجهاز أو التحليل أو رقم الدفعة أو الحالة">
<div class="scroll"><table><thead><tr><th>التوقيت</th><th>الحركة</th><th>الجهاز</th><th>التفاصيل</th><th>الحساب</th><th>المرجع</th></tr></thead><tbody>
@forelse(array_reverse($history) as $entry)
<tr>@foreach($entry as $cell)<td><bdi>{{ $cell }}</bdi></td>@endforeach</tr>
@empty<tr><td colspan="6">لا توجد حركات بعد.</td></tr>@endforelse
</tbody></table></div></section>
</main></body></html>
