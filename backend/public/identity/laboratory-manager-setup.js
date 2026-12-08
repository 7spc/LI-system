'use strict';

const form = document.querySelector('#manager-setup');
const button = form.querySelector('button');
const status = document.querySelector('#setup-status');
const parts = new URLSearchParams(location.hash.slice(1));
history.replaceState(null, '', location.pathname);

const reference = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
const kind = { case: reference, challenge: reference, proof: /^[a-f0-9]{64}$/ };
const fields = new Map();
for (const [key, pattern] of Object.entries(kind)) {
    const value = parts.getAll(key);
    if (value.length === 1 && pattern.test(value[0])) fields.set(key, value[0]);
    parts.delete(key);
}
if (fields.size !== 3) {
    status.textContent = 'رابط الإعداد غير صالح.';
} else {
    button.disabled = false;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        button.disabled = true;
        const body = new URLSearchParams(new FormData(form));
        for (const [key, value] of fields) body.set(key, value);
        try {
            const reply = await fetch(form.action, {
                method: 'POST', headers: { Accept: 'application/json' }, body, redirect: 'error',
            });
            if (reply.ok && (await reply.json()).redeemed === true) {
                status.textContent = 'استُخدم الرمز. ما تفعل الحساب أو الاشتراك.';
                return;
            }
        } catch {
            // No link or proof is logged, embedded in the DOM, or put in a URL.
        } finally {
            fields.clear();
        }
        status.textContent = 'ما تم بدء الإعداد. إذا انتهت صلاحية الرابط أو سبق استخدامه، ما راح يشتغل مرة ثانية.';
    });
}
