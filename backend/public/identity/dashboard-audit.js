import { $, t, el, box, btn, icon, empty, heading, clock, choose } from './dashboard-ui.js';

const labels = () => ({
    'registration.review_queue.viewed': t('فتح قائمة الطلبات','Review queue viewed'),
    'registration.approval_candidate.viewed': t('فتح طلب للمراجعة','Application viewed'),
    'registration.evidence.attested': t('تسجيل نتيجة التحقق','Checks recorded'),
    'registration.application.approved': t('الموافقة على طلب مختبر','Application approved'),
    'registration.application.invalidated': t('إلغاء اعتماد الموافقة','Approval invalidated'),
    'registration.application.rejected': t('رفض طلب مختبر','Application rejected'),
    'registration.manager_setup.activated': t('تفعيل مختبر ومدير جديد','New manager activated'),
    'registration.manager_setup.existing_activated': t('ربط مختبر بمدير حالي','Existing manager linked'),
    'registration.subscription.renewed': t('تجديد اشتراك','Subscription renewed'),
    'registration.subscription.conflict': t('تعارض في التجديد','Renewal conflict'),
    'registration.subscription.denied': t('رفض صلاحية التجديد','Renewal denied'),
    'invitation.created': t('إنشاء دعوة','Invitation created'),
    'invitation.renewed': t('تجديد دعوة','Invitation renewed'),
    'invitation.accepted': t('قبول دعوة','Invitation accepted'),
    'laboratory.invitation.cancelled': t('إلغاء دعوة موظف','Staff invitation cancelled'),
    'laboratory.staff.pause': t('إيقاف موظف','Staff access paused'),
    'laboratory.staff.resume': t('إعادة تفعيل موظف','Staff access restored'),
    'laboratory.staff.reports': t('تحديث صلاحيات موظف','Staff permissions updated'),
    'laboratory.deputy.granted': t('تعيين نائب للمدير','Deputy appointed'),
    'laboratory.deputy.removed': t('سحب صلاحية النائب','Deputy access removed'),
    'laboratory.team.granted': t('منح قراءة ملخّص الفريق','Team summary enabled'),
    'laboratory.team.removed': t('سحب قراءة ملخّص الفريق','Team summary removed'),
    'laboratory.invitations.granted': t('منح قراءة ملخّص الدعوات','Invitation summary enabled'),
    'laboratory.invitations.removed': t('سحب قراءة ملخّص الدعوات','Invitation summary removed'),
    'laboratory.team.write_denied': t('منع تعديل الفريق','Team change denied'),
    'laboratory.team.read_denied': t('منع قراءة الفريق','Team read denied'),
    'laboratory.roster.viewed': t('عرض قائمة الفريق','Roster viewed'),
    'laboratory.directory.viewed': t('عرض دليل الموظفين','Directory viewed'),
    'laboratory.access.viewed': t('مراجعة الصلاحيات الشخصية','Personal access viewed'),
    'platform.geography.viewed': t('تصفّح دليل المناطق','Area directory viewed'),
    'platform.audit.viewed': t('قراءة سجل التدقيق','Audit log read'),
    'platform.audit.denied': t('منع قراءة سجل التدقيق','Audit read denied'),
    'platform.audit.invalid': t('طلب تدقيق غير صالح','Invalid audit request')
});
const categories = () => ({
    all:t('كل الحركات','All events'), registration:t('تسجيل المختبرات','Registration'),
    team:t('الفريق والصلاحيات','Team & permissions'), subscription:t('الاشتراكات','Subscriptions'),
    access:t('عمليات الاطلاع','Access'), denied:t('محاولات مرفوضة','Denied requests')
});
let dispose;
export function clearAudit() {
    dispose?.();
    dispose = null;
}
const csrf = () => $('#account > form[action="/platform/sign-out"] input[name="_token"]').value;
const post = (route, body, signal) => fetch('/api/v1/' + route, {
    method:'POST', credentials:'same-origin', cache:'no-store', redirect:'error', signal,
    headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf()},
    body: JSON.stringify(body)
});
function challenge() {
    const code = el('input');
    code.inputMode = 'numeric';code.maxLength = 6;code.pattern = '[0-9]{6}';
    code.autocomplete = 'one-time-code';code.required = true;
    const submit = el('button','primary',t('تحقّق','Verify'));
    const hint = el('span','sub');
    hint.setAttribute('role','alert');
    const form = el('form','audit-verify',el('label','',t('رمز تطبيق المصادقة','Authenticator code'),code),submit,hint);
    form.onsubmit = async event => {
        event.preventDefault();
        if (submit.disabled) return;
        submit.disabled = true;
        const body = {code:code.value};
        code.value = '';
        try {
            const r = await post('auth/mfa/challenge', body, AbortSignal.timeout(10000));
            // Reacquire CSRF and all server state after session rotation.
            if (r.ok || [401,419].includes(r.status)) {location.reload();return;}
            hint.textContent = r.status === 429 ? t('انتظر دقيقة.','Wait a minute.') :
                t('تعذّر التحقق. جرّب رمزاً جديداً.','Verification failed. Try a fresh code.');
        } catch {hint.textContent = t('أعد تحميل الصفحة وحاول مجدداً.','Reload and retry.');}
        submit.disabled = false;code.focus();
    };
    return box('',empty(t('جدّد التحقق لفتح السجل','Verify again to open the log'),
        t('تنتهي مهلة الاطلاع بعد خمس دقائق.','Access lasts five minutes.'),'security'),form);
}
function row(item, names, title, families) {
    const {event, family, at, actor, target, ref, laboratory} = item;
    if (!Object.hasOwn(title,event) || !Object.hasOwn(families,family) || !Number.isSafeInteger(at)
        || ![actor,target,ref].every(x=>x === null || /^[A-F0-9]{12}$/.test(x))
        || !ref || (laboratory !== null && !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(laboratory))) throw new Error();
    const when = el('time','sub',clock(at,{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit',second:'2-digit'}));
    when.dateTime = new Date(at*1000).toISOString();
    const label = laboratory ? names.get(laboratory) ?? t('مختبر مفعّل','Activated lab') : t('المنصة','Platform');
    const detail = el('details','audit-detail',el('summary','', t('المراجع','References')));
    for (const [key,value] of [[t('الحركة','Event'),ref],[t('المنفّذ','Actor'),actor],
        [t('الهدف','Target'),target],[t('طلب المختبر','Lab application'),laboratory]]) {
        if (value) detail.append(box('',el('span','sub',key),el('bdi','ref',value)));
    }
    return el('li','audit-row',box('audit-what',el('span','audit-tag '+family,families[family]),
        box('',el('strong','',title[event]),when)),el('bdi','audit-lab',label),detail);
}

export function auditPanel(data) {
    const names = new Map([...data.rows.filter(r=>r.phase==='active'),...data.additional].map(r=>[r.id,r.name]));
    const families = categories(), title = labels();
    const panel = el('section','panel audit-panel');
    const results = box('audit-results');
    const status = el('p','sub');
    status.tabIndex = -1;status.setAttribute('role','status');
    let controller, expiry, history = [];
    function stop() {
        controller?.abort();controller = null;clearTimeout(expiry);
        results.replaceChildren();results.removeAttribute('aria-busy');status.textContent = '';
    }
    dispose = () => {stop();history = [];panel.replaceChildren();};
    const changed = () => {stop();history = [];status.textContent = t('اضغط عرض لتطبيق الخيارات.','Select Show to apply filters.');};
    const select = (key, label, choices, value) => {
        const node = choose(label,choices,value,changed);
        node.id = 'audit-'+key;
        return node;
    };
    const family = select('family',t('نوع الحركة','Category'),Object.entries(families),'all');
    const days = select('days',t('الفترة','Period'),[['1',t('اليوم','Today')],['7',t('آخر ٧ أيام','Last 7 days')],
        ['30',t('آخر ٣٠ يوماً','Last 30 days')]],'7');
    const lab = select('lab',t('المختبر','Laboratory'),[['',t('كل المختبرات والمنصة','All labs and platform')],
        ...[...names].map(([k,v])=>[k,v+' · '+k.slice(-6)])],'');
    const apply = el('button','primary',t('عرض','Show'));
    const reset = btn(t('إعادة ضبط','Reset'),()=>{family.value='all';days.value='7';lab.value='';load([]);});
    const filters = el('form','audit-filters',...[family,days,lab].map(node=>el('label','',node.title,node)),apply,reset);
    filters.onsubmit = event=>{event.preventDefault();load([]);};
    panel.append(heading(t('الحركات الإدارية','Administrative events'),icon('security')),
        el('p','sub',t('الأحدث أولاً بتوقيت بغداد. كل قراءة تُسجّل، ومراجع الأشخاص مختصرة لكل مختبر.',
            'Newest first in Baghdad time. Each read is logged. People have separate references per lab.')),
        filters,status,results);
    function lock() {
        stop();history = [];results.append(challenge());
    }
    async function load(cursors, focus = true) {
        stop();
        if (document.hidden) return;
        const query = {family:family.value,days:Number(days.value)};
        if (lab.value) query.laboratory = lab.value;
        if (cursors.length) query.cursor = cursors.at(-1);
        const sent = performance.now();
        const call = new AbortController();
        controller = call;
        const timer = setTimeout(()=>call.abort(),10000);
        status.textContent = t('جارٍ التحقق من الصلاحية…','Checking access…');
        results.setAttribute('aria-busy','true');
        try {
            const response = await post('platform/audit',query,call.signal);
            if (controller !== call) return;
            if ([401,419].includes(response.status)) {location.replace('/platform/sign-in');return;}
            if (response.status===403 && response.headers.get('X-LI-Step-Up')==='required') {lock();return;}
            if (!response.ok) {
                history = [];
                status.textContent = response.status===403 ? t('صلاحية الاطلاع غير متاحة.','Audit access unavailable.') :
                    response.status===429 ? t('طلبات كثيرة. انتظر دقيقة.','Too many requests. Wait a minute.') :
                    t('تعذّر فتح السجل. أعد المحاولة من البداية.','Cannot open the log. Retry from the start.');
                return;
            }
            const page = await response.json();
            if (controller !== call) return;
            if (!Array.isArray(page.rows) || page.rows.length>20 || !Number.isInteger(page.validFor)
                || !Number.isInteger(page.asOf) || (page.next!==null && typeof page.next!=='string')) throw new Error();
            const remaining = page.validFor*1000 - (performance.now()-sent);
            if (remaining <= 0) {lock();return;}
            expiry = setTimeout(lock,Math.min(300000,remaining));
            const list = el('ol','audit-list',...page.rows.map(item=>row(item,names,title,families)));
            history = cursors;
            const number = String(history.length+1);
            status.textContent = t('صفحة '+number+' · '+page.rows.length+' حركة','Page '+number+' · '+page.rows.length+' events');
            results.append(page.rows.length ? list : empty(t('لا توجد حركات','No events'),
                t('جرّب فترة أطول أو مختبراً آخر.','Try another period or lab.'),'activity'));
            const controls = box('quick');
            if (history.length) controls.append(btn(t('الأحدث','Latest'),()=>load([])),
                btn(t('السابق','Previous'),()=>load(history.slice(0,-1))));
            if (page.next) controls.append(btn(t('حركات أقدم','Older events'),()=>load([...history,page.next]),'primary audit-older'));
            if (controls.childElementCount) results.append(controls);
        } catch {
            if (controller !== call) return;
            results.replaceChildren();status.textContent = t('تعذّر تحميل السجل. حاول مجدداً.','Log unavailable. Try again.');
        } finally {
            clearTimeout(timer);
            if (controller === call) {
                controller = null;results.removeAttribute('aria-busy');
                if (focus) status.focus();
            }
        }
    }
    load([],false);
    return panel;
}
