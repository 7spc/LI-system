<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<title>مراجعة طلب مختبر | اختبار</title>
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<main class="panel">
    <a href="/platform/dashboard#approvals">رجوع إلى الطلبات</a>
    <h1>{{ $application->lab_name }}</h1>
    <p>طلب اصطناعي. القرارات لا تُنشئ حساباً أو اشتراكاً.</p>
    <p>تأكيد البريد: مكتمل</p>
    @if ($application->state === 'pending_review')
        <form method="post" action="/_verification/diyala-lab-pilot/review/{{ $application->id }}">
            @csrf
            <fieldset>
                <legend>موافقة تجريبية</legend>
                <label><input type="checkbox" name="licence_verified" value="yes" required> تم التحقق من إجازة المختبر</label>
                <label><input type="checkbox" name="authority_verified" value="yes" required> تم التحقق من صفة مقدّم الطلب</label>
                <label>جهة الإصدار
                    <select name="issuer" required>
                        <option value="issuer-test-a">جهة إصدار اختبار أ</option>
                        <option value="issuer-test-b">جهة إصدار اختبار ب</option>
                    </select>
                </label>
                <label>مرجع الإجازة <input name="licence_reference" maxlength="80" required></label>
                <label>مرجع صفة مقدم الطلب <input name="authority_reference" maxlength="80" required></label>
                <label>الباقة
                    <select name="plan"><option value="gold-test">ذهبية تجريبية</option></select>
                </label>
                <label>المدة
                    <select name="term"><option value="monthly">شهرية</option><option value="yearly">سنوية</option></select>
                </label>
                <button name="decision" value="approve">قبول بانتظار التفعيل</button>
            </fieldset>
        </form>
        <form method="post" action="/_verification/diyala-lab-pilot/review/{{ $application->id }}">
            @csrf
            <label>سبب الرفض <textarea name="reason" maxlength="240" required></textarea></label>
            <button name="decision" value="reject">رفض الطلب</button>
        </form>
    @elseif ($application->state === 'duplicate_review')
        <p>معلّق للمراجعة اليدوية</p>
        <p>تطابق رقم الإجازة وجهة الإصدار مع طلب سابق. ما يتغيّر الطلب السابق.</p>
    @elseif ($application->state === 'approved_pending_setup')
        <p>مقبول بانتظار التفعيل</p>
    @else
        <p>مرفوض</p>
        <p>{{ $application->decision_reason }}</p>
    @endif
</main>
</html>
