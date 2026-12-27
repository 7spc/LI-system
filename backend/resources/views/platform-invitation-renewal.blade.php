<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>تجديد دعوة مدير مختبر | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<script src="/identity/platform-invitation-renewal.js" defer></script>
<link rel="stylesheet" href="/identity/platform-dashboard.css">
@include('design39',['surface39'=>'entry'])
</head>
<body class="review-page">
@include('platform-form-header')
<main class="container py-4"><div class="row justify-content-center"><div class="col-12 col-md-8 col-lg-6">
<a href="/platform/dashboard">العودة إلى لوحة الإدارة</a>
<h1 class="h3 mt-4">تجديد دعوة مدير مختبر</h1>
<p>للمختبر الذي ينتظر التفعيل. أدخل معرّف المختبر والبريد الذي وُجّهت إليه الدعوة الأصلية.</p>
<form id="renew" method="post" action="/api/v1/platform/organizations/renew-admin-invitation" autocomplete="off">
@csrf
<label class="form-label" for="organization">معرّف المختبر</label>
<input class="form-control mb-3" id="organization" name="organization_id" dir="ltr" required minlength="26" maxlength="26" spellcheck="false" autocapitalize="none">
<label class="form-label" for="recipient">البريد الأصلي</label>
<input class="form-control mb-3" id="recipient" name="email" type="email" dir="ltr" required maxlength="254">
<button class="btn btn-primary" disabled>تجديد الدعوة</button>
</form>
<form id="step-up" method="post" action="/api/v1/auth/mfa/challenge" class="mt-4" hidden>
@csrf
<label class="form-label" for="code">رمز تطبيق المصادقة أو رمز الاسترداد</label>
<input class="form-control mb-3" id="code" name="code" type="password" dir="ltr" autocomplete="one-time-code" required maxlength="64">
<button class="btn btn-primary" disabled>تأكيد الرمز</button>
</form>
<noscript>فعّل JavaScript لتجديد الدعوة.</noscript>
<p class="mt-3" id="result" role="status" aria-live="polite"></p>
<a href="/platform/sign-in" id="signin" hidden>الدخول والتحقق من جديد</a>
</div></div></main></body></html>
