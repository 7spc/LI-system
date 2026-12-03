'use strict';

const form = document.getElementById('revoke-sessions');
const button = form.querySelector('button');
const password = document.getElementById('session-password');
const result = document.getElementById('session-result');
button.disabled = false;

form.addEventListener('submit', async event => {
  event.preventDefault();
  if (button.disabled) return;
  button.disabled = true;
  const body = new FormData(form);
  password.value = '';
  result.textContent = 'جارٍ إنهاء الجلسات…';
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch(form.action, {
      method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' },
      body, signal: controller.signal, redirect: 'error'
    });
    if (response.status === 204 || response.status === 401) {
      window.location.replace('/platform/sign-in');
      return;
    }
    const messages = {
      419: 'انتهت صلاحية الصفحة. أعد تحميلها ثم حاول مجدداً.',
      422: 'تحقّق من كلمة المرور وأعد المحاولة.',
      429: 'محاولات كثيرة. انتظر قليلاً قبل المحاولة.'
    };
    result.textContent = messages[response.status] || 'تعذّر تأكيد حالة الجلسات. أعد تحميل الصفحة للتحقق من جلستك.';
    if (response.status === 422) password.focus();
  } catch {
    result.textContent = 'تعذّر تأكيد حالة الجلسات. أعد تحميل الصفحة للتحقق من جلستك.';
  } finally {
    clearTimeout(timer);
    button.disabled = false;
  }
});
