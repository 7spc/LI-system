<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex,nofollow">
    <title>LI-System — استعادة كلمة المرور</title>
    <link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="/identity/account.css">
    <script src="/identity/scoped-recovery.js" defer></script>
@include('design39',['surface39'=>'entry'])
</head>
<body>
<main class="container py-4 py-md-5">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-7 col-xl-6">
            <header class="mb-4">
                <div class="brand mb-2" dir="ltr">LI-System</div>
                <h1 class="h3">{{ $platform ? 'استعادة حساب إدارة المنصة' : 'استعادة حساب المؤسسة' }}</h1>
                <p class="text-secondary">تغيير كلمة المرور لا يلغي التحقق بخطوتين.</p>
            </header>
            <p class="alert alert-warning">واجهة اختبار فقط؛ لا تستخدم بيانات حساب حقيقية.</p>
            <div id="notice" class="alert alert-info" role="status" aria-live="polite">{{ $reset ? 'أدخل كلمة مرور جديدة باستخدام رابط الاستعادة.' : 'أدخل البريد الإلكتروني المرتبط بالحساب.' }}</div>
            <noscript><p class="alert alert-warning">يلزم تفعيل JavaScript لإكمال الاستعادة بأمان.</p></noscript>
            <section class="card shadow-sm">
                <div class="card-body p-4">
                    <form id="recovery-form" method="post" action="{{ $endpoint }}" data-mode="{{ $reset ? 'reset' : 'request' }}">
                        @csrf
                        <label class="form-label" for="email">البريد الإلكتروني</label>
                        <input class="form-control mb-3" id="email" name="email" type="email" dir="ltr" autocomplete="email" maxlength="254" required @if($reset) readonly @endif>
                        @if($reset)
                            <label class="form-label" for="password">كلمة المرور الجديدة</label>
                            <input class="form-control mb-2" id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
                            <p class="small text-secondary">12 محرفاً على الأقل، مع أحرف كبيرة وصغيرة ورقم ورمز.</p>
                            <label class="form-label" for="password-confirmation">تأكيد كلمة المرور</label>
                            <input class="form-control mb-3" id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
                        @endif
                        <button type="submit" class="btn btn-primary w-100" disabled>{{ $reset ? 'تغيير كلمة المرور' : 'طلب رسالة الاستعادة' }}</button>
                    </form>
                    @if($reset)
                        <a class="btn btn-link mt-3" href="{{ $requestPath }}">طلب رابط جديد</a>
                    @endif
                    <a class="btn btn-link mt-3" href="{{ $loginPath }}">العودة إلى تسجيل الدخول</a>
                </div>
            </section>
            <footer class="small text-secondary mt-4">لا تشارك رابط الاستعادة أو رموز التحقق مع أي شخص.</footer>
        </div>
    </div>
</main>
</body>
</html>
