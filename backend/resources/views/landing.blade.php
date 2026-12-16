<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="referrer" content="no-referrer">
  <meta name="description" content="LI-System — واجهة الخدمات الصحية الموحدة قيد التطوير">
  <title>LI-System | منصة الخدمات الصحية</title>
  <link rel="stylesheet" href="/landing/styles.css">
</head>
<body>
  <a class="skip" href="#main">تخطَّ إلى المحتوى</a>
  <header class="header">
    <div class="container header-inner">
      <a class="brand" href="/" aria-label="LI-System الصفحة الرئيسية"><span class="mark" aria-hidden="true">+</span><span dir="ltr">LI<span class="accent">-System</span></span></a>
      <nav aria-label="التنقل الرئيسي"><a href="#services">الخدمات</a><a href="#login">تسجيل الدخول</a><a class="button outline" href="#register">إنشاء حساب</a></nav>
    </div>
  </header>
  <main id="main">
    <section class="hero">
      <div class="container hero-inner">
        <p class="eyebrow">منصة صحية موحدة · قيد التطوير</p>
        <h1>خدماتك الصحية،<br>في <span>مكان واحد.</span></h1>
        <p class="intro">واجهة واحدة للمختبرات والصيدليات والعيادات، مع فصل حسابات الأنظمة وصلاحياتها على الخادم عند اكتمال التكامل.</p>
        <a class="button primary" href="#services">استعرض الخدمات</a>
      </div>
    </section>
    <section class="container section" id="services" aria-labelledby="services-title">
      <p class="eyebrow dark">الخدمات</p><h2 id="services-title">اختر نوع النظام</h2>
      <p class="muted">اختيار الخدمة للتعريف بها فقط؛ لا ينشئ حساباً أو يمنح صلاحيات.</p>
      <div class="services">
        <article id="laboratory" class="service">
          <span class="symbol" aria-hidden="true">▤</span><h3>المختبرات الطبية</h3>
          <p>مسار مخطط لتنظيم الطلبات والعينات والنتائج وإدارة فريق المختبر.</p>
          <span class="status">قيد التطوير</span><a href="#login">معلومات الدخول</a>
        </article>
        <article id="pharmacy" class="service">
          <span class="symbol" aria-hidden="true">+</span><h3>الصيدليات</h3>
          <p>نظام مستقل للصيدليات، تُحدّد وظائفه في مرحلة لاحقة بعد مراجعة المتطلبات.</p>
          <span class="status">مرحلة لاحقة</span><a href="#register">معلومات التسجيل</a>
        </article>
        <article id="doctor" class="service">
          <span class="symbol" aria-hidden="true">◇</span><h3>الأطباء والعيادات</h3>
          <p>نظام مستقل لإدارة العيادات، دون تفعيل أي وظيفة سريرية في هذه النسخة.</p>
          <span class="status">مرحلة لاحقة</span><a href="#register">معلومات التسجيل</a>
        </article>
      </div>
    </section>
    <section class="container section accounts" aria-labelledby="accounts-title">
      <h2 id="accounts-title">حسابات الأنظمة</h2>
      <div class="account-grid">
        <article class="panel" id="login">
          <h3>تسجيل الدخول</h3>
          @if(\App\Domain\Registration\LaboratoryIntake::enabled(request()))
          <p>بعد تفعيل حساب المدير، ادخل إلى مختبرك بالبريد وكلمة المرور ورمز تطبيق المصادقة.</p>
          <a class="button primary" href="/identity?lab=1">دخول المختبر</a>
          @elseif(\App\Domain\Iam\ScopedRecoveryPilot::enabled())
          <p>مسار اختبار تسجيل الدخول للمؤسسات؛ لا تستخدم بيانات حقيقية.</p>
          <a class="button primary" href="/identity">تسجيل الدخول التجريبي</a>
          @else
          <p>واجهة الدخول الموحدة غير مفعّلة في هذه النسخة. سيتم ربطها بالتحقق من الهوية والصلاحيات بعد مراجعة فصل الحسابات على الخادم.</p>
          <button type="button" disabled>الدخول غير متاح حالياً</button>
          @endif
        </article>
        <article class="panel" id="register">
          <h3>إنشاء حساب</h3>
          @if(\App\Domain\Registration\LaboratoryIntake::enabled(request()))
          <p>قدّم طلب مختبر جديد وفعّل حساب المدير بعد الموافقة. استخدم بيانات تجريبية فقط.</p>
          <a class="button primary" href="/registration/laboratory">تسجيل مختبر جديد</a>
          @else
          <p>التسجيل الذاتي لمدير النظام والتحقق من البريد الإلكتروني والموافقة على الاشتراك ضمن المرحلة القادمة.</p>
          <button type="button" disabled>التسجيل غير متاح حالياً</button>
          @endif
        </article>
      </div>
      <p class="notice">هذه واجهة أولية للتطوير والمراجعة فقط، ولا تجمع بيانات المرضى أو بيانات الدخول.</p>
    </section>
    <section class="container section patient" aria-labelledby="patient-title">
      <h2 id="patient-title">تطبيق المرضى</h2>
      <p>تطبيق الهاتف مخصص للمرضى ضمن الخطة المعتمدة. لا توجد روابط تنزيل أو خدمات سريرية متاحة في هذه النسخة.</p>
    </section>
  </main>
  <footer class="footer"><div class="container">LI-System · نسخة تطويرية غير تشغيلية</div></footer>
</body>
</html>
