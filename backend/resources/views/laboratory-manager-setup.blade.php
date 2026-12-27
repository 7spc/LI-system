<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>إعداد مدير المختبر | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<script src="/identity/laboratory-manager-setup.js" defer></script>
@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4">
    <h1>إعداد مدير المختبر</h1>
    <p>فتح الرابط وحده ما يستهلك الرمز. بدء الإعداد ما يفعّل المختبر ولا الاشتراك.</p>
    <form method="post" action="/registration/manager-setup" id="manager-setup">
        @csrf
        <button class="btn btn-primary" type="submit" disabled>ابدأ الإعداد</button>
    </form>
    <p class="mt-3" id="setup-status" role="status" aria-live="polite"></p>
    <noscript>فعّل JavaScript حتى تكدر تبدأ الإعداد.</noscript>
</main>
</body>
</html>
