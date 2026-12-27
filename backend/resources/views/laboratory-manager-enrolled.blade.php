<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>تم التحقق من الإعداد | LI-System</title>
    <link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4">
    <h1>تم التحقق من الإعداد</h1>
    <p>ما تفعل حساب المدير أو المختبر، وما بدأ الاشتراك بعد.</p>
    @if(config('laboratory_manager_setup.activation_enabled') === true)
        <a class="btn btn-primary" href="/registration/manager-setup/activate">روح للتفعيل التجريبي</a>
    @endif
</main>
</body>
</html>
