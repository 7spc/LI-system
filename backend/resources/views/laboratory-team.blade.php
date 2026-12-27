<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>LI-System | مساحة المختبر</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<link rel="stylesheet" href="/identity/laboratory-team.css">
<script type="module" src="/identity/laboratory-team.js"></script>
<link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script>@include('design39',['surface39'=>'dash'])
</head>
<body data-lab="{{ $organization }}">
@include('platform-symbols')
@include('shell38',['dashboard38'=>true])
<a class="skip" href="#main" data-en="Skip to content">تخطّ إلى المحتوى</a>
<div class="layout">
<div id="shade" hidden></div>
<aside class="sidebar" id="side" aria-label="مساحة المختبر">
  <div class="brandrow">
    <span class="brand" dir="ltr"><svg aria-hidden="true" viewBox="0 0 40 40"><path fill="currentColor" d="M15 2h10q3 0 3 3v7h7q3 0 3 3v10q0 3-3 3h-7v7q0 3-3 3H15q-3 0-3-3v-7H5q-3 0-3-3V15q0-3 3-3h7V5q0-3 3-3"/><path d="M15 11h10m-8 0v16a3 3 0 0 0 6 0V11M17 20h6" fill="none" stroke="#0a293c" stroke-width="2.4" stroke-linecap="round"/></svg><b>LI-System</b></span>
    <button class="iconbtn" id="fold" aria-label="طي القائمة" aria-expanded="true" aria-controls="side"><svg aria-hidden="true" class="ico"><use href="#i-fold"></use></svg></button>
    <button class="iconbtn" id="hide-menu" aria-label="إغلاق القائمة"><svg aria-hidden="true" class="ico"><use href="#i-close"></use></svg></button>
  </div>
  <nav id="navigation" aria-label="أقسام المختبر">
    <a href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}" id="lis-link" hidden title="LIS"><svg aria-hidden="true" class="ico"><use href="#i-user"></use></svg><span data-en="LIS · Reception and catalog">الاستقبال والتحاليل</span></a>
    <a href="#home" data-tab="home" title="نظرة عامة"><svg aria-hidden="true" class="ico"><use href="#i-home"></use></svg><span data-en="Overview">نظرة عامة</span></a>
    <a href="#members" data-tab="members" data-manager hidden title="الموظفون"><svg aria-hidden="true" class="ico"><use href="#i-user"></use></svg><span data-en="Employees">الموظفون</span></a>
    <a href="#invitations" data-tab="invitations" data-manager hidden title="الدعوات"><svg aria-hidden="true" class="ico"><use href="#i-invite"></use></svg><span data-en="Invitations">الدعوات</span></a>
    <a href="#access" data-tab="access" title="الصلاحيات"><svg aria-hidden="true" class="ico"><use href="#i-security"></use></svg><span data-en="Permissions">الصلاحيات</span></a>
    <div id="links38"></div><hr>
    <a href="#account" data-tab="account" title="حسابي"><svg aria-hidden="true" class="ico"><use href="#i-settings"></use></svg><span data-en="My account">حسابي</span></a>
    <a href="/laboratory/workspaces" id="switch"><svg aria-hidden="true" class="ico"><use href="#i-labs"></use></svg><span data-en="My laboratories">مختبراتي</span></a>
  </nav>
  <a class="operator" href="#account" title="حسابي"><svg aria-hidden="true" class="ico"><use href="#i-user"></use></svg><span><strong id="who">حساب المختبر</strong><small data-en="Account & security">الحساب والأمان</small></span><svg aria-hidden="true" class="ico"><use href="#i-settings"></use></svg></a>
</aside>
<div class="surface" id="surface">
  <header class="top">
    <button class="iconbtn" id="show-menu" aria-label="فتح القائمة" aria-expanded="false" aria-controls="side"><svg aria-hidden="true" class="ico"><use href="#i-menu"></use></svg></button>
    <div id="find" role="search" hidden><svg aria-hidden="true" class="ico"><use href="#i-search"></use></svg><input type="search" id="q" maxlength="100" aria-label="بحث شامل" placeholder="بحث في الفريق" autocomplete="off" spellcheck="false"><kbd dir="ltr">Ctrl + K</kbd></div>
    <div class="tools">
      <button class="launch38 iconbtn" type="button" aria-label="بحث شامل Ctrl K"><svg class="ico"><use href="#i-search"/></svg></button>
      <a class="bell38 iconbtn" hidden href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}?hub=1" aria-label="الإشعارات"><svg class="ico"><use href="#i-bell"/></svg><sup></sup></a>
      <span id="source" class="chip"><i></i><span data-en="Local data">بيانات محلية</span></span>
      <button id="refresh" class="iconbtn" aria-label="تحديث البيانات"><svg aria-hidden="true" class="ico"><use href="#i-refresh"></use></svg></button>
      <button id="language" class="iconbtn" lang="en" aria-label="English">EN</button>
      <button id="theme" class="iconbtn" aria-label="الوضع الليلي"><svg aria-hidden="true" class="ico"><use href="#i-moon"></use></svg></button>
    </div>
  </header>
  <main id="main" tabindex="-1">
<div class="dash26"><a id="hub-link" hidden href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}?hub=1">الإشعارات والمهام <b></b></a><a id="employee-link" hidden href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}?employee=1" data-en="My portal">بوابتي الشخصية</a><a id="fast-lis" hidden href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}" data-en="Laboratory">مساحة العمل</a><a data-manager hidden href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}#appointments" data-en="Appointments">المواعيد والموقع</a><a data-manager hidden href="{{ route('laboratory.lis-demo',['organization'=>$organization]) }}?stock=now" data-en="Finance">المالية</a><button type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
    <div class="pagehead"><h1 id="title" tabindex="-1" data-en="Laboratory workspace">مساحة المختبر</h1><span><svg aria-hidden="true" class="ico"><use href="#i-calendar"></use></svg><time id="today"></time></span></div>
    <div class="lab-head">
      <div class="lab-mark"><svg aria-hidden="true" class="ico"><use href="#i-labs"></use></svg></div>
      <div class="lab-heading"><strong id="lab-name" dir="auto">{{ $laboratory->display_name }}</strong>
        <div class="lab-context"><span class="status active" data-en="Active">نشط</span><span class="sub" id="context"></span></div>
      </div>
      @if (isset($term))
      <div class="term-info" data-tier="{{ $term->tier }}" @if ($term->warning) data-warning @endif>
        <strong data-en="{{ ucfirst($term->tier) }} · {{ $term->warning ? 'Expires soon' : 'Subscription' }}">{{ \App\Domain\Registration\LaboratoryApproval::TIERS[$term->tier] }} · {{ $term->warning ? 'ينتهي قريباً' : 'الاشتراك' }}</strong>
        <small><span data-en="Ends in Baghdad time">ينتهي بتوقيت بغداد</span> <bdi dir="ltr">{{ \Carbon\CarbonImmutable::createFromTimestampUTC($term->ends)->setTimezone('Asia/Baghdad')->format('Y-m-d H:i') }}</bdi></small>
      </div>
      @endif
      <button id="invite-person" class="primary" type="button" data-manager hidden><svg aria-hidden="true" class="ico"><use href="#i-invite"></use></svg><span data-en="Invite employee">دعوة موظف</span></button>
    </div>
    <div id="overview38" hidden></div>
    <p id="notice" role="status" hidden></p>
    <div id="view" aria-busy="true"></div>
    <noscript><p>فعّل JavaScript لعرض صلاحياتك وإدارة الفريق.</p><a href="/laboratory/workspaces">العودة إلى مختبراتي</a></noscript>
    <footer><span dir="ltr">LI-System</span><span id="sync"></span></footer>
  </main>
</div>
</div>
<dialog id="action" aria-labelledby="action-heading">
  <form id="team-form" method="dialog">
    <div class="panel-head"><h2 id="action-heading"></h2><button id="close-action" class="iconbtn" type="button" aria-label="إغلاق"><svg aria-hidden="true" class="ico"><use href="#i-close"></use></svg></button></div>
    <div id="action-fields"></div>
    <p id="action-error" class="danger" role="alert"></p>
    <div class="action-foot"><button class="primary" id="confirm-action" type="submit"></button><button class="minor" id="dismiss" type="button" data-en="Cancel">تراجع</button></div>
  </form>
</dialog>
<div class="visually-hidden" id="announce" role="status" aria-live="polite"></div>
</body></html>
