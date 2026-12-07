<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تأكيد طلب المختبر | تجربة محلية</title>
<script src="/registration-confirm.js" defer></script>
<main>
    <h1>تأكيد إيميل طلب المختبر</h1>
    <p>الطلب ما يروح للمراجعة إلا من تضغط زر التأكيد.</p>
    <form method="post" action="/confirm" id="registration-confirm">
        @csrf
        <button type="submit" disabled>أكّد الطلب</button>
    </form>
    <p id="confirmation-status" role="status" aria-live="polite"></p>
</main>
</html>
