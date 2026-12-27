<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>إعداد بيانات المدير | LI-System</title>
    <link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4">
    <h1>إعداد كلمة المرور والتحقق بخطوتين</h1>
    <p>أضف هذا المفتاح يدوياً بتطبيق المصادقة (رمز من ٦ أرقام يتغير كل ٣٠ ثانية). لا تشارك المفتاح.</p>
    <p><code dir="ltr">{{ $secret }}</code></p>
    <p>كلمة المرور لازم تكون ١٢ حرف على الأقل، وتضم حروفاً كبيرة وصغيرة ورقماً ورمزاً.</p>
    <form method="post" action="/registration/manager-setup/credentials">
        @csrf
        <div class="mb-3"><label for="password">كلمة المرور</label>
            <input id="password" name="password" class="form-control" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
        <div class="mb-3"><label for="password-confirmation">تأكيد كلمة المرور</label>
            <input id="password-confirmation" name="password_confirmation" class="form-control" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
        <div class="mb-3"><label for="code">رمز تطبيق المصادقة</label>
            <input id="code" name="code" class="form-control" type="text" dir="ltr" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div>
        <button type="submit" class="btn btn-primary">تحقّق واحفظ الإعداد</button>
    </form>
</main>
</body>
</html>
