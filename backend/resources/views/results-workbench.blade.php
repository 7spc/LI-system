<!doctype html>
<html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title data-ui39>منضدة النتائج | LI System</title>
<link rel="stylesheet" href="/identity/results.css"><script defer src="/identity/results.js"></script>
<link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head><body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$states=['ready'=>'جاهز للإدخال','waiting'=>'بانتظار العينة','draft'=>'مسودة','review'=>'قيد المراجعة','returned'=>'للتصحيح','approved'=>'معتمد داخلياً'];
$when=fn($t)=>Illuminate\Support\Carbon::parse($t)->tz('Asia/Baghdad')->format('Y/m/d · H:i');
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span>
<a href="{{ $manager?$url:route('laboratory.workspace',['organization'=>request()->route('organization')]) }}">عودة للمختبر ←</a></header>
<main>
<div class="dash26"><a data-ui39 href="#jobs">العمل اليومي</a>@if($reviewer)<a href="#reports">تقارير مكتملة · {{ $reports->count() }}</a>@endif<button data-ui39 type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
<section class="hero">
<svg viewBox="0 0 320 190" aria-hidden="true"><g fill="none" stroke="#60edd2">
<circle cx="150" cy="95" r="82"/><circle cx="150" cy="95" r="65" stroke-dasharray="2 6"/>
<path d="M0 98H86L105 76L122 126L151 33L180 156L198 98H320" stroke-width="3"/></g>
<circle cx="198" cy="98" r="6" fill="#87ffe3"/></svg>
<small data-ui39>مساحة العمل / المختبر</small><h1 data-ui39>النتائج والتدقيق</h1>
<p data-ui39>نسخة محلية ببيانات وهمية · الاعتماد للتجربة الداخلية فقط</p>
@if($reviewer)<a data-ui39 href="#reports">التقارير ↓</a>@endif
@if($manager)<a data-ui39 href="#brand">تصميم التقرير ↓</a><a data-ui39 href="#departments">إدارة الأقسام والتوزيع ↓</a> <a data-ui39 href="{{ $url }}#roles">صلاحيات الفريق ↗</a>@endif
</section>
@if(session('warning22'))<p class="alert" data-event40 data-ui39 role="alert">{{ session('warning22') }}</p>@endif
@if(session('saved22'))<p class="success" data-event40 data-ui39 role="status">{{ session('saved22') }}</p>@endif
<div class="metrics">
@foreach($states as $key=>$title)
<button data-filter="{{ $key }}" aria-pressed="false"><span data-ui39>{{ $title }}</span><strong>{{ $jobs->where('state',$key)->count() }}</strong></button>
@endforeach
</div>
<section class="panel" id="jobs">
<div class="heading"><h2 data-ui39>قائمة العمل</h2><a data-ui39 href="{{ $home }}">تحديث ↻</a></div>
<div class="tools">
<input type="search" id="query" placeholder="امسح الباركود أو اكتب رقم الطلب أو التحليل" aria-label="بحث">
<select id="section" aria-label="القسم"><option data-ui39 value="">كل الأقسام المتاحة</option>
@foreach($sections as $id=>$department)<option value="{{ $id }}">{{ $department->title }}</option>@endforeach
</select><button data-ui39 type="button" id="reset">مسح الفلاتر</button>
</div>
<p id="count" aria-live="polite"></p>
@foreach($jobs as $key=>$job)
@php($department=$sections->get($job->sid))
@php($locked=in_array($job->state,['review','approved'],true)||!$department->enabled)
<details class="job" data-state="{{ $job->state }}" data-sid="{{ $job->sid }}" data-search="{{ $job->order->id }} {{ $job->code }} {{ $job->samples->implode(' ') }} {{ $department->title }} {{ $job->title }}" @if(session('focus22')===$key) open @endif>
<summary><bdi>{{ $job->code }}</bdi><span>{{ $job->title }}<small>{{ $department->title }}</small></span>
<span><bdi>{{ substr($job->order->id,-10) }}</bdi><small>{{ $when($job->order->created_at) }}</small></span>
@if($job->order->urgent)<em data-ui39>عاجل</em>@endif
<strong data-ui39>{{ $department->enabled?$states[$job->state]:'القسم متوقف' }}</strong></summary>
<div class="sheet">
@if($job->samples->isEmpty())
<p data-ui39>يظهر نموذج الإدخال بعد تسجيل الاستلام في طلب العينة.</p>
@else
<form method="post" action="{{ $home }}" autocomplete="off" class="entry">@csrf
<input type="hidden" name="intake" value="{{ $job->order->id }}">
<input type="hidden" name="assay" value="{{ $job->code }}">
<input type="hidden" name="section" value="{{ $job->sid }}">
<input type="hidden" name="revision" value="{{ $job->last->revision??0 }}">
<p data-ui39>عينات الطلب المستلمة · <bdi>{{ $job->samples->implode(' / ') }}</bdi></p>
@if($job->last)<p data-ui39>العينة المرتبطة · <bdi>{{ $job->last->sample }}</bdi></p>@endif
<fieldset @disabled($locked)>
@if(!$locked)
<label data-ui39>امسح باركود العينة المخصصة لهذا التحليل<input class="scan" dir="ltr" name="scan" required pattern="[0-9]{14}" inputmode="numeric" maxlength="14" data-valid="{{ $job->last->sample??$job->samples->implode(' ') }}"></label>
<output aria-live="polite"></output>
@endif
@php($compound=!empty($job->data['panel']))
@if($compound)
<input type="hidden" name="compound" value="1">
<p>تحليل مركّب · {{ count($job->data['panel']) }} مؤشرات · أدخل قيمة كل مؤشر حسب الترتيب</p>
@elseif(empty($job->config['panel']) && !empty($job->config['bands']))
<fieldset><legend data-ui39>دليل المختبر الحالي · راجع الفئة قبل إدخال المجال</legend>
@foreach($job->config['bands'] as $band)
<p>{{ ['all'=>'الجميع','m'=>'ذكر','f'=>'أنثى'][$band['sex']] }} · {{ $band['min'] }} إلى {{ $band['max'] }} سنة · <bdi>{{ $band['value'] }} {{ $job->config['unit'] }}</bdi></p>
@endforeach
</fieldset>
@endif
<div class="rows">
@foreach($job->data['rows'] as $i=>$row)
<div class="fields">
@foreach(['label'=>['المؤشر',70],'value'=>['القيمة',160],'unit'=>['الوحدة',40],'range'=>['المجال المرجعي',100]] as $field=>$meta)
<label>{{ $meta[0] }}<input dir="auto" maxlength="{{ $meta[1] }}" name="rows[{{ $i }}][{{ $field }}]" @readonly($compound && $field!=='value') value="{{ $row[$field]??'' }}" @required($loop->index<2)></label>
@endforeach
@if(!$locked && !$compound)<button type="button" class="remove" aria-label="حذف السطر">×</button>@endif
</div>
@endforeach
</div>
@if(!$locked && !$compound)<button data-ui39 type="button" class="add">＋ إضافة مؤشر</button>@endif
<label data-ui39>ملاحظات داخلية<textarea name="note" maxlength="500">{{ $job->data['note'] }}</textarea></label>
@if(!$locked)
<div class="actions"><button data-ui39 name="op" value="draft">حفظ مسودة</button><button data-ui39 class="primary" name="op" value="review">إرسال للمراجعة ←</button></div>
@endif
</fieldset></form>
@if($job->state==='returned' && $job->last->reason)
<p class="alert">سبب الإرجاع · {{ Illuminate\Support\Facades\Crypt::decryptString($job->last->reason) }}</p>
@endif
@if($reviewer && $job->state==='review' && $department->enabled)
@if($actor===$job->last->actor)
<p data-ui39>بانتظار مدقّق آخر. لا يمكن اعتماد إدخالك بنفسك.</p>
@else
<form method="post" action="{{ $home }}" class="decision">@csrf
<input type="hidden" name="assay" value="{{ $job->code }}"><input type="hidden" name="intake" value="{{ $job->order->id }}">
<input type="hidden" name="revision" value="{{ $job->last->revision }}">
<label data-ui39>ملاحظة المدقّق · مطلوبة عند الإرجاع<textarea name="reason" maxlength="500"></textarea></label>
<div class="actions"><button data-ui39 name="op" value="return">إرجاع للتصحيح</button><button data-ui39 name="op" value="approve" class="primary">اعتماد النتيجة</button></div>
</form>
@endif
@endif
@if($job->history->count())
<details class="history"><summary>سجل الإصدارات · {{ $job->history->count() }}</summary>
@foreach($job->history as $version)
<p>نسخة {{ $version->revision }} · {{ $states[$version->stage] }} · {{ $when($version->created_at) }} · الموظف <bdi>{{ $version->actor }}</bdi></p>
@if($version->reason)<p>{{ Illuminate\Support\Facades\Crypt::decryptString($version->reason) }}</p>@endif
@if($version->revision!=$job->last->revision)
<details><summary>عرض قيم النسخة {{ $version->revision }}</summary>
@foreach(json_decode(Illuminate\Support\Facades\Crypt::decryptString($version->payload),true)['rows'] as $old)
<p>{{ $old['label'] }} · {{ $old['value'] }} {{ $old['unit']??'' }} · {{ $old['range']??'' }}</p>
@endforeach
</details>
@endif
@endforeach
</details>
@endif
@endif
</div></details>
@endforeach
<p data-ui39 id="empty" hidden>لا توجد تحاليل مطابقة. جرّب مسح الفلاتر أو راجع توزيع الأقسام.</p>
</section>
@if($manager)
<section class="panel" id="departments"><h2 data-ui39>إدارة الأقسام</h2>
<p data-ui39>إيقاف القسم يمنع الإدخال ويحفظ الإصدارات. يعود وصول الموظفين المعيّنين عند إعادة التفعيل.</p>
@php($editable=(clone $sections)->put('new',(object)['title'=>'','enabled'=>true,'revision'=>0]))
@foreach($editable as $id=>$dep)
<form method="post" action="{{ $home }}" class="config">@csrf
<input type="hidden" name="op" value="section"><input type="hidden" name="section" value="{{ $id }}"><input type="hidden" name="revision" value="{{ $dep->revision }}">
<input name="title" required maxlength="64" value="{{ $dep->title }}" aria-label="اسم القسم" placeholder="اسم قسم جديد">
<select name="enabled" aria-label="الحالة"><option data-ui39 value="1">نشط</option><option value="0" @selected(!$dep->enabled)>متوقف</option></select>
<button>{{ $id==='new'?'إضافة القسم':'حفظ' }}</button></form>
@endforeach
<h2 data-ui39>توزيع التحاليل</h2><p data-ui39>يتغير قسم الطلبات الجديدة والتحاليل التي لم يبدأ إدخالها. تبقى المسودات والنتائج المحفوظة في قسمها الأصلي.</p>
@foreach($catalog as $item)
@php([$code,$title]=$item)
<form method="post" action="{{ $home }}" class="config">@csrf
<input type="hidden" name="op" value="route"><input type="hidden" name="assay" value="{{ $code }}"><input type="hidden" name="revision" value="{{ $routes->get($code)->revision??0 }}">
<span><bdi>{{ $code }}</bdi> · {{ $title }}</span>
<select required name="section" aria-label="توزيع {{ $code }}">
@foreach($sections as $sid=>$dep)
<option value="{{ $sid }}" @selected($map[$code]===$sid) @disabled(!$dep->enabled)>{{ $dep->title }} {{ $dep->enabled?'':'· متوقف' }}</option>
@endforeach
</select><button data-ui39>تحديث</button></form>
@endforeach
</section>
@endif
@if($reviewer)
<section class="panel" id="reports"><h2 data-ui39>تقارير الطلبات المكتملة</h2>
<p data-ui39>تظهر الطلبات بعد اعتماد كل نتائجها. يثبّت الإصدار الأول هوية المختبر والنتائج.</p>
@forelse($reports as $id=>$serial)
<form method="post" action="{{ $home }}" class="config" target="_blank">@csrf
<input type="hidden" name="intake" value="{{ $id }}">
<span data-ui39>طلب <bdi>{{ substr($id,-10) }}</bdi> · {{ $serial?'صدر برقم '.substr($serial,-10):'جاهز للإصدار' }}</span>
<button name="op" value="issue">{{ $serial?'عرض وطباعة':'إصدار وفتح التقرير' }} ↗</button>
</form>
@empty
<p data-ui39>لا توجد طلبات مكتملة الاعتماد.</p>
@endforelse
</section>
@endif
@if($manager)
<section class="panel" id="brand"><h2 data-ui39>هوية التقرير</h2>
<form method="post" action="{{ $home }}" id="designer">@csrf
<input type="hidden" name="op" value="brand"><input type="hidden" name="revision" value="{{ $style->revision??0 }}">
<input type="hidden" name="logo" value="{{ $brand['logo'] }}">
<div class="brandpreview {{ $brand['theme'] }}"><img alt="الشعار" @if($brand['logo']) src="data:image/jpeg;base64,{{ $brand['logo'] }}" @else hidden @endif>
<div><b data-bind="headline">{{ $brand['headline'] }}</b><small data-bind="sub">{{ $brand['sub'] }}</small><small data-bind="contact">{{ $brand['contact'] }}</small></div>
<p data-bind="footer">{{ $brand['footer'] }}</p></div>
<label data-ui39>شعار المختبر · PNG أو JPEG<input id="logoFile" type="file" accept="image/jpeg,image/png"></label>
<button data-ui39 type="button" id="clearLogo">إزالة الشعار</button>
@foreach(['headline'=>['اسم المختبر في الترويسة',80],'sub'=>['السطر التعريفي',110],'contact'=>['العنوان والتواصل',120],'footer'=>['تذييل التقرير',160]] as $k=>$spec)
<label>{{ $spec[0] }}<input name="{{ $k }}" maxlength="{{ $spec[1] }}" value="{{ $brand[$k] }}" @required($k==='headline')></label>
@endforeach
<label data-ui39>اللون<select name="theme">@foreach(['jade'=>'زمردي','navy'=>'أزرق داكن','plum'=>'بنفسجي'] as $k=>$title)
<option value="{{ $k }}" @selected($brand['theme']===$k)>{{ $title }}</option>
@endforeach</select></label>
<button data-ui39 class="primary">حفظ هوية التقرير</button>
</form></section>
@endif
</main></body></html>
