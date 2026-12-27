<section class="panel" id="patients">
<small data-ui39>الاستقبال  /  سجل خاص بالمختبر</small>
<h2 data-ui39>تسجيل المرضى</h2>
<p data-ui39>نسخة محلية قيد المراجعة. لا تستخدم معلومات أشخاص حقيقيين قبل اعتماد بيئة التشغيل.</p>
@if($patient)
<article class="identity-card">
<small>الملف المحفوظ · {{ $name }}</small>
<h3>{{ $patient['full_name'] }}</h3>
<p data-ui39>الميلاد <bdi>{{ $patient['birth'] }}</bdi> · الهاتف <bdi>{{ $patient['mobile'] }}</bdi></p>
<bdi>{{ $patient['id'] }}</bdi>
<a data-ui39 href="{{ $url }}#patients">إخفاء الملف</a>
</article>
@include('intake-new')
@endif
<div class="intake-grid">
<form action="{{ $url }}" method="post" autocomplete="off">
@csrf
<input type="hidden" name="notice" value="2026-12-26.23">
<h3 data-ui39>فتح ملف جديد</h3>
<label data-ui39>اسم المريض الكامل<input name="full_name" required minlength="3" maxlength="120"></label>
<label data-ui39>تاريخ الميلاد<input type="date" name="birth" min="1900-01-01" max="{{ now('Asia/Baghdad')->toDateString() }}" required></label>
<label data-ui39>رقم الموبايل<input name="mobile" type="tel" dir="ltr" placeholder="07XX XXX XXXX" maxlength="18" required></label>
<details><summary data-ui39>شروط الاستخدام</summary>
<p data-ui39>يستخدم الموظف المخوّل حسابه الشخصي لتسجيل المراجع بعد التحقق من هويته وصفة من يمثله. يمنع الاطلاع لغير غرض الاستقبال أو مشاركة الحساب أو نسخ السجل لجهة أخرى. أغلق الملف بعد المراجعة وأبلغ مدير المختبر عن أي خطأ أو وصول غير مصرح به.</p>
<p data-ui39>هذا السجل إداري. يُربط ملفك بطلباتك والفواتير وحركات العينات المحلية. يستطيع مسؤول العينات رؤية رقم الطلب والتحاليل ورموز العينات دون بيانات الهوية أو الحساب. يطّلع المدير والمدقق المخوّل على نتائج الأقسام وبيانات المراجع اللازمة للتقرير. تبقى نسخة مشفرة من التقرير في السجل، وتخضع ملفات PDF والنسخ المطبوعة لحفظ المختبر.</p></details>
<details><summary data-ui39>سياسة الخصوصية · ٢٦ كانون الأول ٢٠٢٦ · إصدار ٢٣</summary>
<p data-ui39><bdi data-ui39>يحتفظ مختبر</bdi> <bdi>{{ $name }}</bdi> بالاسم وتاريخ الميلاد والهاتف لفتح ملفك واسترجاعه والتحقق من هويتك. يمكن لمدير المختبر وموظف الاستقبال المخوّل عرض الملف. لا ترسل هذه الاستمارة بياناتك لتطبيق المريض أو لخدمة بريد.</p>
<p data-ui39>تُخزّن البيانات مشفّرة في قاعدة محلية، مع مفتاح بحث مشتق وتوثيق الحساب والوقت وصفة الموافق وإصدار الإشعار. يسجل النظام فتح الملف. تبقى السجلات حتى حذفها إدارياً وقد تبقى نسخ احتياطية. لا توجد مهلة حذف آلية.</p>
<p data-ui39>يمكنك رفض التسجيل. لن يُفتح ملف جديد عند الرفض. للاستفسار أو طلب الاطلاع أو التصحيح أو الحذف أو سحب الموافقة، راجع إدارة المختبر مباشرة للتحقق من هويتك ومتابعة الطلب.</p></details>
<label data-ui39>من وافق على التسجيل؟<select required name="consent_by"><option data-ui39 value="">اختر صفة الموافق</option><option data-ui39 value="self">المريض</option><option data-ui39 value="guardian">ولي الأمر أو الممثل المخوّل</option></select></label>
<label data-ui39 class="confirm"><input type="checkbox" name="accepted" value="1" required> أقبل شروط الاستخدام وأؤكد أنني عرضت سياسة الخصوصية على المريض أو ممثله وحصلت على موافقته.</label>
<button data-ui39 name="patient_action" value="register">حفظ ملف المريض</button>
</form>
<form action="{{ $url }}" method="post" autocomplete="off">
@csrf
<h3 data-ui39>استرجاع ملف</h3>
<p data-ui39>تحقق من هوية المراجع قبل البحث. لا تظهر قائمة بأسماء المرضى.</p>
<label data-ui39>الاسم الكامل كما سُجّل<input name="full_name" required minlength="3" maxlength="120"></label>
<label data-ui39>رقم الموبايل<input name="mobile" type="tel" dir="ltr" required maxlength="18"></label>
<label data-ui39>تاريخ الميلاد<input type="date" name="birth" required></label>
<button data-ui39 name="patient_action" value="find">بحث في هذا المختبر</button>
</form>
</div>
</section>
