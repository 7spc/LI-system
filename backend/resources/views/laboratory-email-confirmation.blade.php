<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>تأكيد طلب المختبر | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<script src="/identity/laboratory-confirmation.js" defer></script>
@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4">
    <h1>تأكيد إيميل طلب المختبر</h1>
    <p>الطلب ما يروح للمراجعة إلا من تضغط زر التأكيد.</p>
    <form method="post" action="/registration/email-confirmation" id="registration-confirm">
        @csrf
        <button class="btn btn-primary" type="submit" disabled>أكّد الطلب</button>
    </form>
    <p class="mt-3" id="confirmation-status" role="status" aria-live="polite"></p>
    <noscript>فعّل JavaScript حتى تكدر تأكّد الطلب.</noscript>
</main>
</body>
</html>
