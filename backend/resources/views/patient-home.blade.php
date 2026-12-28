<!doctype html>
<html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#073d48"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title data-ui39>LI · مواعيدي</title>
<link rel="manifest" href="/identity/patient.webmanifest"><link rel="icon" href="/identity/patient.svg">
<link rel="stylesheet" href="/identity/patient.css"><script defer src="/identity/patient.js"></script>
@include('design39',['surface39'=>'care'])
</head><body>
<header><a href="/" dir="ltr">LI <i>+</i> SYSTEM</a>
@if($profile)<form method="post" action="/patient">@csrf<button data-ui39 class="quiet" name="action" value="logout">تسجيل خروج</button></form>
@else<span data-ui39>تطبيق المريض</span>@endif
</header>
<main>
@if(session('message25'))<p data-ui39 role="status">{{ session('message25') }}</p>@endif
<section class="hero">
<svg viewBox="0 0 200 200" aria-hidden="true"><g fill="none" stroke="#86efde"><circle cx="100" cy="100" r="88"/><circle cx="100" cy="100" r="71" stroke-dasharray="2 7"/><path d="M8 103H58L74 81L88 123L106 46L123 141L139 103H192" stroke-width="4"/></g></svg>
<small data-ui39>LI CARE · العراق</small>
@if($profile)
<h1><bdi data-ui39>هلا</bdi> {{ explode(' ',$profile['full_name'])[0] }}</h1>
<p data-ui39>مواعيدك ونتائجك بمكان واحد</p>
<a href="#visits">{{ $visits->whereIn('state',['pending','confirmed'])->count() }} <bdi data-ui39>موعد مفتوح ←</bdi></a>
@else
<h1 data-ui39>موعدك أقرب</h1><p data-ui39>اختَر مختبرك وتابع زيارتك من هنا.</p>
@endif
</section>
<p data-ui39 class="notice">نسخة محلية للتطوير · استخدم بيانات وهمية فقط</p>
@if(!$profile)
<section class="card">
<div class="tabs"><button data-ui39 type="button" data-tab="login" aria-pressed="true">دخول</button><button data-ui39 type="button" data-tab="signup" aria-pressed="false">حساب جديد</button></div>
@foreach(['login','signup'] as $mode)
<form method="post" id="{{ $mode }}" action="/patient" @if($mode==='signup') hidden @endif>@csrf
@if($mode==='signup')
<label data-ui39>الاسم الكامل<input name="name" autocomplete="name" required minlength="3" maxlength="100"></label>
<label data-ui39>تاريخ الميلاد<input type="date" name="birth" max="{{ now('Asia/Baghdad')->toDateString() }}" required></label>
@endif
<label data-ui39>رقم الموبايل العراقي<input name="phone" type="tel" autocomplete="tel" maxlength="18" dir="ltr" placeholder="07XXXXXXXXX" required></label>
<label data-ui39>كلمة المرور<input type="password" name="password" minlength="10" maxlength="64" placeholder="10 أحرف على الأقل" autocomplete="{{ $mode==='signup'?'new-password':'current-password' }}" required></label>
@if($mode==='signup')
<details><summary data-ui39>شروط الاستخدام والخصوصية</summary>
<p data-ui39>للتجربة فقط. يُحفظ الاسم والميلاد والهاتف مشفّرة محلياً. عند الحجز تُشارك مع المختبر المختار والتحاليل المطلوبة. لا يثبت رقم الهاتف الهوية. لا تشارك رمز الحضور إلا مع الاستقبال عند زيارتك. لا يفتح الحساب سجلات سابقة.</p>
<p data-ui39>بعد التحقق من الهوية يمكن ربط الملف بالطلب وإتاحة تقريره بعد الإصدار إذا سمحت الباقة. تبقى البيانات بعد الإلغاء ولا تُحذف تلقائياً. راجع الإدارة لطلب التصحيح أو الحذف.</p></details>
<label data-ui39 class="check"><input type="checkbox" name="agree" value="1" required>أوافق على الشروط وسياسة الخصوصية</label>
@endif
<button data-ui39 name="action" value="{{ $mode }}">{{ $mode==='signup'?'إنشاء حساب':'دخول لحسابي' }}</button>
</form>
@endforeach
</section>
@else
<section id="discover"><h2 data-ui39>اختَر مختبرك</h2>
<div class="filters">
<input type="search" id="find" aria-label="بحث" placeholder="اسم المختبر أو التحليل أو المنطقة">
<select id="province" aria-label="المحافظة"><option data-ui39 value="">كل المحافظات</option>
@foreach($labs->pluck('province')->unique()->sort() as $province)<option>{{ $province }}</option>@endforeach
</select><select id="district" aria-label="القضاء"><option data-ui39 value="">كل الأقضية</option></select></div>
<small data-ui39>الترتيب حسب أولوية الباقة · التوقيت محلي لبغداد</small>
<p data-ui39 id="nothing" hidden>ماكو مختبر مطابق. جرّب تغيير المنطقة.</p>
@foreach($labs as $org=>$lab)
@php($menu=$prices->get($org,collect()))
<details class="card lab" data-region="{{ $lab->province }}" data-district="{{ $lab->district }}">
<summary><span class="symbol">✚</span><span><b>{{ $lab->title }}</b><small>{{ $lab->province }} · {{ $lab->district }}</small></span><em>{{ $lab->plan }}</em></summary>
@if($menu->count() && !empty($slots[$org]))
<form method="post" action="/patient" class="reserve">@csrf
<input type="hidden" name="org" value="{{ $org }}"><input type="hidden" name="token" value="{{ Illuminate\Support\Str::ulid() }}">
<small data-ui39>اختر من تحليل واحد إلى 12 تحليلاً لكل حجز.</small>
<label data-ui39>الموعد المتاح<select name="time" required><option data-ui39 value="">اختَر اليوم والوقت</option>
@foreach($slots[$org] as $at)<option value="{{ $at }}">{{ $at }}</option>@endforeach
</select></label>
<h3 data-ui39>التحاليل المطلوبة</h3>
@foreach($menu as $p)
<label class="choice"><input type="checkbox" name="tests[{{ $p->item }}]" value="{{ $p->revision }}" data-price="{{ $p->price }}">
<span><bdi>{{ ($p->code??$items[$p->item][0]) }}</bdi><small>{{ ($p->title??$items[$p->item][1]) }}</small></span><strong>{{ number_format($p->price) }} <bdi data-ui39>د.ع</bdi></strong></label>
@endforeach
<output aria-live="polite">المجموع 0 د.ع</output>
<label data-ui39 class="check"><input name="consent" type="checkbox" required value="1">أوافق على مشاركة بياناتي مع المختبر لهذا الحجز وربط الطلب بالتقرير.</label>
<p data-ui39>{{ $lab->delivery?'تتيح الباقة وصول التقرير بعد إصداره.':'استلام التقرير من المختبر فقط.' }}</p>
<button data-ui39 name="action" value="book">إرسال طلب الحجز</button>
</form>
@else
<p data-ui39>لا توجد مواعيد متاحة حالياً.</p>
@endif
</details>
@endforeach
</section>
<section id="visits"><h2 data-ui39>مواعيدي ونتائجي</h2>
@php($titles=['pending'=>'بانتظار التأكيد','confirmed'=>'موعد مؤكد','arrived'=>'فُتح طلبك','cancelled'=>'أُلغي الحجز','declined'=>'اعتذر المختبر'])
@forelse($visits as $v)
@php($step=$progress->get($v->id))
<article class="card">
<em data-ui39>{{ $step?->ready?'التقرير جاهز':($step?->received?'استُلمت العينة':$titles[$v->state]) }}</em>
<h3>{{ $v->data['lab'] }}</h3><bdi>{{ Illuminate\Support\Carbon::parse($v->starts)->tz('Asia/Baghdad')->format('Y/m/d · H:i') }}</bdi>
<p>{{ implode(' · ',array_column($v->data['tests'],'code')) }} · {{ number_format(array_sum(array_column($v->data['tests'],'price'))) }} <bdi data-ui39>د.ع</bdi></p>
@if($v->state==='confirmed')<details><summary data-ui39>رمز الحضور السري</summary><strong class="pin">{{ $v->data['pin'] }}</strong></details>@endif
@if($step?->report || (in_array($v->state,['pending','confirmed'],true) && now()->lt(Illuminate\Support\Carbon::parse($v->starts))))
<form method="post" action="/patient">@csrf<input type="hidden" name="booking" value="{{ $v->id }}">
@if($step?->report)<button data-ui39 name="action" value="report">فتح التقرير وطباعته</button>@else<button data-ui39 name="action" class="cancel" value="cancel">إلغاء الحجز</button>@endif
</form>
@elseif($step?->ready)<p data-ui39>راجع المختبر لاستلام تقريرك.</p>@endif
</article>
@empty
<p data-ui39 class="card">بعدك ما حجزت. اختَر مختبراً من القائمة حتى يظهر موعدك هنا.</p>
@endforelse
</section>
<section id="updates"><h2 data-ui39>الإشعارات</h2><small data-ui39>آخر حالة لكل حجز · تحديث داخل التطبيق</small>
@forelse($visits->sortByDesc('updated_at') as $v)
<p class="line">{{ $v->data['lab'] }} · <bdi data-ui39>{{ $progress->get($v->id)?->ready?'تقريرك جاهز':($progress->get($v->id)?->received?'تم استلام عينتك':$titles[$v->state]) }}</bdi></p>
@empty<p data-ui39>ماكو إشعارات بعد.</p>@endforelse
</section>
<nav><a data-ui39 href="#discover">المختبرات</a><a data-ui39 href="#visits">مواعيدي</a><a data-ui39 href="#updates">الإشعارات</a></nav>
@endif
</main></body></html>
