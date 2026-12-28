<section id="desk" class="panel">
<small data-ui39>الاستقبال / زيارة جديدة</small>
<h2 data-ui39>طلب تحاليل</h2>
<form method="post" action="{{ $url }}?training=1" class="newfile">@csrf
<button name="newfile" value="yes" data-ui39>＋ فتح ملف تجريبي جديد</button>
<small data-ui39>رقم تلقائي بدون بيانات شخصية. للزيارة المتكررة اختر الملف السابق.</small></form>
@if($open->isEmpty())
<div class="empty" data-ui39>حتى تبدأ، اطلب من المدير فتح دليل التحاليل وحدّد سعر ومدة تحليل واحد على الأقل وفعّله.</div>
@else
<form method="post" action="{{ $url }}?training=1" id="visit">
@csrf
<input type="hidden" name="ticket" value="{{ \Illuminate\Support\Str::uuid() }}">
<div class="row">
<label data-ui39>المراجع<select name="scenario" required><option value="" data-ui39>اختر ملفاً أو افتح ملفاً جديداً</option>
@foreach($rows as $registered)
@if($registered->scenario>60)
<option value="{{ $registered->scenario }}" @selected(session('selected_demo')==$registered->scenario)>DEMO-{{ $registered->scenario }} · ملف موجود</option>
@endif
@endforeach
@for($i=1;$i<=60;$i++)
<option value="{{ $i }}">{{ $alias($i) }} · DEMO-{{ sprintf('%03d',$i) }} · {{ $rows->contains('scenario',$i)?'ملف موجود':'ملف جديد' }}</option>
@endfor
</select></label>
<label data-ui39>نوع الزيارة<select name="channel"><option value="walk" data-ui39>حضور مباشر</option><option value="referral" data-ui39>إحالة</option></select></label>
<label>الأولوية<select name="urgent"><option value="0">اعتيادي</option><option value="1">عاجل</option></select></label>
</div>
<div class="work">
<div><label data-ui39>اختيار التحاليل<input type="search" id="lookup" placeholder="اسم التحليل أو رمزه" autocomplete="off"></label>
<div class="tiles">
@foreach($open as $id=>$p)
<label class="tile"><input type="checkbox" name="tests[{{ $id }}]" value="{{ $p->revision }}" data-price="{{ $p->price }}" data-code="{{ $items[$id][0] }}">
<bdi>{{ $items[$id][0] }}</bdi><strong>{{ $items[$id][1] }}</strong><small>{{ number_format($p->price) }} د.ع · {{ $p->minutes }} دقيقة</small></label>
@endforeach
</div><p id="no-test" hidden data-ui39>لا يوجد تحليل متاح مطابق.</p></div>
<aside class="quote"><small data-ui39>ملخّص الزيارة</small><h3 id="person" data-ui39>لم تحدد المراجع</h3>
<div id="basket" aria-live="polite"></div>
<hr>المجموع التقديري
<strong id="sum" data-ui39>٠ د.ع</strong>
<button id="save-visit" disabled data-ui39>تسجيل الزيارة وحفظ الطلب</button>
<small data-ui39>الأولوية لا تضيف رسوماً. الحفظ لا يسجّل دفعة مالية.</small></aside>
</div></form>
@endif
</section>
<section class="panel" id="queue">
<small data-ui39>متابعة الزيارات / توقيت بغداد</small>
<h2>طابور الطلبات</h2>
<div class="chips">
@foreach($states as $key=>$title)
<button type="button" data-key="{{ $key }}" aria-pressed="false">{{ $title }} <b>{{ $orders->where('state',$key)->count() }}</b></button>
@endforeach
</div>
<label class="search" hidden data-ui39>بحث برقم الطلب أو الملف أو التحليل<input type="search" placeholder="مثلاً DEMO-003"></label>
<p class="none empty" @if($orders->isNotEmpty()) hidden @endif>لا توجد طلبات مطابقة.</p>
@foreach($orders as $o)
@php($lines=json_decode($o->lines,true,8,JSON_THROW_ON_ERROR))
@php($ref=strtoupper(substr($o->ticket,0,8)))
@php($file=sprintf('DEMO-%03d',$o->scenario))
<details class="order" data-order="{{ $o->ticket }}" data-phase="{{ $o->state }}" data-search="{{ $alias($o->scenario).' '.$file.' '.$o->ticket.' '.implode(' ',array_column($lines,'code')).' '.implode(' ',array_column($lines,'title')) }}">
<summary><bdi class="code">{{ $ref }}</bdi><div class="grow"><strong>{{ $alias($o->scenario) }} · {{ $file }}</strong><small>{{ $date($o->created_at) }}</small></div>
@if($o->urgent)<span class="urgent">عاجل</span>@endif
<span>{{ count($lines) }} تحاليل</span><b>{{ number_format($o->total) }} د.ع</b><span class="pill">{{ $states[$o->state] }}</span></summary>
<article class="slip"><small data-ui39>LI SYSTEM · وصل طلب تجريبي · غير صالح للدفع</small>
<h3>{{ $name }}</h3>
<bdi>{{ $o->ticket }}</bdi>
<p>{{ $alias($o->scenario) }} · {{ $file }} · {{ $date($o->created_at) }} · {{ $o->channel==='walk'?'حضور مباشر':'إحالة' }} · {{ $o->urgent?'عاجل':'اعتيادي' }} · {{ $states[$o->state] }}</p>
@foreach($lines as $line)
<div class="line"><bdi>{{ $line['code'] }}</bdi><span>{{ $line['title'] }}<small>{{ $line['minutes'] }} دقيقة · إصدار {{ $line['version'] }}</small></span><strong>{{ number_format($line['price']) }} د.ع</strong></div>
@endforeach
<h3>المجموع {{ number_format($o->total) }} د.ع</h3>
@if($o->first_at)<small>{{ $o->state==='cancel' && !$o->last_at?'الإلغاء':'الاستلام' }} · {{ $date($o->first_at) }}</small>@endif
@if($o->last_at)<small>{{ $states[$o->state] }} · {{ $date($o->last_at) }}</small>@endif
</article>
<form method="post" action="{{ $url }}?training=1" class="row">
@csrf
<input type="hidden" name="ticket" value="{{ $o->ticket }}">
<input type="hidden" name="stage" value="{{ $o->first_at?2:1 }}">
@if($manager && in_array($o->state,['wait','start'],true))
<button name="action" value="{{ $o->state==='wait'?'start':'done' }}">{{ $o->state==='wait'?'استلام الطلب':'إكمال تجريبي' }}</button>
<button class="cancel" name="action" value="cancel" data-ui39>إلغاء الطلب</button>
@endif
<button type="button" class="print" data-ui39>طباعة الوصل</button>
</form></details>
@endforeach
</section>
