<!doctype html>
<html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>منضدة النتائج | LI System</title>
<link rel="stylesheet" href="/identity/results.css"><script defer src="/identity/results.js"></script>
</head><body>
@php
$states=['ready'=>'جاهز للإدخال','waiting'=>'بانتظار العينة','draft'=>'مسودة','review'=>'قيد المراجعة'];
$when=fn($t)=>Illuminate\Support\Carbon::parse($t)->tz('Asia/Baghdad')->format('Y/m/d · H:i');
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span>
<a href="{{ $manager?$url:route('laboratory.workspace',['organization'=>request()->route('organization')]) }}">عودة للمختبر ←</a></header>
<main>
<section class="hero">
<svg viewBox="0 0 320 190" aria-hidden="true"><g fill="none" stroke="#60edd2">
<circle cx="150" cy="95" r="82"/><circle cx="150" cy="95" r="65" stroke-dasharray="2 6"/>
<path d="M0 98H86L105 76L122 126L151 33L180 156L198 98H320" stroke-width="3"/></g>
<circle cx="198" cy="98" r="6" fill="#87ffe3"/></svg>
<small>مساحة العمل / المختبر</small><h1>إدخال النتائج</h1>
<p>نسخة محلية ببيانات وهمية · لا تصدر تقارير معتمدة</p>
@if($manager)<a href="#departments">إدارة الأقسام والتوزيع ↓</a> <a href="{{ $url }}#roles">صلاحيات الفريق ↗</a>@endif
</section>
@if(session('warning22'))<p class="alert" role="alert">{{ session('warning22') }}</p>@endif
@if(session('saved22'))<p class="success" role="status">{{ session('saved22') }}</p>@endif
<div class="metrics">
@foreach($states as $key=>$title)
<button data-filter="{{ $key }}" aria-pressed="false"><span>{{ $title }}</span><strong>{{ $jobs->where('state',$key)->count() }}</strong></button>
@endforeach
</div>
<section class="panel" id="jobs">
<div class="heading"><h2>قائمة العمل</h2><a href="{{ $home }}">تحديث ↻</a></div>
<div class="tools">
<input type="search" id="query" placeholder="امسح الباركود أو اكتب رقم الطلب أو التحليل" aria-label="بحث">
<select id="section" aria-label="القسم"><option value="">كل الأقسام المتاحة</option>
@foreach($sections as $id=>$department)<option value="{{ $id }}">{{ $department->title }}</option>@endforeach
</select><button type="button" id="reset">مسح الفلاتر</button>
</div>
<p id="count" aria-live="polite"></p>
@foreach($jobs as $key=>$job)
@php($department=$sections->get($job->sid))
@php($locked=$job->state==='review'||!$department->enabled)
<details class="job" data-state="{{ $job->state }}" data-sid="{{ $job->sid }}" data-search="{{ $job->order->id }} {{ $job->code }} {{ $job->samples->implode(' ') }} {{ $department->title }} {{ $job->title }}" @if(session('focus22')===$key) open @endif>
<summary><bdi>{{ $job->code }}</bdi><span>{{ $job->title }}<small>{{ $department->title }}</small></span>
<span><bdi>{{ substr($job->order->id,-10) }}</bdi><small>{{ $when($job->order->created_at) }}</small></span>
@if($job->order->urgent)<em>عاجل</em>@endif
<strong>{{ $department->enabled?$states[$job->state]:'القسم متوقف' }}</strong></summary>
<div class="sheet">
@if($job->samples->isEmpty())
<p>يظهر نموذج الإدخال بعد تسجيل الاستلام في طلب العينة.</p>
@else
<form method="post" action="{{ $home }}" autocomplete="off" class="entry">@csrf
<input type="hidden" name="intake" value="{{ $job->order->id }}">
<input type="hidden" name="assay" value="{{ $job->code }}">
<input type="hidden" name="section" value="{{ $job->sid }}">
<input type="hidden" name="revision" value="{{ $job->last->revision??0 }}">
<p>عينات الطلب المستلمة · <bdi>{{ $job->samples->implode(' / ') }}</bdi></p>
@if($job->last)<p>العينة المرتبطة · <bdi>{{ $job->last->sample }}</bdi></p>@endif
<fieldset @disabled($locked)>
@if(!$locked)
<label>امسح باركود العينة المخصصة لهذا التحليل<input class="scan" dir="ltr" name="scan" required pattern="[0-9]{14}" inputmode="numeric" maxlength="14" data-valid="{{ $job->last->sample??$job->samples->implode(' ') }}"></label>
<output aria-live="polite"></output>
@endif
<div class="rows">
@foreach($job->data['rows'] as $i=>$row)
<div class="fields">
@foreach(['label'=>['المؤشر',70],'value'=>['القيمة',160],'unit'=>['الوحدة',40],'range'=>['المجال المرجعي',100]] as $field=>$meta)
<label>{{ $meta[0] }}<input dir="auto" maxlength="{{ $meta[1] }}" name="rows[{{ $i }}][{{ $field }}]" value="{{ $row[$field]??'' }}" @required($loop->index<2)></label>
@endforeach
@if(!$locked)<button type="button" class="remove" aria-label="حذف السطر">×</button>@endif
</div>
@endforeach
</div>
@if(!$locked)<button type="button" class="add">＋ إضافة مؤشر</button>@endif
<label>ملاحظات داخلية<textarea name="note" maxlength="500">{{ $job->data['note'] }}</textarea></label>
@if(!$locked)
<div class="actions"><button name="op" value="draft">حفظ مسودة</button><button class="primary" name="op" value="review">إرسال للمراجعة ←</button></div>
@endif
</fieldset></form>
@if($job->history->count())
<details class="history"><summary>سجل الإصدارات · {{ $job->history->count() }}</summary>
@foreach($job->history as $version)
<p>نسخة {{ $version->revision }} · {{ $states[$version->stage] }} · {{ $when($version->created_at) }} · الموظف <bdi>{{ $version->actor }}</bdi></p>
@endforeach
</details>
@endif
@endif
</div></details>
@endforeach
<p id="empty" hidden>لا توجد تحاليل مطابقة. جرّب مسح الفلاتر أو راجع توزيع الأقسام.</p>
</section>
@if($manager)
<section class="panel" id="departments"><h2>إدارة الأقسام</h2>
<p>إيقاف القسم يمنع الإدخال ويحفظ الإصدارات. يعود وصول الموظفين المعيّنين عند إعادة التفعيل.</p>
@php($editable=(clone $sections)->put('new',(object)['title'=>'','enabled'=>true,'revision'=>0]))
@foreach($editable as $id=>$dep)
<form method="post" action="{{ $home }}" class="config">@csrf
<input type="hidden" name="op" value="section"><input type="hidden" name="section" value="{{ $id }}"><input type="hidden" name="revision" value="{{ $dep->revision }}">
<input name="title" required maxlength="64" value="{{ $dep->title }}" aria-label="اسم القسم" placeholder="اسم قسم جديد">
<select name="enabled" aria-label="الحالة"><option value="1">نشط</option><option value="0" @selected(!$dep->enabled)>متوقف</option></select>
<button>{{ $id==='new'?'إضافة القسم':'حفظ' }}</button></form>
@endforeach
<h2>توزيع التحاليل</h2><p>يتغير قسم الطلبات الجديدة والتحاليل التي لم يبدأ إدخالها. تبقى المسودات والنتائج المحفوظة في قسمها الأصلي.</p>
@foreach($catalog as $item)
@php([$code,$title]=$item)
<form method="post" action="{{ $home }}" class="config">@csrf
<input type="hidden" name="op" value="route"><input type="hidden" name="assay" value="{{ $code }}"><input type="hidden" name="revision" value="{{ $routes->get($code)->revision??0 }}">
<span><bdi>{{ $code }}</bdi> · {{ $title }}</span>
<select required name="section" aria-label="توزيع {{ $code }}">
@foreach($sections as $sid=>$dep)
<option value="{{ $sid }}" @selected($map[$code]===$sid) @disabled(!$dep->enabled)>{{ $dep->title }} {{ $dep->enabled?'':'· متوقف' }}</option>
@endforeach
</select><button>تحديث</button></form>
@endforeach
</section>
@endif
</main></body></html>
