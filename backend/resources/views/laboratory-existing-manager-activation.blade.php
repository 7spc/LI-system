<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>تفعيل المختبر الثاني التجريبي</title><link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">@include('design39',['surface39'=>'entry'])
</head>
<body><main class="container py-4">
<h1>تفعيل المختبر الثاني التجريبي</h1>
<p>حسابك واشتراك مختبرك الأول يبقون مثل ما هم. ادخل رمز الإعداد ورمز جديد من تطبيق المصادقة.</p>
<form method="post" action="/registration/existing-manager/activate">
    @csrf
    <label for="token">رمز الإعداد</label>
    <input id="token" class="form-control mb-3" name="token" type="password" dir="ltr" autocomplete="off"
        pattern="[a-f0-9]{64}" maxlength="64" required>
    <label for="code">رمز تطبيق المصادقة</label>
    <input id="code" class="form-control" name="code" type="text" dir="ltr" inputmode="numeric"
        autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
    <button class="btn btn-primary mt-3" type="submit">فعّل المختبر الثاني</button>
</form>
</main></body>
</html>
