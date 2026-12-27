<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>تفعيل المختبر التجريبي</title><link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4">
<h1>تفعيل المختبر التجريبي</h1>
<p>انتظر رمز جديد بتطبيق المصادقة غير الرمز اللي استخدمته بالإعداد. التفعيل يبدأ الاشتراك التجريبي بدون دفع.</p>
<form method="post" action="/registration/manager-setup/activate">
    @csrf
    <label for="code">الرمز الجديد</label>
    <input id="code" class="form-control" name="code" type="text" dir="ltr" inputmode="numeric"
        autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
    <button class="btn btn-primary mt-3" type="submit">فعّل المختبر التجريبي</button>
</form>
</main>
</body>
</html>
