@if($labels)
<section id="samples" class="panel">
<small data-ui39>تتبّع تجريبي / Code 39</small>
<h2 data-ui39>العينات والملصقات</h2>
<p data-ui39>ملصق تجريبي واحد لكل طلب. امسح الرمز داخل بطاقة الطلب لتأكيد التطابق. لا تستخدم الملصق على عينات حقيقية.</p>
<label class="search" hidden data-ui39>البحث برقم الطلب أو الباركود<input type="search" dir="ltr" placeholder="Scan / Search"></label>
<p class="none empty" hidden data-ui39>لا توجد طلبات مطابقة.</p>
@php($titles=['issue'=>'صدر الملصق','receive'=>'تم الاستلام','reject'=>'مرفوضة','reprint'=>'إعادة طباعة'])
@foreach($orders as $o)
@php($events=$logs->get($o->ticket,collect()))
@php($current=$events->first(fn($e)=>$e->action!=='reprint'))
@php($code=$current->barcode ?? '')
@php($printable=$code && session('label_print')===$code)
<details class="spec" data-search="{{ $o->ticket.' '.$code }}" @if($printable) open @endif>
<summary><bdi class="code">{{ strtoupper(substr($o->ticket,0,8)) }}</bdi>
<span class="grow">طلب تجريبي · {{ $states[$o->state] }}<small>{{ $date($o->created_at) }}</small></span>
<span class="pill">{{ $current?$titles[$current->action]:'بدون ملصق' }}</span></summary>
<bdi class="ticket">{{ $o->ticket }}</bdi>
@if($code)
<div class="sticker" data-barcode="{{ $code }}"><b>تجربة فقط · {{ strtoupper(substr($o->ticket,0,8)) }}</b><bdi>{{ $code }}</bdi></div>
@endif
@if(!in_array($o->state,['done','cancel']) && ($current->action ?? '')!=='reject')
<form class="row" method="post" action="{{ $url }}?training=1">
@csrf
<input type="hidden" name="label" value="{{ $o->ticket }}">
<input type="hidden" name="revision" value="{{ $events->count() }}">
@if(!$code)
<button name="operation" value="issue" data-ui39>إصدار باركود</button>
@else
@if($current->action==='issue')
<label data-ui39>مسح الرمز المطابق<input name="scan" dir="ltr" required autocomplete="off" inputmode="numeric" pattern="[0-9]{14}" maxlength="14"></label>
<button name="operation" value="receive" data-ui39>تأكيد الاستلام</button>
<button class="cancel" name="operation" value="reject" data-ui39>رفض العينة</button>
@endif
<button name="operation" value="reprint" formnovalidate data-ui39>تسجيل إعادة الطباعة</button>
@if($printable)<button type="button" class="labelprint">طباعة الملصق</button>@endif
@endif
</form>
@endif
@foreach($events as $event)
<p class="trace">{{ $titles[$event->action] }} · <bdi>{{ $date($event->created_at) }}</bdi></p>
@endforeach
</details>
@endforeach
</section>
@endif
