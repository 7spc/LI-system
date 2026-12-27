<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>LI-System | إدارة المنصة</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<script src="/identity/dashboard-sessions.js" defer></script>
<script type="module" src="/identity/platform-dashboard.js"></script>
<link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script>@include('design39',['surface39'=>'dash'])
</head>
<body data-feed="{{ $connected ? 'local' : 'off' }}">
@include('platform-symbols')
<a class="skip" href="#main" data-en="Skip to content">تخطّ إلى المحتوى</a>
<div class="layout">
<div id="shade" hidden></div>
<aside class="sidebar" id="side" aria-label="إدارة المنصة">
  <div class="brandrow">
    <span class="brand" dir="ltr"><svg aria-hidden="true" viewBox="0 0 40 40"><path fill="currentColor" d="M15 2h10q3 0 3 3v7h7q3 0 3 3v10q0 3-3 3h-7v7q0 3-3 3H15q-3 0-3-3v-7H5q-3 0-3-3V15q0-3 3-3h7V5q0-3 3-3"/><path d="M15 11h10m-8 0v16a3 3 0 0 0 6 0V11M17 20h6" fill="none" stroke="#0a293c" stroke-width="2.4" stroke-linecap="round"/></svg><b>LI-System</b></span>
    <button class="iconbtn" id="fold" aria-label="طي القائمة" aria-expanded="true" aria-controls="side"><svg aria-hidden="true" class="ico"><use href="#i-fold"></use></svg></button>
    <button class="iconbtn" id="hide-menu" aria-label="إغلاق القائمة"><svg aria-hidden="true" class="ico"><use href="#i-close"></use></svg></button>
  </div>
  <nav id="navigation" aria-label="أقسام الإدارة">
    <a href="#home" data-tab="home" title="نظرة عامة" aria-current="page"><svg aria-hidden="true" class="ico"><use href="#i-home"></use></svg><span data-en="Overview">نظرة عامة</span></a>
    <a href="#requests" data-tab="requests" title="طلبات التسجيل"><svg aria-hidden="true" class="ico"><use href="#i-requests"></use></svg><span data-en="Applications">طلبات التسجيل</span><b id="nav-count" hidden></b></a>
    @if ($geographyEnabled ?? false)
    <a href="#places" data-tab="places" title="دليل المناطق"><svg aria-hidden="true" class="ico"><use href="#i-places"></use></svg><span data-en="Area directory">دليل المناطق</span></a>
    @endif
    <a href="#labs" data-tab="labs" title="المختبرات"><svg aria-hidden="true" class="ico"><use href="#i-labs"></use></svg><span data-en="Laboratories">المختبرات</span></a>
    @if ($connected)
    <a href="/platform/support"><svg aria-hidden="true" class="ico"><use href="#i-activity"></use></svg><span data-en="Support inbox">رسائل الدعم</span></a>
    <a href="/platform/plans"><svg aria-hidden="true" class="ico"><use href="#i-plans"></use></svg><span data-en="Plan settings">إدارة الباقات والأسعار</span></a>
    <div id="catalog-names" hidden>
    @foreach (\App\Domain\Registration\PlanCatalog::all(true) as $key=>$pkg)
    <span data-plan="{{ $key }}" data-arabic="{{ $pkg['ar'] }}" data-english="{{ $pkg['en'] }}"></span>
    @endforeach
    </div>
    @endif
    <a href="#plans" data-tab="plans" title="الاشتراكات"><svg aria-hidden="true" class="ico"><use href="#i-plans"></use></svg><span data-en="Subscriptions">الاشتراكات</span></a>
    <a href="#income" data-tab="income" title="الإيرادات"><svg aria-hidden="true" class="ico"><use href="#i-income"></use></svg><span data-en="Revenue">الإيرادات</span></a>
    <a href="#chart" data-tab="chart" title="التحليلات"><svg aria-hidden="true" class="ico"><use href="#i-chart"></use></svg><span data-en="Analytics">التحليلات</span></a>
    <a href="/platform/invitations/renew" data-tab="invite" title="دعوات المديرين"><svg aria-hidden="true" class="ico"><use href="#i-invite"></use></svg><span data-en="Invitations">دعوات المديرين</span></a>
    <hr>
    <a href="#activity" data-tab="activity" title="سجل النشاط"><svg aria-hidden="true" class="ico"><use href="#i-activity"></use></svg><span data-en="Activity">سجل النشاط</span></a>
    @if ($auditEnabled ?? false)
    <a href="#audit" data-tab="audit" title="سجل التدقيق"><svg aria-hidden="true" class="ico"><use href="#i-security"></use></svg><span data-en="Audit log">سجل التدقيق</span></a>
    @endif
    <a href="#settings" data-tab="settings" title="الإعدادات"><svg aria-hidden="true" class="ico"><use href="#i-settings"></use></svg><span data-en="Settings">الإعدادات</span></a>
  </nav>
  <a class="operator" href="#settings" title="إعدادات الحساب"><svg aria-hidden="true" class="ico"><use href="#i-user"></use></svg><span><strong data-en="Platform admin">مسؤول المنصة</strong><small data-en="Account & security">الحساب والأمان</small></span><svg aria-hidden="true" class="ico"><use href="#i-settings"></use></svg></a>
</aside>
<div class="surface" id="surface">
  <header class="top">
    <button class="iconbtn" id="show-menu" aria-label="فتح القائمة" aria-expanded="false" aria-controls="side"><svg aria-hidden="true" class="ico"><use href="#i-menu"></use></svg></button>
    <div id="find" role="search"><svg aria-hidden="true" class="ico"><use href="#i-search"></use></svg><input type="search" id="q" maxlength="100" aria-label="بحث شامل" placeholder="ابحث عن مختبر أو رقم طلب" autocomplete="off" spellcheck="false"><kbd dir="ltr">Ctrl + K</kbd></div>
    <div class="tools">
      @if ($connected)
      <span id="source" class="chip"><i></i><span data-en="Local data">بيانات محلية</span></span>
      <button id="refresh" class="iconbtn" aria-label="تحديث البيانات"><svg aria-hidden="true" class="ico"><use href="#i-refresh"></use></svg></button>
      @endif
      <button id="language" class="iconbtn" lang="en" aria-label="English">EN</button>
      <button id="theme" class="iconbtn" aria-label="الوضع الليلي"><svg aria-hidden="true" class="ico"><use href="#i-moon"></use></svg></button>
      <button id="bell" class="iconbtn" aria-label="الإشعارات" aria-controls="alerts" aria-expanded="false"><svg aria-hidden="true" class="ico"><use href="#i-bell"></use></svg><i hidden></i></button>
    </div>
    <section id="alerts" class="panel" hidden aria-label="الإشعارات"></section>
  </header>
  <main id="main" tabindex="-1">
<div class="dash26">@if($connected)<a data-en="Applications" href="/platform/laboratory-applications">طلبات المختبرات</a><a data-en="Plans" href="/platform/plans">الباقات والأسعار</a><a data-en="Support" href="/platform/support">الدعم</a>@endif<button type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
    <div class="pagehead"><h1 id="title" tabindex="-1">نظرة عامة</h1><span><svg aria-hidden="true" class="ico"><use href="#i-calendar"></use></svg><time id="today"></time></span></div>
    <p id="notice" role="status" hidden></p>
    <div id="view"></div>
    <noscript><p>استخدم روابط المراجعة والحساب أدناه. فعّل JavaScript لعرض البحث والمؤشرات.</p></noscript>
    <div class="quick" id="quick">
      @if (\App\Domain\Registration\ReviewQueue::enabled())
      <a id="queue" class="minor" href="/platform/laboratory-applications"><svg aria-hidden="true" class="ico"><use href="#i-requests"></use></svg><span data-en="All confirmed laboratory applications">عرض طلبات المختبرات المؤكّدة</span></a>
      @endif
      <a class="minor" id="renew-link" href="/platform/invitations/renew"><svg aria-hidden="true" class="ico"><use href="#i-invite"></use></svg><span data-en="Renew a laboratory manager invitation">تجديد دعوة مدير مختبر</span></a>
    </div>
    <section id="account" class="panel">
      <div class="profile"><svg aria-hidden="true" class="ico"><use href="#i-security"></use></svg><div><strong data-en="Current account">الحساب الحالي</strong><bdi>{{ request()->user()->email }}</bdi></div></div>
      <form method="post" action="/platform/sign-out">
        @csrf
        <button class="minor" type="submit"><svg aria-hidden="true" class="ico"><use href="#i-logout"></use></svg><span data-en="Sign out">تسجيل الخروج</span></button>
      </form>
      <details>
        <summary data-en="Sign out on all devices">تسجيل الخروج من كل الأجهزة</summary>
        <p data-en="This ends all your sessions. You will need to renew outstanding invitations.">ينهي كل جلسات حسابك، ومنها هذه الجلسة. الدعوات المعلّقة الصادرة منك تحتاج إلى تجديد.</p>
        <form id="revoke-sessions" method="post" action="/api/v1/auth/sessions/revoke-all">
          @csrf
          <label for="session-password" data-en="Confirm your password">أكّد كلمة مرور حسابك</label>
          <input id="session-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
          <button class="minor danger" type="submit" disabled data-en="End all my sessions">إنهاء كل جلساتي</button>
        </form>
        <p role="status" aria-live="polite" id="session-result"></p>
        <noscript>فعّل JavaScript لإنهاء كل الجلسات من هنا.</noscript>
      </details>
    </section>
    <details class="guide" id="guide">
      <summary data-en="Plans and activation terms">الباقات وشروط التفعيل</summary>
      <p data-en="Approved, pending activation. The term starts when the manager activates access after two-step verification.">مقبول بانتظار التفعيل. تبدأ مدة الاشتراك عند تفعيل وصول المدير إلى المختبر بعد التحقق بخطوتين.</p>
      <p dir="ltr">Bronze · Silver · Gold · Platinum · Diamond</p>
      <p data-en="Billing is disconnected. Prices and quotas are not approved.">نظام التحصيل غير متصل بعد. الأسعار والحدود بانتظار الاعتماد.</p>
    </details>
    <footer><span dir="ltr">LI-System</span><span id="sync"></span></footer>
  </main>
</div>
</div>
<div class="visually-hidden" id="announce" role="status" aria-live="polite"></div>
</body></html>
