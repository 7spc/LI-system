<section class="panel" id="appointments">
<small data-ui39>تطبيق المريض · بتوقيت بغداد</small><h2 data-ui39>حجوزات التطبيق</h2>
@if($capacity)
<div class="grid21">
@foreach(['الباقة'=>$capacity->plan,'المحجوز هذا الشهر'=>$capacity->used,'السقف الشهري'=>$capacity->quota,'المتبقي'=>max(0,$capacity->quota-$capacity->used)] as $label=>$val)
<div class="metric21">{{ $label }}<strong>{{ $val }}</strong></div>
@endforeach
</div>
<p data-ui39>الحجز المعلّق والمؤكد والحضور تُحتسب من شهر الموعد. الإلغاء والرفض يعيدان المقعد. الزيارات الحضورية خارج الرصيد.</p>
@if($manager)
<details class="past21"><summary data-ui39>موقع المختبر في تطبيق Android</summary>
<p data-ui39>أدخل الإحداثيات العشرية لموقع المختبر العام فقط. تظهر المسافة للمريض على جهازه.</p>
<form method="post" action="{{ $url }}" class="grid21">@csrf
<label data-ui39>خط العرض<input name="latitude" type="number" step="any" min="-90" max="90" required value="{{ $pin->latitude??'' }}"></label>
<label data-ui39>خط الطول<input name="longitude" type="number" step="any" min="-180" max="180" required value="{{ $pin->longitude??'' }}"></label>
<button data-ui39 name="booking_action" value="pin">نشر الموقع</button>
@if($pin)<button data-ui39 name="booking_action" value="unpin" formnovalidate>إزالة الموقع</button>@endif
</form></details>
<details class="past21"><summary data-ui39>＋ نشر مواعيد جديدة</summary>
<form method="post" action="{{ $url }}" class="grid21">@csrf
<label data-ui39>اليوم<input name="date" type="date" min="{{ now('Asia/Baghdad')->toDateString() }}" required></label>
<label data-ui39>أول موعد<input name="hour" type="time" required></label>
<label data-ui39>عدد المواعيد<input name="count" type="number" value="1" min="1" max="32" required></label>
<label data-ui39>الفاصل بالدقائق<select name="step"><option>15</option><option selected>30</option><option>60</option></select></label>
<button data-ui39 name="booking_action" value="publish">نشر في التطبيق</button>
</form></details>
<details class="past21"><summary>المواعيد غير المحجوزة · {{ $calendar->count() }}</summary>
@foreach($calendar as $opening)
<form method="post" action="{{ $url }}" class="filter21">@csrf
<input type="hidden" name="at" value="{{ Illuminate\Support\Carbon::parse($opening->starts)->tz('Asia/Baghdad')->format('Y-m-d H:i') }}">
<bdi>{{ $date($opening->starts) }}</bdi>
<button data-ui39 name="booking_action" value="{{ $opening->closed?'reopen':'close' }}">{{ $opening->closed?'إعادة فتح':'إغلاق' }}</button></form>
@endforeach
</details>
@endif
@else
<p data-ui39>لا توجد باقة مفعّلة مرتبطة بطلب تسجيل إلكتروني لهذا المختبر.</p>
@endif
@forelse($appointments as $b)
<details class="visit25 past21"><summary><bdi>{{ $date($b->starts) }}</bdi> · {{ $b->info['profile']['full_name'] }} · <bdi data-ui39>{{ ['pending'=>'جديد','confirmed'=>'مؤكد','declined'=>'مرفوض','arrived'=>'حضر','cancelled'=>'ملغي'][$b->state] }}</bdi></summary>
<p>{{ implode(' · ',array_column($b->info['tests'],'code')) }} · {{ number_format(array_sum(array_column($b->info['tests'],'price'))) }} د.ع</p>
@if($b->intake)<a data-ui39 href="#v{{ $b->intake }}">فتح الطلب والحساب</a>@endif
@if(in_array($b->state,['pending','confirmed'],true))
<p data-ui39>الهاتف <bdi>{{ $b->info['profile']['mobile'] }}</bdi> · الميلاد <bdi>{{ $b->info['profile']['birth'] }}</bdi></p>
<form method="post" action="{{ $url }}" autocomplete="off">@csrf
<input type="hidden" name="booking" value="{{ $b->id }}">
@if($b->state==='pending' && \Illuminate\Support\Carbon::parse($b->starts)->isFuture())
<button data-ui39 name="booking_action" value="confirm">تأكيد الموعد</button>
@elseif(\App\Domain\Lis\BookingDirectory::canCheckIn($b,now('Asia/Baghdad')))
<label data-ui39>رمز الحضور من تطبيق المريض<input name="pin" inputmode="numeric" pattern="[0-9]{8}" required></label>
<label data-ui39 class="choice21"><input type="checkbox" name="verified" value="yes" required>تحققت من الهوية وموافقة المراجع على ربط ملفه ومعالجة الطلب وإيصال تقريره وفق السياسة.</label>
<button data-ui39 name="booking_action" value="arrive">تسجيل الحضور وفتح الطلب</button>
@else
<p data-ui39>{{ $b->state==='pending'?'انتهى وقت تأكيد الموعد.':'يُسجّل الحضور يوم الموعد بعد التأكيد.' }}</p>
@endif
<button data-ui39 class="reject21" formnovalidate name="booking_action" value="decline">رفض وتحرير الموعد</button>
</form>
@endif
</details>
@empty
<p data-ui39>لا توجد حجوزات حتى الآن.</p>
@endforelse
</section>
