import { $, t, el, box, btn, choose, dateTime, tiers, terms, heading, icon } from './dashboard-ui.js';

export const states = () => ({
    active:t('ساري','Current'), soon:t('ينتهي خلال ٧ أيام','Ends within 7 days'),
    expired:t('منتهي','Expired'), unavailable:t('غير متاح','Unavailable')
});
export const termBadge = s => el('span','status ' + (s.state === 'active' ? 'active' : s.state==='expired'?'expired':'held'),
    states()[s.state]);

export function subscription(row) {
    const s = row.subscription;
    const section = box('term-card',box('line',el('strong','',t('الاشتراك','Subscription')),termBadge(s)),
        el('small','sub',t('ينتهي بتوقيت بغداد','Ends in Baghdad time')),
        el('strong','end-date',dateTime(s.ends)));
    if (s.revision > 1) section.append(el('small','sub',t('آخر تجديد','Last renewal')+' · '+terms()[s.term]));
    if (s.state !== 'unavailable' && document.body.dataset.feed === 'local') {
        const renew = btn(t('تجديد الاشتراك','Renew subscription'),()=>renewal(row),'minor','refresh');
        renew.dataset.renew=row.id;
        if (row.phase==='active') renew.id='renew-subscription';
        section.append(renew);
    }
    return section;
}

function renewal(row) {
    if ($('#renew-dialog')) return;
    const s = row.subscription, requestId=crypto.randomUUID();
    const dialog = el('dialog','panel');
    dialog.id='renew-dialog';
    dialog.setAttribute('aria-labelledby','renew-title');
    const title = heading(t('تجديد الاشتراك','Renew subscription'), icon('plans'));
    title.querySelector('h2').id='renew-title';
    const period=choose(t('المدة الجديدة','New term'),Object.entries(terms()),s.term,()=>{});
    const field = el('input');
    Object.assign(field,{type:'text',inputMode:'numeric',pattern:'[0-9]{6}',maxLength:6,required:true,autocomplete:'one-time-code',dir:'ltr'});
    const confirm=el('input');
    Object.assign(confirm,{type:'checkbox',required:true});
    const message=el('p','renew-message');
    message.setAttribute('role','alert');
    const cancel=btn(t('إلغاء','Cancel'),()=>dialog.close());
    const save=el('button','primary',t('تأكيد التجديد','Confirm renewal'));
    save.type='submit';
    const form=el('form','',title,el('strong','',row.name+' · '+tiers()[row.tier]),el('bdi','ref',row.id),
        el('small','sub',t('نهاية المدة المسجّلة','Recorded end')+' · '+dateTime(s.ends)),
        el('label','',t('المدة الجديدة','New term'),period),
        el('p','sub',t('تُضاف المدة إلى نهاية الاشتراك الساري. إذا انتهى، تبدأ من وقت التجديد. تبقى الباقة نفسها.',
            'Time is added to the existing end, or starts at renewal if expired. The plan stays the same.')),
        el('label','',t('رمز تحقق جديد من ٦ أرقام','Fresh six-digit authenticator code'),field),
        el('label','line',confirm,t('أؤكد المختبر والمدة','I confirm the lab and term')),message,box('line',save,cancel));
    dialog.append(form);
    document.body.append(dialog);
    let busy=false;
    dialog.oncancel=event=>{ if (busy) event.preventDefault(); };
    dialog.onclose=()=>{field.value='';dialog.remove();};
    form.onsubmit=async event=>{
        event.preventDefault();
        if (busy || save.disabled) return;
        busy=true;
        save.disabled=period.disabled=cancel.disabled=field.disabled=confirm.disabled=true;
        const payload={term:period.value,revision:s.revision,requestId,code:field.value,confirm:confirm.checked};
        field.value='';
        message.textContent=t('جارٍ الحفظ…','Saving…');
        const controller=new AbortController();
        const timer=setTimeout(()=>controller.abort(),10000);
        let status=0;
        try {
            const result=await fetch('/api/v1/platform/subscriptions/'+encodeURIComponent(row.id)+'/renew',{
                method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,
                headers:{'Content-Type':'application/json', Accept:'application/json','X-CSRF-TOKEN':$('input[name="_token"]').value},
                body:JSON.stringify(payload)
            });
            status=result.status;
        } catch { /* A lost response may have committed. Reconcile from the ledger. */ }
        finally { clearTimeout(timer);busy=false; }
        if (status===204) {
            dialog.close();
            document.dispatchEvent(new Event('subscription-saved'));
            return;
        }
        cancel.disabled=false;
        if ([403,422,429].includes(status)) {
            save.disabled=period.disabled=field.disabled=confirm.disabled=false;
            message.textContent=status===429?t('انتظر قليلاً قبل إعادة المحاولة.','Wait before retrying.'):
                t('تحقّق من صلاحيتك واستخدم رمزاً جديداً.','Check access and use a new code.');
            field.focus();
            return;
        }
        message.textContent=status===409?t('تغيّر الاشتراك أو تعذّر تجديده. حدّث البيانات.','Subscription changed or unavailable. Refresh first.'):
            t('تعذّر تأكيد النتيجة. حدّث اللوحة وتحقّق من تاريخ الانتهاء قبل أي محاولة أخرى.',
                'Outcome uncertain. Refresh and check the end date before trying again.');
        cancel.textContent=t('إغلاق وتحديث','Close and refresh');
        cancel.onclick=()=>$('#refresh').click();
        cancel.focus();
    };
    dialog.showModal();
    period.focus();
}
