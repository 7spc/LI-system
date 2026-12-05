'use strict';

const begin = document.getElementById('begin');
const activate = document.getElementById('activate');
const result = document.getElementById('result');
const passwordForm = document.getElementById('password-form');
const factorForm = document.getElementById('factor-form');
const password = document.getElementById('password');
const code = document.getElementById('code');
const seed = document.getElementById('seed');
let proof = window.location.hash.slice(1);
let context = '';
window.history.replaceState(null, '', '/setup');

async function send(action, body) {
  const response = await fetch('/setup/' + action, {
    method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
  if (!response.ok) throw new Error('setup unavailable');
  return response.json();
}

begin.addEventListener('click', async () => {
  begin.disabled = true;
  const pendingProof = proof;
  proof = '';
  if (!/^[a-f0-9]{64}$/.test(pendingProof)) {
    result.textContent = 'رابط الإعداد مو صالح.';
    return;
  }
  try {
    ({ setup_context: context } = await send('exchange', { proof: pendingProof }));
    passwordForm.hidden = false;
    password.focus();
    result.textContent = 'فتحنا خطوة الإعداد فقط. الحساب والاشتراك بعدهم مو مفعّلين.';
  } catch {
    result.textContent = 'تعذّر فتح الإعداد. ما صار تفعيل للحساب أو الاشتراك.';
  }
});

passwordForm.addEventListener('submit', async event => {
  event.preventDefault();
  const button = passwordForm.querySelector('button');
  if (button.disabled) return;
  button.disabled = true;
  const pending = password.value;
  password.value = '';
  try {
    const { authenticator_key: key } = await send('password', { context, password: pending });
    seed.textContent = key;
    passwordForm.hidden = true;
    factorForm.hidden = false;
    code.focus();
    result.textContent = 'انحفظت كلمة المرور. كمّل رمز التحقق.';
  } catch {
    result.textContent = 'ما انحفظت كلمة المرور. تأكد أن الرابط بعده صالح.';
  } finally {
    button.disabled = false;
  }
});

factorForm.addEventListener('submit', async event => {
  event.preventDefault();
  const button = factorForm.querySelector('button');
  if (button.disabled) return;
  button.disabled = true;
  const pending = code.value;
  code.value = '';
  try {
    await send('factor', { context, code: pending });
    seed.textContent = '';
    factorForm.hidden = true;
    activate.hidden = false;
    activate.focus();
    result.textContent = 'تم إعداد كلمة المرور والتحقق بخطوتين. الحساب والاشتراك بعدهم مو مفعّلين.';
  } catch {
    result.textContent = 'ما تم التحقق. راجع الرمز وصلاحية الإعداد.';
  } finally {
    button.disabled = false;
  }
});

activate.addEventListener('click', async () => {
  if (activate.disabled) return;
  activate.disabled = true;
  try {
    await send('activate', { context });
    context = '';
    activate.hidden = true;
    result.textContent = 'نجح التفعيل وبدأ الاشتراك التجريبي. ما تغيّر أي حساب حقيقي.';
  } catch {
    result.textContent = 'ما تأكد التفعيل. تگدر تعيد الطلب بدون ما يبدأ اشتراك ثاني.';
  } finally {
    activate.disabled = false;
  }
});
