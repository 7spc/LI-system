'use strict';

const begin = document.getElementById('begin');
const result = document.getElementById('result');
let proof = window.location.hash.slice(1);
window.history.replaceState(null, '', '/setup');

begin.addEventListener('click', async () => {
  begin.disabled = true;
  const pendingProof = proof;
  proof = '';
  if (!/^[a-f0-9]{64}$/.test(pendingProof)) {
    result.textContent = 'رابط الإعداد مو صالح.';
    return;
  }
  try {
    const response = await fetch('/setup/exchange', {
      method: 'POST',
      credentials: 'omit',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ proof: pendingProof }),
    });
    if (!response.ok) throw new Error('setup unavailable');
    // The rehearsal ends here; do not store or display the restricted context.
    await response.json();
    result.textContent = 'فتحنا خطوة الإعداد فقط. الحساب والاشتراك بعدهم مو مفعّلين.';
  } catch {
    result.textContent = 'تعذّر فتح الإعداد. ما صار تفعيل للحساب أو الاشتراك.';
  }
});
