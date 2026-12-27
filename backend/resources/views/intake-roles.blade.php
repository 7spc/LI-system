@if($manager)
<section class="panel" id="roles"><small data-ui39>إدارة الفريق</small><h2 data-ui39>صلاحيات الاستقبال والعينات والنتائج والتدقيق</h2>
<p data-ui39>الاستقبال يفتح الملفات ويُنشئ الطلبات ويسجّل الخصم والدفعات ويطّلع على تقرير الصندوق ويطبع الوصولات. مسؤول العينات يصدر الملصقات ويتابع الاستلام والرفض. المدقّق يطّلع على النتائج المقدمة بكل الأقسام وبيانات المريض في التقارير. تعديل الأسعار والترويسة وإدارة الأدوار للمدير فقط.</p>
@forelse($people as $person)
@php($assignment=$roles->get($person->id))
<form method="post" action="{{ $url }}" class="row edit">
@csrf
<input type="hidden" name="member" value="{{ $person->id }}">
<input type="hidden" name="revision" value="{{ $assignment->revision ?? 0 }}">
<label><bdi>{{ $person->email }}</bdi>
<select name="duty">
@foreach(['hr'=>'مسؤول الموارد البشرية · ملفات الفريق والحضور وإعداد الرواتب','archive'=>'مسؤول الوثائق · الأرشيف المشترك فقط','quality'=>'مسؤول الجودة · الأجهزة والمعايرة وسجل QC فقط','reviewer'=>'تدقيق كل الأقسام واعتماد النتائج وإصدار التقارير','none'=>'بدون صلاحية LIS','desk'=>'موظف استقبال','labels'=>'مسؤول عينات تجريبية'] as $k=>$v)
<option data-ui39 value="{{ $k }}" @selected(($assignment->duty ?? 'none')===$k)>{{ $v }}</option>
@endforeach
@foreach($sections as $sid=>$section)
<option data-section41="{{ $section->title }}" data-active41="{{ $section->enabled?'1':'0' }}" value="result:{{ $sid }}" @selected(($assignment->duty ?? '')==='result:'.$sid) @disabled(!$section->enabled)>إدخال النتائج · {{ $section->title }} {{ $section->enabled?'':'(متوقف)' }}</option>
@endforeach
</select></label><button data-ui39>حفظ الصلاحية</button>
</form>
@empty
<p data-ui39 class="empty">أضف موظفاً من إدارة الفريق. يظهر هنا بعد تفعيل عضويته.</p>
@endforelse
</section>
@endif
