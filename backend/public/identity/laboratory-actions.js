import { $, t, el, box, dateTime } from './dashboard-ui.js';
import { permissionOption } from './laboratory-panels.js';

export async function send(url, method = 'GET', payload = null) {
    const controller = new AbortController();
    const timer = setTimeout(()=>controller.abort(),13000);
    const options = {credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,
        headers:{Accept:'application/json'}};
    try {
        if (payload !== null) {
            const token = await fetch('/api/v1/auth/csrf',options);
            if (!token.ok) throw token;
            options.headers['X-CSRF-TOKEN'] = (await token.json()).csrf_token;
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(payload);
        }
        const response = await fetch(url,{...options,method});
        if (!response.ok) throw response;
        if (response.status===204) return null;
        const packet=await response.json();
        if (response.headers.has('X-LI-Term-End')) {
            packet.termEnd=Number(response.headers.get('X-LI-Term-End'));
            packet.termSoon=response.headers.get('X-LI-Term-Soon')==='1';
        }
        return packet;
    } finally {
        clearTimeout(timer);
    }
}

export function errorText(error) {
    const labels = {
        401:t('انتهت الجلسة. سجّل الدخول مجدداً.','Your session expired. Sign in again.'),
        403:t('تغيّر وصولك للمختبر أو تحتاج تسجّل الدخول مجدداً.','Your access changed or you need to sign in again.'),
        404:t('الخدمة غير متاحة لهذا المختبر.','Unavailable for this laboratory.'),
        409:t('تغيّرت البيانات أو توجد عضوية أو دعوة مسبقاً. راجع القائمة المحدّثة.','The data changed or a membership or invitation already exists. Check the refreshed list.'),
        419:t('انتهت صلاحية الطلب. حدّث الصفحة.','Request expired. Refresh the page.'),
        422:t('تحقّق من البيانات والرمز وحاول مجدداً.','Check the input and code, then try again.'),
        429:t('طلبات كثيرة. انتظر دقيقة.','Too many requests. Wait a minute.')
    };
    return labels[error.status] || t('تعذّر تأكيد النتيجة. حدّث البيانات قبل إعادة المحاولة.','Could not confirm the outcome. Refresh before retrying.');
}

export function editor(endpoint, onUpdate) {
    const dialog=$('#action'), form=$('#team-form'), fields=$('#action-fields'), error=$('#action-error');
    let selection, busy=false;
    const dismiss = ()=>{ if (!busy) dialog.close(); };
    $('#dismiss').onclick=$('#close-action').onclick=dismiss;
    dialog.addEventListener('cancel',e=>{if (busy) e.preventDefault();});
    dialog.addEventListener('close',()=>{fields.replaceChildren();selection=null;error.textContent='';});
    function open(key, row) {
        if (busy || dialog.open) return;
        const labels = {
            invite:[t('دعوة موظف','Invite employee'),t('إرسال الدعوة','Send invitation')],
            reports:[t('صلاحيات الموظف','Employee permissions'),t('حفظ الصلاحيات','Save permissions')],
            pause:[t('إيقاف وصول الموظف','Pause employee access'),t('تأكيد الإيقاف','Confirm pause')],
            resume:[t('استئناف الوصول','Restore access'),t('تأكيد الاستئناف','Restore access')],
            cancel:[t('إلغاء دعوة الموظف','Cancel invitation'),t('تأكيد الإلغاء','Confirm cancellation')]
        };
        selection = {key,row};
        $('#action-heading').textContent=labels[key][0];
        $('#confirm-action').textContent=labels[key][1];
        $('#confirm-action').classList.toggle('destructive',['pause','cancel'].includes(key));
        fields.replaceChildren();
        if (key==='invite') {
            const email=el('input');
            Object.assign(email,{type:'email',dir:'ltr',required:true,autocomplete:'off',id:'staff-email',
                name:'email',maxLength:76,placeholder:'employee@example.test'});
            fields.append(el('label','form-field',t('بريد الموظف التجريبي','Test employee email'), email),
                el('p','sub',t('استخدم بريداً ينتهي بـ ‎@example.test‎. تصل الدعوة إلى صندوق التجربة فقط وتبقى ٢٤ ساعة.',
                    'Use an @example.test address. The invitation goes to the private test inbox and lasts 24 hours.')),
                el('p','access-note',t('يبدأ الموظف بصلاحية دخول المختبر فقط. بعد القبول تقدر تضيف صلاحيات عرض الإحصائيات.',
                    'Employees start with workspace access only. You can add summary permissions after acceptance.')));
        } else if (key==='cancel') {
            fields.append(el('bdi','staff-email',row.id.slice(-8)),el('span','sub',dateTime(row.expires)),
                el('p','access-note',t('راح يتوقف رابط هذه الدعوة فوراً.','The link will stop working immediately.')));
        } else {
            fields.append(el('bdi','staff-email',row.email));
            if (key==='reports') {
                fields.append(el('p','sub',t('تُطبّق الصلاحيات على هذا المختبر فقط.','These permissions apply to this laboratory only.')),
                    permissionOption('deputy',t('مدير فرعي · دليل الفريق والإحصائيات للقراءة فقط، دون إنشاء حسابات أو تفويض.',
                        'Deputy manager · read-only directory and both summaries. Cannot create accounts or delegate.'),row.deputy),
                    permissionOption('team',t('أعداد الفريق والمنضمين دون الأسماء.','Team size and recent joins without names.'),row.team),
                    permissionOption('invitations',t('الأعداد ونسبة القبول دون روابط أو بريد.','Totals and acceptance rate without links or email.'),row.invitations),
                    el('p','access-note',t('يحتاج الموظف يسجّل الدخول من جديد بعد التعديل. ما يحصل على صلاحية إنشاء الحسابات.',
                        'The employee must sign in again after changes. These permissions never allow creating accounts.')));
            } else {
                fields.append(el('p','access-note',key==='pause' ?
                    t('راح يتوقف الدخول إلى هذا المختبر وتُسحب صلاحيات المدير الفرعي والإحصائيات. باقي المختبرات ما تتأثر.',
                        'Access to this lab will stop and deputy and report permissions will be removed. Other labs are unaffected.') :
                    t('يقدر الموظف يدخل بعد تسجيل دخول جديد، بصلاحية دخول المختبر فقط.',
                        'After a new sign-in the employee will have basic workspace access only.')));
            }
        }
        dialog.showModal();
        (fields.querySelector('input') || $('#dismiss')).focus();
    }

    form.addEventListener('submit',async event=>{
        event.preventDefault();
        if (busy || !selection) return;
        const {key,row}=selection, input = new FormData(form);
        const id=encodeURIComponent(row.id || '');
        let url=endpoint+'/members/'+id;
        let body={action:key,version:row.version,confirm:true};
        if (key==='invite') {
            url=endpoint+'/invitations';
            body={email:input.get('email').trim(),revision:row.issued,confirm:true};
            if (!/^[a-z0-9][a-z0-9._+\-]{0,62}@example\.test$/i.test(body.email)) {
                error.textContent=t('استخدم بريداً تجريبياً ينتهي بـ ‎@example.test‎.','Use an @example.test address.');
                return;
            }
        } else if (key==='reports') {
            body.deputy=input.has('deputy');
            body.team=input.has('team');body.invitations=input.has('invitations');
        } else if (key==='cancel') {
            url=endpoint+'/invitations/'+id+'/cancel';body={version:row.version,confirm:true};
        }
        busy=true;error.textContent='';
        for (const item of form.elements) item.disabled=true;
        try {
            if (input.has('code')) await send('/api/v1/auth/mfa/challenge','POST',{code:input.get('code')});
            const result=await send(url,'POST',body);
            dialog.close();
            const messages={
                invite:t('أُنشئت الدعوة في صندوق التجربة. رمز المطابقة ','Invitation queued for the test inbox. Reference ')+(result?.id || '').slice(-8),
                reports:t('حُفظت الصلاحيات. يحتاج الموظف إلى تسجيل دخول جديد.','Permissions saved. The employee must sign in again.'),
                pause:t('توقف وصول الموظف لهذا المختبر.','Employee access paused.'),
                resume:t('عاد الوصول الأساسي للمختبر.','Basic access restored.'),
                cancel:t('أُلغيت الدعوة.','Invitation cancelled.')
            };
            await onUpdate(messages[key],key);
        } catch (failure) {
            const stale=failure.headers?.get('X-LI-Step-Up')==='required';
            if (stale && !input.has('code')) {
                const code=el('input');
                Object.assign(code,{id:'step-code',name:'code',autocomplete:'one-time-code',required:true,maxLength:64,dir:'ltr'});
                fields.append(el('label','form-field',t('أدخل رمز التحقق الجديد للمتابعة','Enter a fresh verification code'),code));
            }
            if (stale || [422,429].includes(failure.status)) {
                error.textContent=stale ? t('يلزم تحقق جديد.','Fresh verification required.') : errorText(failure);
                if ($('#step-code')) $('#step-code').value='';
            } else {
                dialog.close();
                await onUpdate(errorText(failure),'retry');
            }
        } finally {
            busy=false;
            for (const item of form.elements) item.disabled=false;
            $('#step-code')?.focus();
        }
    });
    return open;
}
