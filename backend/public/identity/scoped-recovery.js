'use strict';
(() => {
  const form = document.getElementById('recovery-form');
  const button = form.querySelector('button[type=submit]');
  const notice = document.getElementById('notice');
  const email = form.elements.namedItem('email');
  const reset = form.dataset.mode === 'reset';
  const endpoints = new Map([
    ['/recovery/request', '/api/v1/auth/scoped-recovery/request'],
    ['/recovery/reset', '/api/v1/auth/scoped-recovery/reset'],
    ['/platform/recovery/request', '/api/v1/platform/auth/scoped-recovery/request'],
    ['/platform/recovery/reset', '/api/v1/platform/auth/scoped-recovery/reset'],
  ]);
  const tell = (message, error = false) => {
    notice.textContent = message;
    notice.className = error ? 'alert alert-danger' : 'alert alert-info';
  };
  let token = '';
  let active = false;
  const fragment = new URLSearchParams(location.hash.slice(1));
  // Remove fragments and unexpected query strings before enabling any submission.
  if (location.hash || location.search) {
    try {
      history.replaceState(null, '', location.pathname);
    } catch {
      tell('تعذر تأمين الرابط. اطلب رابطاً جديداً.', true);
      return;
    }
  }
  if (reset) {
    const candidate = fragment.get('token') || '';
    const address = fragment.get('email') || '';
    if (fragment.getAll('token').length !== 1 || fragment.getAll('email').length !== 1
        || !/^[a-f0-9]{64}$/.test(candidate) || address.length > 254) {
      tell('الرابط غير صالح. اطلب رابطاً جديداً.', true);
      return;
    }
    email.value = address;
    if (!email.value || !email.validity.valid) {
      email.value = '';
      tell('الرابط غير صالح. اطلب رابطاً جديداً.', true);
      return;
    }
    token = candidate;
  }
  fragment.delete('token');
  fragment.delete('email');
  const endpoint = endpoints.get(location.pathname);
  if (!endpoint || form.getAttribute('action') !== endpoint) return;
  let complete = false;
  let pending = null;
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (complete || active || (reset && !token)) return;
    active = true;
    button.disabled = true;
    form.setAttribute('aria-busy', 'true');
    const data = { email: email.value };
    if (reset) {
      data.token = token;
      data.password = form.elements.namedItem('password').value;
      data.password_confirmation = form.elements.namedItem('password_confirmation').value;
    }
    const controller = new AbortController();
    pending = controller;
    const timer = setTimeout(() => controller.abort(), 15000);
    try {
      const csrf = await fetch('/api/v1/auth/csrf', { credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: { Accept: 'application/json' }, signal: controller.signal });
      if (!csrf.ok) throw new Error('request');
      const csrfToken = (await csrf.json()).csrf_token;
      if (typeof csrfToken !== 'string' || !csrfToken) throw new Error('request');
      const response = await fetch(endpoint, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(data),
      });
      if (response.status === (reset ? 204 : 202)) {
        complete = true;
        token = '';
        form.reset();
        email.value = '';
        tell(reset ? 'تم تغيير كلمة المرور. سجّل الدخول وأكمل التحقق بخطوتين.' : 'إذا كان الحساب مؤهلاً، ستصلك رسالة الاستعادة.');
      } else {
        const messages = {
          404: 'الخدمة غير متاحة حالياً.',
          419: 'انتهت صلاحية الطلب. أعد المحاولة.',
          422: 'تعذر التحقق من الطلب. تحقق من الرابط وسياسة كلمة المرور.',
          429: 'محاولات كثيرة. انتظر قليلاً قبل المحاولة.',
        };
        tell(messages[response.status] || 'تعذر إكمال العملية. حاول لاحقاً.', true);
      }
    } catch (error) {
      tell(error.name === 'AbortError' ? 'انتهت مهلة الاتصال. تحقق من حالة الطلب قبل إعادة المحاولة.' : 'تعذر إكمال العملية. حاول لاحقاً.', true);
    } finally {
      clearTimeout(timer);
      pending = null;
      active = false;
      form.removeAttribute('aria-busy');
      form.querySelectorAll('input[type=password]').forEach(input => { input.value = ''; });
      button.disabled = complete || (reset && !token);
    }
  });
  window.addEventListener('pagehide', () => {
    complete = true;
    if (pending) pending.abort();
    token = '';
    email.value = '';
    form.querySelectorAll('input[type=password]').forEach(input => { input.value = ''; });
    button.disabled = true;
  });
  window.addEventListener('pageshow', event => {
    if (event.persisted) {
      complete = true;
      button.disabled = true;
      tell('أعد فتح صفحة الاستعادة من رابط جديد.', true);
    }
  });
  button.disabled = false;
})();
