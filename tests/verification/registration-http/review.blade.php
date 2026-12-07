<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مراجعة طلب المختبر | تجربة محلية</title>
<main>
    <h1>مراجعة طلب المختبر</h1>
    <p>رقم الطلب: <bdi>{{ $case }}</bdi></p>
    @if ($row->duplicate_state === 'held')
        <p>رقم الإجازة وجهة الإصدار يحتاجان مراجعة يدوية. لا توجد موافقة.</p>
    @elseif ($row->has_approval)
        <p>الموافقة مسجلة. تفعيل حساب المدير خطوة منفصلة.</p>
    @elseif ((int) $row->revision === 1)
        <p>الموافقة تعتمد على تحقق الإجازة وتخويل مقدّم الطلب، مو على الإيميل وحده.</p>
        <form action="/platform/registration-review/{{ $case }}" method="post">
            @csrf
            <input type="hidden" name="revision" value="{{ $row->revision }}">
            <label>الباقة
                <select name="tier" required>
                    <option value="bronze">برونزي</option><option value="silver">فضي</option>
                    <option value="gold">ذهبي</option><option value="platinum">بلاتيني</option>
                    <option value="diamond">دايموند</option>
                </select>
            </label>
            <label>المدة
                <select name="term" required><option value="monthly">شهري</option><option value="yearly">سنوي</option></select>
            </label>
            <label>رمز تطبيق المصادقة
                <input name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
            </label>
            <button type="submit">سجّل القرار</button>
        </form>
    @else
        <p>الطلب يحتاج متابعة قبل تسجيل قرار جديد.</p>
    @endif
</main>
</html>
