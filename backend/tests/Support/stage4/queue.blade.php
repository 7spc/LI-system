<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<title>طلبات المختبرات | نموذج اختبار</title>
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<main class="panel">
    <h1>طلبات المختبرات</h1>
    <p>بيانات اصطناعية لبيئة الاختبار فقط</p>
    @forelse ($applications as $application)
        <article aria-label="طلب مختبر">
            <h2>{{ $application->lab_name }}</h2>
            <p>{{ $application->subdistrict }}، {{ $application->district }}، {{ $application->governorate }}</p>
            <strong>بانتظار المراجعة</strong>
        </article>
    @empty
        <p>ماكو طلبات بانتظار المراجعة.</p>
    @endforelse
</main>
</html>
