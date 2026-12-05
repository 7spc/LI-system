'use strict';

const tiers = Object.freeze({
  bronze: 'البرونزية', silver: 'الفضية', gold: 'الذهبية', platinum: 'البلاتينية', diamond: 'الماسية',
});
const terms = Object.freeze({ monthly: 'شهري', yearly: 'سنوي' });

function initial() {
  return { phase: 'review', tier: null, term: null, startsAt: null };
}

function approve(state, input) {
  if (state.phase !== 'review') return state;
  if (input.licence !== true || input.authority !== true
    || !Object.hasOwn(tiers, input.tier) || !Object.hasOwn(terms, input.term)) {
    throw new Error('كمّل التحقق واختَر الباقة والمدة.');
  }
  return { phase: 'pending_setup', tier: input.tier, term: input.term, startsAt: null };
}

function activate(state, input, clock) {
  if (state.phase === 'active') return state;
  if (state.phase !== 'pending_setup' || input.password !== true || input.mfa !== true) {
    throw new Error('التفعيل يحتاج موافقة وإعداد كلمة المرور والتحقق بخطوتين.');
  }
  return { ...state, phase: 'active', startsAt: clock().toISOString() };
}

function bind(document) {
  const review = document.getElementById('decision');
  const setup = document.getElementById('activation');
  const status = document.getElementById('notice');
  const date = new Intl.DateTimeFormat('ar-IQ', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Baghdad' });
  const phases = { review: 'بانتظار المراجعة', pending_setup: 'مقبول بانتظار التفعيل', active: 'نشط (محاكاة)' };
  let state = initial();
  function set(id, value) { document.getElementById(id).textContent = value; }
  function render() {
    set('state', phases[state.phase]);
    set('selected-tier', tiers[state.tier] ?? 'ما مختارة');
    set('selected-term', terms[state.term] ?? 'ما مختارة');
    set('starts', state.startsAt ? date.format(new Date(state.startsAt)) : 'ما بدأ');
    for (const element of review.elements) element.disabled = state.phase !== 'review';
    setup.hidden = state.phase === 'review';
    // Keep the simulated retry available to show that it cannot restart the clock.
    setup.querySelector('button').textContent = state.phase === 'active' ? 'محاكاة إعادة المحاولة' : 'محاكاة التفعيل';
  }
  review.addEventListener('submit', event => {
    event.preventDefault();
    try {
      const form = new FormData(review);
      state = approve(state, {
        licence: form.has('licence'), authority: form.has('authority'),
        tier: form.get('tier'), term: form.get('term'),
      });
      status.textContent = 'تسجّلت الموافقة بالمعاينة فقط. الاشتراك بعده ما بدأ.';
      render();
      setup.querySelector('input').focus();
    } catch (error) {
      status.textContent = error.message;
    }
  });
  setup.addEventListener('submit', event => {
    event.preventDefault();
    try {
      const form = new FormData(setup);
      const before = state;
      state = activate(state, { password: form.has('password'), mfa: form.has('mfa') }, () => new Date());
      status.textContent = state === before
        ? 'إعادة المحاولة ما غيّرت تاريخ البداية.'
        : 'بدأت المدة في المحاكاة. ما اتغيّر أي حساب أو اشتراك حقيقي.';
      render();
    } catch (error) {
      status.textContent = error.message;
    }
  });
  document.getElementById('reset').addEventListener('click', () => {
    review.reset();
    setup.reset();
    state = initial();
    status.textContent = 'رجعت المعاينة لحالة المراجعة.';
    render();
    review.querySelector('input').focus();
  });
  render();
}

if (typeof module !== 'undefined') module.exports = { initial, approve, activate };
if (typeof document !== 'undefined') bind(document);
