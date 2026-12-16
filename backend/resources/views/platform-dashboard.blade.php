<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>LI-System | إدارة المنصة</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<script src="/identity/dashboard-sessions.js" defer></script>
</head>
<body>
<a class="skip" href="#main">تخطّ إلى المحتوى</a>
<div class="layout">
<aside class="sidebar"><h2 dir="ltr">LI-System</h2><p>إدارة المنصة</p>
<nav aria-label="أقسام الإدارة">
<a href="#overview">نظرة عامة</a><a href="#organizations">المؤسسات</a><a href="#approvals">طلبات التسجيل</a><a href="#plans">الباقات والرانكات</a><a href="#usage">الاستهلاك والتوصيات</a><a href="#geography">المحافظات</a><a href="#audit">التدقيق والأمان</a>
</nav>
<section aria-labelledby="session-heading">
<h2 id="session-heading">الحساب الحالي</h2>
<p><bdi class="text-break">{{ request()->user()->email }}</bdi></p>
<a href="/platform/invitations/renew">تجديد دعوة مدير مختبر</a>
<form method="post" action="/platform/sign-out">
@csrf
<button class="btn btn-outline-light" type="submit">تسجيل الخروج</button>
</form>
<details class="mt-3">
<summary>تسجيل الخروج من كل الأجهزة</summary>
<p class="mt-2">ينهي كل جلسات حسابك، ومنها هذه الجلسة. الدعوات المعلّقة الصادرة منك تحتاج إلى تجديد.</p>
<form id="revoke-sessions" method="post" action="/api/v1/auth/sessions/revoke-all">
@csrf
<label class="form-label" for="session-password">أكّد كلمة مرور حسابك</label>
<input class="form-control mb-2" id="session-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
<button class="btn btn-outline-light" type="submit" disabled>إنهاء كل جلساتي</button>
</form>
<p role="status" aria-live="polite" id="session-result"></p>
<noscript>فعّل JavaScript لإنهاء كل الجلسات من هنا.</noscript>
</details>
</section>
</aside>
<main id="main" class="content">
<header class="pagehead"><div><p class="eyebrow">لوحة الإدارة المركزية</p><h1>نظرة عامة</h1></div><span class="stage">نسخة تطويرية</span></header>
@if (\App\Domain\Registration\ReviewQueue::enabled())
<p class="notice" role="status">تجربة داخلية ببيانات وهمية. راجع طلبات المختبرات المؤكّدة من <a href="#approvals">قسم الطلبات</a>. مؤشرات المنصة غير متصلة.</p>
@else
<p class="notice" role="status">تتوفر إدارة الجلسات وتجديد دعوات مديري المختبرات. مؤشرات المنصة وقائمة طلبات التسجيل قيد التطوير.</p>
@endif
<section id="overview" aria-labelledby="overview-title"><h2 id="overview-title">مؤشرات المنصة</h2><div class="metrics">
@foreach (['المختبرات النشطة','الاشتراكات الفعالة','طلبات الموافقة','الإيرادات'] as $metric)
<article class="panel"><h3>{{ $metric }}</h3><p class="metric">—</p><small>غير متصل بعد</small></article>
@endforeach
</div></section>
<section id="organizations" class="panel"><h2>المؤسسات والأنظمة</h2><p>المختبرات والصيدليات والأطباء، وحالة كل نظام وحساباته الإدارية.</p><p class="muted">دليل المؤسسات غير متاح بعد.</p></section>
<section id="approvals" class="panel" aria-labelledby="approvals-title">
<h2 id="approvals-title">طلبات التسجيل والموافقات</h2>
@if (\App\Domain\Registration\ReviewQueue::enabled())
<p><a href="/platform/laboratory-applications">عرض طلبات المختبرات المؤكّدة</a></p>
@else
<p class="muted">قائمة الطلبات قيد التطوير.</p>
@endif
<ol>
<li><strong>بانتظار المراجعة:</strong> راجع تأكيد البريد وإجازة المختبر وصفة مقدّم الطلب.</li>
<li><strong>مقبول بانتظار التفعيل:</strong> عند الموافقة، اختر الباقة ومدة الاشتراك الشهرية أو السنوية.</li>
<li><strong>نشط:</strong> تبدأ مدة الاشتراك عند تفعيل وصول المدير إلى المختبر بعد استيفاء متطلبات الحساب والتحقق بخطوتين.</li>
</ol>
<p>عند الرفض، يُسجّل سبب القرار. لكل مختبر إضافي طلب واشتراك مستقلان.</p>
</section>
<section id="plans" class="panel"><h2>الباقات والرانكات</h2><p>ترتيب تجاري مقترح للمختبرات، وليس تصنيفاً للجودة الطبية.</p>
<div class="ranks">
@foreach (['Diamond'=>'الماسي','Platinum'=>'البلاتيني','Gold'=>'الذهبي','Silver'=>'الفضي','Bronze'=>'البرونزي'] as $rank => $label)
<article class="rank"><strong dir="ltr">{{ $rank }}</strong><span>{{ $label }}</span><small>الحدود والأسعار غير معتمدة</small></article>
@endforeach
</div><p class="muted">إدارة الأسعار والسلوتات والمميزات وترتيب الظهور ستتصل بمحرك الاشتراكات بعد تنفيذه.</p></section>
<section id="usage" class="panel"><h2>الاستهلاك والتوصيات الذكية</h2><p>استهلاك المرضى، توقع النفاد، النمو، الظهور والحجوزات، ومقارنة تكلفة الترقية والإضافات أو تخفيض الباقة.</p><p class="muted">لا توجد توصيات حقيقية قبل توفر بيانات كافية؛ لا ترقية تلقائية.</p></section>
<section id="geography" class="panel"><h2>التوزيع الجغرافي</h2><p>مؤشرات المؤسسات حسب المحافظة والخدمة. بانتظار الربط بالدليل الجغرافي المعتمد.</p></section>
<section id="audit" class="panel"><h2>التدقيق والأمان</h2><p>واجهة قراءة سجلات التدقيق والمراقبة ستحتاج صلاحيات منفصلة ومراجعة أمنية.</p></section>
</main></div></body></html>
