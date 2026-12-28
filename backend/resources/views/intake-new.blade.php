@if($open->isNotEmpty())
<form class="compose21" method="post" action="{{ $url }}" autocomplete="off">
@csrf
<input type="hidden" name="patient" value="{{ $patient['id'] }}">
<input type="hidden" name="token" value="{{ Illuminate\Support\Str::ulid() }}">
<h3>طلب جديد · {{ $patient['full_name'] }}</h3>
<div class="grid21">
<label data-ui39>الطبيب المحوّل<input name="doctor" maxlength="100" placeholder="اختياري"></label>
<label data-ui39>الأولوية<select name="urgent"><option data-ui39 value="0">اعتيادي</option><option data-ui39 value="1">عاجل</option></select></label>
<label data-ui39>ملاحظات الاستقبال<input name="notes" maxlength="350"></label>
</div>
<input type="search" placeholder="ابحث باسم التحليل أو رمزه" aria-label="تصفية التحاليل" id="test21">
<div class="grid21">
@foreach($open as $i=>$price)
<label class="choice21"><input type="checkbox" name="tests[{{ $i }}]" value="{{ $price->revision }}" data-iqd="{{ $price->price }}">
<span><strong>{{ $items[$i][0] }}</strong> · {{ $items[$i][1] }}<br>{{ number_format($price->price) }} د.ع</span></label>
@endforeach
</div>
<div class="grid21">
<label data-ui39>الخصم بالدينار<input type="number" min="0" required name="discount" value="0"></label>
<label data-ui39>القبض الآن · صفر للآجل<input type="number" min="0" required name="amount" value="0"></label>
<button data-ui39 type="button" id="full21">دفع كامل</button>
</div>
<label data-ui39 class="choice21"><input type="checkbox" required name="consent" value="23">تحققت من الهوية وموافقة المراجع أو ممثله على ربط الطلب والحساب والعينات والنتائج والتقارير وفق سياسة الخصوصية أدناه.</label>
<div class="total21"><output aria-live="polite"></output><button data-ui39 name="intake_action" value="create">حفظ الطلب والحساب</button></div>
</form>
@else
<p data-ui39>يجب أن يفعّل المدير تحليلاً واحداً على الأقل من الدليل.</p>
@endif
<details class="past21"><summary>سجل الزيارات · {{ $past->count() }}</summary>
@foreach($past as $v)
@php([$doctor,$notes]=json_decode(Illuminate\Support\Facades\Crypt::decryptString($v->memo),true))
<p><a href="#v{{ $v->id }}">{{ $date($v->created_at) }} · {{ implode(' + ',array_column($v->items,'code')) }}</a>
 · المتبقي {{ number_format($v->due) }} د.ع</p>
<p>الطبيب {{ $doctor ?: '—' }} · الملاحظات {{ $notes ?: '—' }}</p>
@endforeach
</details>
