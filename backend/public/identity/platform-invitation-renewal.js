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
const challenge = document.getElementById('step-up');
const verify = challenge.querySelector('button');
const code = document.getElementById('code');
let busy = false;
submit.disabled = false;

async function handleSubmit(event) {
  event.preventDefault();
  const active = event.currentTarget;
  const verifying = active === challenge;
  if (busy || active.querySelector('button').disabled) return;
  busy = true;
  submit.disabled = verify.disabled = true;
  signin.hidden = true;
  result.textContent = verifying ? 'جارٍ التحقق من الرمز…' : 'جارٍ التحقق من الدعوة…';
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 15000);
  try {
    const options = { credentials: 'same-origin', headers: { Accept: 'application/json' },
      redirect: 'error', signal: controller.signal };
    const response = await fetch(active.action, { ...options, method: 'POST', body: new FormData(active) });
    if (!verifying && response.status === 403 && response.headers.get('X-LI-Step-Up') === 'required') {
      challenge.hidden = false;
      result.textContent = 'أدخل رمزاً جديداً لإكمال التحقق. بيانات الدعوة محفوظة في هذه الصفحة.';
      code.focus();
    } else if (response.status !== 204) {
      result.textContent = verifying && response.status === 422
        ? 'تعذّر قبول الرمز. أدخل رمزاً جديداً.'
        : errors[response.status] || 'تعذّر تأكيد نتيجة الطلب. حاول مجدداً.';
      signin.hidden = ![401, 403].includes(response.status);
    } else if (verifying) {
      // MFA rotates the session. Refresh the CSRF token before enabling another POST.
      const csrf = await fetch('/api/v1/auth/csrf', options);
      if (!csrf.ok) throw new Error();
      const { csrf_token: token } = await csrf.json();
      if (typeof token !== 'string' || !token) throw new Error();
      form.elements._token.value = challenge.elements._token.value = token;
      challenge.hidden = true;
      result.textContent = 'تم التحقق. راجع البيانات واضغط تجديد الدعوة.';
    } else {
      form.elements.organization_id.value = form.elements.email.value = '';
      result.textContent = 'الدعوة صالحة. إذا احتاجت إلى تجديد، أُضيفت الدعوة البديلة إلى قائمة الإرسال.';
    }
  } catch {
    result.textContent = verifying ? 'تعذّر تأكيد حالة الجلسة. أعد تحميل الصفحة قبل المحاولة.' :
      'تعذّر تأكيد نتيجة الطلب. يمكنك إعادة المحاولة بنفس البيانات.';
  } finally {
    if (verifying) code.value = '';
    clearTimeout(timer);
    busy = false;
    submit.disabled = !challenge.hidden;
    verify.disabled = challenge.hidden;
    if (verifying && challenge.hidden) submit.focus();
  }
}
form.addEventListener('submit', handleSubmit);
challenge.addEventListener('submit', handleSubmit);
