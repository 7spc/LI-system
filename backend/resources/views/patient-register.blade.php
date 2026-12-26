<section class="panel" id="patients">
<small>الاستقبال  /  سجل خاص بالمختبر</small>
<h2>تسجيل المرضى</h2>
<p>نسخة محلية قيد المراجعة. لا تستخدم معلومات أشخاص حقيقيين قبل اعتماد بيئة التشغيل.</p>
@if($patient)
<article class="identity-card">
<small>الملف المحفوظ · {{ $name }}</small>
<h3>{{ $patient['full_name'] }}</h3>
<p>الميلاد <bdi>{{ $patient['birth'] }}</bdi> · الهاتف <bdi>{{ $patient['mobile'] }}</bdi></p>
<bdi>{{ $patient['id'] }}</bdi>
<a href="{{ $url }}#patients">إخفاء الملف</a>
</article>
@include('intake-new')
@endif
<div class="intake-grid">
<form action="{{ $url }}" method="post" autocomplete="off">
@csrf
<input type="hidden" name="notice" value="2026-12-26.23">
<h3>فتح ملف جديد</h3>
<label>اسم المريض الكامل<input name="full_name" required minlength="3" maxlength="120"></label>
<label>تاريخ الميلاد<input type="date" name="birth" min="1900-01-01" max="{{ now('Asia/Baghdad')->toDateString() }}" required></label>
<label>رقم الموبايل<input name="mobile" type="tel" dir="ltr" placeholder="07XX XXX XXXX" maxlength="18" required></label>
<details><summary>شروط الاستخدام</summary>
<p>يستخدم الموظف المخوّل حسابه الشخصي لتسجيل المراجع بعد التحقق من هويته وصفة من يمثله. يمنع الاطلاع لغير غرض الاستقبال أو مشاركة الحساب أو نسخ السجل لجهة أخرى. أغلق الملف بعد المراجعة وأبلغ مدير المختبر عن أي خطأ أو وصول غير مصرح به.</p>
<p>هذا السجل إداري. يُربط ملفك بطلباتك والفواتير وحركات العينات المحلية. يستطيع مسؤول العينات رؤية رقم الطلب والتحاليل ورموز العينات دون بيانات الهوية أو الحساب. يطّلع المدير والمدقق المخوّل على نتائج الأقسام وبيانات المراجع اللازمة للتقرير. تبقى نسخة مشفرة من التقرير في السجل، وتخضع ملفات PDF والنسخ المطبوعة لحفظ المختبر.</p></details>
<details><summary>سياسة الخصوصية · ٢٦ كانون الأول ٢٠٢٦ · إصدار ٢٣</summary>
<p>يحتفظ مختبر {{ $name }} بالاسم وتاريخ الميلاد والهاتف لفتح ملفك واسترجاعه والتحقق من هويتك. يمكن لمدير المختبر وموظف الاستقبال المخوّل عرض الملف. لا ترسل هذه الاستمارة بياناتك لتطبيق المريض أو لخدمة بريد.</p>
<p>تُخزّن البيانات مشفّرة في قاعدة محلية، مع مفتاح بحث مشتق وتوثيق الحساب والوقت وصفة الموافق وإصدار الإشعار. يسجل النظام فتح الملف. تبقى السجلات حتى حذفها إدارياً وقد تبقى نسخ احتياطية. لا توجد مهلة حذف آلية.</p>
<p>يمكنك رفض التسجيل. لن يُفتح ملف جديد عند الرفض. للاستفسار أو طلب الاطلاع أو التصحيح أو الحذف أو سحب الموافقة، راجع إدارة المختبر مباشرة للتحقق من هويتك ومتابعة الطلب.</p></details>
<label>من وافق على التسجيل؟<select required name="consent_by"><option value="">اختر صفة الموافق</option><option value="self">المريض</option><option value="guardian">ولي الأمر أو الممثل المخوّل</option></select></label>
<label class="confirm"><input type="checkbox" name="accepted" value="1" required> أقبل شروط الاستخدام وأؤكد أنني عرضت سياسة الخصوصية على المريض أو ممثله وحصلت على موافقته.</label>
<button name="patient_action" value="register">حفظ ملف المريض</button>
</form>
<form action="{{ $url }}" method="post" autocomplete="off">
@csrf
<h3>استرجاع ملف</h3>
<p>تحقق من هوية المراجع قبل البحث. لا تظهر قائمة بأسماء المرضى.</p>
<label>الاسم الكامل كما سُجّل<input name="full_name" required minlength="3" maxlength="120"></label>
<label>رقم الموبايل<input name="mobile" type="tel" dir="ltr" required maxlength="18"></label>
<label>تاريخ الميلاد<input type="date" name="birth" required></label>
<button name="patient_action" value="find">بحث في هذا المختبر</button>
</form>
</div>
</section>
