@if($labels)
<section id="samples" class="panel">
<small>تتبّع تجريبي / Code 39</small>
<h2>العينات والملصقات</h2>
<p>ملصق تجريبي واحد لكل طلب. امسح الرمز داخل بطاقة الطلب لتأكيد التطابق. لا تستخدم الملصق على عينات حقيقية.</p>
<label class="search" hidden>البحث برقم الطلب أو الباركود<input type="search" dir="ltr" placeholder="Scan / Search"></label>
<p class="none empty" hidden>لا توجد طلبات مطابقة.</p>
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
<form class="row" method="post" action="{{ $url }}">
@csrf
<input type="hidden" name="label" value="{{ $o->ticket }}">
<input type="hidden" name="revision" value="{{ $events->count() }}">
@if(!$code)
<button name="operation" value="issue">إصدار باركود</button>
@else
@if($current->action==='issue')
<label>مسح الرمز المطابق<input name="scan" dir="ltr" required autocomplete="off" inputmode="numeric" pattern="[0-9]{14}" maxlength="14"></label>
<button name="operation" value="receive">تأكيد الاستلام</button>
<button class="cancel" name="operation" value="reject">رفض العينة</button>
@endif
<button name="operation" value="reprint" formnovalidate>تسجيل إعادة الطباعة</button>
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
@if($manager)
<section class="panel" id="roles"><small>إدارة الفريق</small><h2>صلاحيات الاستقبال والعينات</h2>
<p>الاستقبال يفتح الملفات ويُنشئ الطلبات ويطبع الوصولات. مسؤول العينات يصدر الملصقات ويتابع الاستلام والرفض. تعديل الأسعار وإدارة الأدوار للمدير فقط.</p>
@forelse($people as $person)
@php($assignment=$roles->get($person->id))
<form method="post" action="{{ $url }}" class="row edit">
@csrf
<input type="hidden" name="member" value="{{ $person->id }}">
<input type="hidden" name="revision" value="{{ $assignment->revision ?? 0 }}">
<label><bdi>{{ $person->email }}</bdi>
<select name="duty">
@foreach(['none'=>'بدون صلاحية LIS','desk'=>'موظف استقبال','labels'=>'مسؤول عينات تجريبية'] as $k=>$v)
<option value="{{ $k }}" @selected(($assignment->duty ?? 'none')===$k)>{{ $v }}</option>
@endforeach
</select></label><button>حفظ الصلاحية</button>
</form>
@empty
<p class="empty">أضف موظفاً من إدارة الفريق. يظهر هنا بعد تفعيل عضويته.</p>
@endforelse
</section>
@endif
