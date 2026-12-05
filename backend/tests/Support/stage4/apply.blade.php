<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<title>تسجيل مختبر | تجربة محدودة</title>
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<main class="panel">
    <h1>تسجيل مختبر</h1>
    <p>نموذج اختبار لمنطقة جلولاء–السعدية فقط. لا تدخل بيانات فعلية.</p>
    <form method="post" action="/_verification/diyala-lab-pilot/apply">
        @csrf
        <label>اسم المختبر <input name="name" maxlength="160" required></label>
        <label>اسم مقدّم الطلب <input name="contact_name" maxlength="160" required></label>
        <label>البريد التجريبي <input type="email" name="email" maxlength="254" required></label>
        <label>المحافظة <select name="governorate_id" required>
            <option value="{{ $place->governorate_id }}">{{ $place->governorate }}</option>
        </select></label>
        <label>القضاء <select name="district_id" required>
            <option value="{{ $place->district_id }}">{{ $place->district }}</option>
        </select></label>
        <label>الناحية <select name="subdistrict_id" required>
            <option value="{{ $place->subdistrict_id }}">{{ $place->subdistrict }}</option>
        </select></label>
        <button type="submit">إرسال الطلب التجريبي</button>
    </form>
</main>
</html>
