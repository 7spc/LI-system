<section class="panel" id="flow" data-stamp="{{ $stamp }}">
<div class="top21"><div><small data-ui39>مكتب المختبر / الزيارات</small><h2 data-ui39>طابور الطلبات</h2></div><span data-ui39 id="live21" aria-live="polite">تحديث كل ٣٠ ثانية</span></div>
<button data-ui39 type="button" hidden id="reload21">عرض التحديثات</button>
<p data-ui39>نسخة محلية للتطوير · استخدم بيانات وعينات وهمية فقط</p>
<div class="filter21"><input type="search" id="q21" aria-label="البحث السريع" placeholder="رقم الطلب أو التحليل أو الباركود">
<select id="mode21" aria-label="تصفية الطلبات"><option data-ui39 value="">كل الطلبات</option><option data-ui39 value="pending">بانتظار الاستلام</option><option data-ui39 value="urgent">العاجلة</option>@if($desk)<option data-ui39 value="debt">عليها رصيد</option>@endif<option data-ui39 value="done">مستلمة</option></select></div>
@php($verbs=['issue'=>'إصدار','reprint'=>'إعادة طباعة','receive'=>'استلام','reject'=>'رفض','payment'=>'قبض'])
@foreach($flow as $v)
@php($short=substr($v->id,-10))
@php($history21=$ledger->get($v->id,collect()))
<details class="visit21" id="v{{ $v->id }}" @if(session('focus21')===$v->id) open @endif
data-tags="{{ $v->pending?'pending':'done' }} {{ $v->urgent?'urgent':'' }} {{ $desk && $v->due?'debt':'' }}"
data-find="{{ $desk?$v->patient:'' }} {{ $v->id }} {{ implode(' ',array_column($v->items,'title')) }} {{ implode(' ',array_column($v->items,'code')) }} {{ implode(' ',$v->samples->keys()->all()) }}">
<summary><span><bdi>{{ $short }}</bdi><small>{{ $date($v->created_at) }}</small></span>
<strong>{{ implode(' · ',array_column($v->items,'code')) }}</strong>
@if($v->urgent)<em data-ui39>عاجل</em>@endif
<span data-ui39>{{ $v->pending?'بانتظار الاستلام':'مستلم' }}</span>
@if($desk)<b>{{ $v->due?'متبقي '.number_format($v->due).' د.ع':'مسدّد' }}</b>@endif</summary>
<div class="body21">
@if($manager)<a href="{{ $url }}?work=1#order-{{ $v->id }}"><bdi data-ui39>فتح تحاليل هذا الطلب في شاشة النتائج ↗</bdi></a>@endif
@if($desk)
<form action="{{ $url }}" method="post">@csrf
<button name="open_visit" value="{{ $v->id }}"><bdi data-ui39>عرض ملف المريض</bdi> · {{ substr($v->patient,-10) }}</button></form>
<article class="paper21"><h3>{{ $name }} · <bdi data-ui39>كشف حساب محلي</bdi></h3>
<p><bdi data-ui39>ملف</bdi> {{ substr($v->patient,-10) }} · <bdi data-ui39>طلب</bdi> <bdi>{{ $v->id }}</bdi> · {{ $date($v->created_at) }}</p>
@foreach($v->items as $line)
<div>{{ $line['title'] }} <b>{{ number_format($line['price']) }}</b></div>
@endforeach
<p><bdi data-ui39>الإجمالي</bdi> {{ number_format($v->gross) }} · <bdi data-ui39>الخصم</bdi> {{ number_format($v->discount) }} · <bdi data-ui39>الصافي</bdi> {{ number_format($v->gross-$v->discount) }}</p>
@foreach($history21->where('kind','payment') as $pay)
<div>{{ $date($pay->created_at) }} · {{ substr($pay->token,-10) }} <b>+ {{ number_format($pay->amount) }}</b></div>
@endforeach
<strong><bdi data-ui39>المدفوع</bdi> {{ number_format($v->paid) }} · <bdi data-ui39>الباقي</bdi> {{ number_format($v->due) }} <bdi data-ui39>د.ع</bdi></strong></article>
<div class="filter21"><button data-ui39 type="button" data-paper="a4">طباعة A4</button><button data-ui39 type="button" data-paper="thermal">وصل 80 مم</button></div>
@if($v->due)
<form method="post" action="{{ $url }}" class="filter21">@csrf
<input type="hidden" name="intake" value="{{ $v->id }}"><input type="hidden" name="balance" value="{{ $v->due }}">
<input type="hidden" name="token" value="{{ Illuminate\Support\Str::ulid() }}">
<input name="amount" type="number" min="1" max="{{ $v->due }}" required placeholder="قيمة الدفعة بالدينار" aria-label="قيمة الدفعة">
<button data-ui39 name="intake_action" value="payment">تسجيل دفعة</button></form>
@endif
@endif
@if($labels)
<form method="post" action="{{ $url }}">@csrf
<input type="hidden" name="intake" value="{{ $v->id }}"><input type="hidden" name="token" value="{{ Illuminate\Support\Str::ulid() }}">
<fieldset data-scope28><legend data-ui39>تخصيص العينة</legend>
<label data-ui39>نوع العينة حسب إجراء المختبر<select name="specimen" required><option data-ui39 value="">اختر النوع</option>
@foreach(\App\Domain\Lis\ReceivedSamples::TYPES as $type)
<option data-ui39 value="{{ $type }}">{{ $type }}</option>
@endforeach
</select></label>
<p data-ui39>حدّد التحاليل التي تخصّ هذا الباركود فقط</p>
@foreach($v->items as $line)
<label><input type="checkbox" name="assays[]" data-types="{{ implode('|',$specimens[$line['code']]['types'] ?? []) }}" value="{{ $line['code'] }}"> {{ $line['code'] }} · {{ $line['title'] }} <small>{{ implode('، ',$specimens[$line['code']]['types'] ?? []) ?: 'بانتظار ضبط المدير' }}</small></label>
@endforeach
<small aria-live="polite" data-note28></small></fieldset>
<button data-ui39 name="intake_action" value="issue">＋ عينة جديدة وباركود</button></form>
@endif
@foreach($v->samples as $code=>$movements)
@php($state21=$movements->last(fn($m)=>$m->kind!=='reprint')->kind)
@php($scope=json_decode($movements->firstWhere('kind','issue')?->specimen ?? 'null',true))
<section class="sample21">
<strong>{{ $scope ? $scope['type'].' · '.implode(' / ',$scope['assays']) : 'ملصق سابق · يشمل الطلب' }}</strong>
<bdi>{{ $code }}</bdi> · {{ $verbs[$state21] }}
@if($labels && $state21!=='reject')
@if(session('print21')===(string)$code)
<div class="sticker" data-barcode="{{ $code }}"><strong>{{ $scope['type'] ?? 'سابق' }} · {{ $short }}</strong><bdi>{{ $code }}</bdi></div>
<button data-ui39 type="button" data-paper="label">طباعة الملصق</button>
@endif
<form method="post" action="{{ $url }}" class="filter21">@csrf
<input type="hidden" name="intake" value="{{ $v->id }}"><input type="hidden" name="code" value="{{ $code }}">
<input type="hidden" name="token" value="{{ Illuminate\Support\Str::ulid() }}">
@if($state21==='issue')
<input name="scan" inputmode="numeric" pattern="[0-9]{14}" required placeholder="امسح رمز العينة" aria-label="رمز العينة">
<button data-ui39 name="intake_action" value="receive">استلام</button>
<button data-ui39 name="intake_action" value="reject" class="reject21">رفض</button>
@endif
<button data-ui39 name="intake_action" value="reprint" formnovalidate>إعادة طباعة</button></form>
@endif
</section>
@endforeach
<details><summary data-ui39>سجل الحركات والمسؤولين</summary>
<p>{{ $date($v->created_at) }} · فتح الطلب · <bdi>{{ $v->actor }}</bdi></p>
@foreach($history21 as $move)
<p>{{ $date($move->created_at) }} · {{ $verbs[$move->kind] }} {{ $move->code }} · <bdi>{{ $move->actor }}</bdi></p>
@endforeach
</details>
</div></details>
@endforeach
<p id="none21" data-ui39 @if($flow->count()) hidden @endif>ماكو طلبات مطابقة حالياً.</p>
</section>
@if($desk)
<section id="cash" class="panel"><small><span data-ui39>الصندوق</span> · {{ now('Asia/Baghdad')->toDateString() }}</small><h2 data-ui39>تقرير اليوم بالدينار العراقي</h2>
<div class="grid21">@foreach(['إجمالي الطلبات'=>$summary['gross'],'الخصومات'=>$summary['discount'],'صافي الفواتير'=>$summary['gross']-$summary['discount'],'المقبوض اليوم'=>$cash->sum('amount'),'كل الديون القائمة'=>$flow->sum('due')] as $title=>$number)
<div class="metric21"><span data-ui39>{{ $title }}</span><strong>{{ number_format($number) }}</strong></div>
@endforeach</div>
<p data-ui39>المقبوض يشمل تسديدات الطلبات القديمة اليوم.</p>
@foreach($cash as $entry)
<p><a href="#v{{ $entry->intake }}">{{ substr($entry->intake,-10) }}</a> · {{ $date($entry->created_at) }} · {{ number_format($entry->amount) }} <bdi data-ui39>د.ع</bdi></p>
@endforeach
</section>
@endif
