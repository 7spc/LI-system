<!doctype html><html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>الإشعارات والمهام · {{ $name }}</title>
<link rel="stylesheet" href="/identity/hub.css"><script defer src="/identity/hub.js"></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head><body class="shell38">
@include('shell38',['dashboard38'=>false])
@php($token=fn()=>(string)\Illuminate\Support\Str::ulid())
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span><a href="{{ route('laboratory.workspace',['organization'=>$org]) }}">عودة للمختبر ←</a></header>
<main>
@if(session('hubError'))<p data-event40 data-ui39 role="alert">{{ session('hubError') }}</p>@endif
@if(session('hubSaved'))<p data-event40 data-ui39 role="status">{{ session('hubSaved') }}</p>@endif
<section class="hero"><div><small>{{ $manager?'مساحة المدير':'مساحة الموظف' }} · {{ $today }} بتوقيت بغداد</small>
<h1 data-ui39>الإشعارات والمهام</h1>
<p data-ui39>الرصيد يجمع التنبيهات والمهام المفتوحة المسموحة لحسابك.</p>
<a data-ui39 href="{{ $home }}" id="refresh" data-stamp="{{ $stamp }}">تحديث المركز ↻</a>
@if($manager)<a data-ui39 href="#assign" id="create">＋ مهمة جديدة</a>@endif</div>
<div class="meter"><svg viewBox="0 0 180 180" aria-hidden="true">
<circle cx="90" cy="90" r="84" stroke="#99e9e0" stroke-dasharray="1 7"/>
<circle cx="90" cy="90" r="71" stroke="#ffffff26" stroke-width="8"/>
@if($total)<circle cx="90" cy="90" r="71" stroke="#85eecb" stroke-width="8" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ 100*$open/$total }} 100" transform="rotate(-90 90 90)"/>@endif
</svg><strong>{{ $total }}</strong><small data-ui39>إجمالي المتابعة</small></div></section>
<div class="cards">
@foreach(['alerts'=>['تنبيهات الأقسام',$total-$open],'open'=>['مهام مفتوحة',$open],'late'=>['تجاوزت الموعد',$late],'review'=>['بانتظار الاعتماد',$review]] as $filter=>$card)
<button data-ui39 data-filter="{{ $filter }}" aria-pressed="false">{{ $card[0] }}<strong>{{ $card[1] }}</strong></button>
@endforeach
</div>
<div class="columns"><aside id="alerts"><h2 data-ui39>صندوق التنبيهات</h2>
@forelse($alerts as [$label,$count,$link])
<a class="notice" href="{{ $link }}"><b>{{ $count }}</b><span data-ui39>{{ $label }}</span>↗</a>
@empty<p data-ui39>لا توجد تنبيهات حالياً.</p>@endforelse
<small data-ui39>تتغيّر الأعداد عند معالجة السجلات الأصلية وتحديث المركز.</small></aside>
<section id="tasks"><h2 data-ui39>{{ $manager?'مهام الفريق':'مهامي' }}</h2>
@if($manager)
<details id="assign"><summary data-ui39>إسناد مهمة جديدة</summary>
@if($team->count())
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}">
<label data-ui39>الموظف<select required name="member"><option data-ui39 value="">اختر عضواً نشطاً</option>
@foreach($team as $person)<option value="{{ $person->id }}">{{ $person->email }}</option>@endforeach
</select></label>
<label data-ui39>العنوان<input name="title" required maxlength="100"></label>
<label data-ui39>موعد الإنجاز<input type="date" name="due" min="{{ $today }}" required></label>
<label data-ui39>الأولوية<select name="priority"><option data-ui39 value="normal">عادية</option><option data-ui39 value="urgent">عاجلة</option></select></label>
<label data-ui39 class="full">التفاصيل · دون بيانات مرضى أو رواتب<textarea name="note" required maxlength="400"></textarea></label>
<button data-ui39 name="op" value="assign">إسناد المهمة</button></form>
@else<p data-ui39>فعّل عضوية موظف أولاً.</p>@endif
</details>
@endif
<div class="tools"><input id="search" type="search" placeholder="بحث في المهام" aria-label="بحث في المهام"><select id="mode" aria-label="تصفية المهام">
<option data-ui39 value="all">كل المهام</option><option data-ui39 value="open">المفتوحة</option><option data-ui39 value="late">المتأخرة</option><option data-ui39 value="urgent">العاجلة المفتوحة</option><option data-ui39 value="review">بانتظار الاعتماد</option><option data-ui39 value="done">المكتملة والملغاة</option></select></div>
@foreach($tasks as $id=>$task)
<details id="t{{ $id }}" class="task" data-tags="{{ $task['active']?'open':'done' }} {{ $task['late']?'late':'' }} {{ $task['state']==='submit'?'review':'' }} {{ $task['active'] && $task['priority']==='urgent'?'urgent':'' }}">
<summary><span data-ui39 class="tag">{{ $states[$task['state']] }}</span>
<b>{{ $task['title'] }}</b><small>@if($task['priority']==='urgent')<bdi data-ui39>عاجلة</bdi> · @endif @if($task['late'])<bdi data-ui39>متأخرة</bdi> · @endif {{ $task['due'] }}</small></summary>
@if($manager)<p data-ui39>المكلّف · <bdi>{{ $team->get($task['member'])?->email??'عضوية غير نشطة' }}</bdi></p>@endif
@foreach($task['log'] as [$at,$verb,$note,$user])
<article><b data-ui39>{{ $verb }}</b> <small>{{ $at }} · {{ $user }}</small><p>{{ $note }}</p></article>
@endforeach
@php($ops=$allowed($task))
@if($ops)
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="task" value="{{ $id }}"><input type="hidden" name="rev" value="{{ $task['rev'] }}">
<label data-ui39 class="full">تفاصيل الإنجاز أو سبب القرار<textarea name="note" maxlength="400" @required(!in_array('begin',$ops,true))></textarea></label>
@foreach($ops as $op)<button data-ui39 name="op" value="{{ $op }}" class="{{ $op==='cancel'?'danger':'' }}">{{ $verbs[$op] }}</button>@endforeach
</form>
@endif
</details>
@endforeach
<p data-ui39 id="empty" @if($tasks) hidden @endif>لا توجد مهام مطابقة.</p></section></div>
<footer data-ui39>LI SYSTEM · مساحة محلية للبيانات التجريبية</footer></main></body></html>
