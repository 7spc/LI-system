'use strict';
const panels = ['login','challenge','enroll','confirm','account'];
const notice = document.getElementById('notice');
function show(id) {
  panels.forEach(name => { document.getElementById(name).hidden = name !== id; });
  document.querySelectorAll('input[type=password]').forEach(input => { input.value = ''; });
  const field = document.querySelector(`#${id} input:not([type=hidden])`);
  if (field) field.focus();
}
function tell(message, error = false) {
  notice.textContent = message;
  notice.className = `alert ${error ? 'alert-danger' : 'alert-info'}`;
}

document.querySelectorAll('[data-panel]').forEach(button => button.addEventListener('click',() => show(button.dataset.panel)));
document.getElementById('clear-recovery').addEventListener('click',() => {
  document.getElementById('recovery-codes').textContent = ''; document.getElementById('recovery-box').hidden = true;
  document.getElementById('dashboard-link').hidden = false;
});
document.querySelectorAll('form[data-endpoint]').forEach(form => {
 form.addEventListener('submit',async event => {
  event.preventDefault();
  const button = form.querySelector('button'); button.disabled = true; form.setAttribute('aria-busy','true');
  const data = Object.fromEntries(new FormData(form));
  delete data._token;
  if (form.id === 'challenge') document.getElementById('challenge-code').value = '';
  const controller = new AbortController(); const timer = setTimeout(() => controller.abort(),15000);
  try {
    const csrf = await fetch('/api/v1/auth/csrf',{credentials:'same-origin',headers:{Accept:'application/json'},signal:controller.signal});
    if (!csrf.ok) throw new Error('تعذر بدء الجلسة. أعد المحاولة.');
    const token = (await csrf.json()).csrf_token;
    const response = await fetch(`/api/v1/${form.dataset.endpoint}`,{method:'POST',credentials:'same-origin',signal:controller.signal,headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token},body:JSON.stringify(data)});
    const result = response.status === 204 ? {} : await response.json();
    if (!response.ok) {
      const messages = {401:'انتهت الجلسة. سجّل الدخول مجدداً.',403:'العملية غير مسموحة. قد تحتاج إلى تحقق جديد بخطوتين.',409:'الحساب أو العضوية موجودة، أو العملية أُنجزت سابقاً.',419:'انتهت صلاحية الطلب. أعد المحاولة.',422:'تحقق من المعلومات والرموز وسياسة كلمة المرور.',429:'محاولات كثيرة. انتظر قليلاً قبل المحاولة.',500:'تعذر إكمال العملية. حاول لاحقاً.',503:'الخدمة غير جاهزة حالياً.'};
      throw new Error(messages[response.status] || 'تعذر إكمال العملية.');
    }
    tell('تمت العملية بنجاح.');
    if (form.id === 'login') show(result.mfa_enrolled ? 'challenge' : 'enroll');
    if (form.id === 'enroll') { document.getElementById('mfa-secret').textContent = result.secret; show('confirm'); }
    if (form.id === 'confirm') { document.getElementById('mfa-secret').textContent = ''; document.getElementById('recovery-codes').textContent = result.recovery_codes.join('\n'); document.getElementById('recovery-box').hidden = false; show('account'); }
    if (form.id === 'challenge') { document.getElementById('dashboard-link').hidden = false; show('account'); }
    if (form.id === 'logout') { location.replace(location.pathname); }
  } catch(error) { tell(error.name === 'AbortError' ? 'انتهت مهلة الاتصال. تحقق من الاتصال قبل المحاولة.' : error.message,true); }
  finally { clearTimeout(timer); button.disabled = false; form.removeAttribute('aria-busy'); form.querySelectorAll('input[type=password]').forEach(input => { input.value = ''; }); }
 });
 const button = form.querySelector('button');
 button.disabled = false;
});
