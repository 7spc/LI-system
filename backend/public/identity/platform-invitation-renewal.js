'use strict';
const form = document.getElementById('renew');
const submit = form.querySelector('button');
const result = document.getElementById('result');
const signin = document.getElementById('signin');
const errors = {
  401: 'انتهت الجلسة. سجّل الدخول مجدداً.',
  403: 'تحقّق من صلاحية حسابك وأعد التحقق بخطوتين.',
  404: 'خدمة تجديد الدعوة غير متاحة.',
  409: 'لا توجد دعوة قابلة للتجديد تطابق معرّف المختبر والبريد.',
  419: 'انتهت صلاحية الصفحة. أعد تحميلها قبل المحاولة.',
  422: 'تحقّق من معرّف المختبر وعنوان البريد.',
  429: 'محاولات كثيرة. انتظر قليلاً قبل إعادة المحاولة.'
};
submit.disabled = false;
form.addEventListener('submit', async event => {
  event.preventDefault();
  if (submit.disabled) return;
  submit.disabled = true;
  signin.hidden = true;
  result.textContent = 'جارٍ التحقق من الدعوة…';
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch(form.action, {
      method: 'POST', body: new FormData(form), credentials: 'same-origin',
      headers: { Accept: 'application/json' }, redirect: 'error', signal: controller.signal
    });
    if (response.status === 204) {
      form.reset();
      result.textContent = 'الدعوة صالحة. إذا احتاجت إلى تجديد، أُضيفت الدعوة البديلة إلى قائمة الإرسال.';
    } else {
      result.textContent = errors[response.status] || 'تعذّر تأكيد نتيجة الطلب. حاول مجدداً.';
      signin.hidden = ![401, 403].includes(response.status);
    }
  } catch {
    result.textContent = 'تعذّر تأكيد نتيجة الطلب. يمكنك إعادة المحاولة بنفس البيانات.';
  } finally {
    clearTimeout(timer);
    submit.disabled = false;
  }
});
