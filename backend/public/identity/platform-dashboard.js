import { $, t, en, el, box, btn, icon, empty, heading, dateTime, clock, titleFor, normalize, phases, reviewable, numbered } from './dashboard-ui.js';
import { geography, planList, growth, revenue } from './dashboard-insights.js';
import { blank, caseList, summary } from './dashboard-cases.js';

const root = document.documentElement;
const source = document.body.dataset.feed;
const local = source === 'local';
const demo = source === 'preview';
const nav = [...document.querySelectorAll('[data-tab]')];
const view = $('#view'), search = $('#q'), bell = $('#bell'), alerts = $('#alerts');
const mobile = matchMedia('(max-width: 760px)');
const dataTabs = ['home','requests','labs','plans','chart','income','activity','search'];
let tab, state = blank(), data = null, period = 'month', amount = demo ? '50000' : '';
let inFlight = null, paused = false, lastInteraction = Date.now(), lastRead = 0;
let notificationSeen = new Set(), problem = '', previous = '';
function pref(key, value) {
    try {
        if (value === undefined) return localStorage.getItem('li.appearance.' + key);
        localStorage.setItem('li.appearance.' + key,value);
    } catch { /* Appearance also works when storage is disabled. */ }
}
function theme(dark) {
    root.dataset.theme = dark ? 'dark':'light';
    $('#theme').replaceChildren(icon(dark ? 'sun' : 'moon'));
    titleFor($('#theme'), dark ? t('الوضع النهاري','Light mode') : t('الوضع الليلي','Dark mode'));
}
function translate(lang) {
    root.lang = lang; root.dir = en() ? 'ltr' : 'rtl';
    for (const node of document.querySelectorAll('[data-en]')) {
        node.dataset.ar ??= node.textContent;node.textContent = en() ? node.dataset.en : node.dataset.ar;
    }
    nav.forEach(node => titleFor(node,node.querySelector('span').textContent));
    $('#language').textContent = t('EN','ع');
    titleFor($('#language'),t('English','العربية'));
    search.placeholder = t('ابحث عن مختبر أو رقم طلب','Find a lab or application');
    titleFor(search,t('بحث شامل','Global search'));
    titleFor(bell,t('الإشعارات','Notifications'));
    titleFor($('#show-menu'),t('فتح القائمة','Open navigation'));
    titleFor($('#hide-menu'),t('إغلاق القائمة','Close navigation'));
    if ($('#refresh')) titleFor($('#refresh'),t('تحديث البيانات','Refresh'));
    $('#today').textContent = clock(Date.now()/1000,{year:'numeric',month:'long',day:'numeric'});
    theme(root.dataset.theme === 'dark');
    collapse(document.body.classList.contains('narrow'));
}
function collapse(on) {
    document.body.classList.toggle('narrow',on);
    $('#fold').setAttribute('aria-expanded',String(!on));
    titleFor($('#fold'),on ? t('توسيع القائمة','Expand navigation') : t('طي القائمة','Collapse navigation'));
}
function menu(open) {
    const active = mobile.matches && open === true;
    $('#shade').hidden = !active;
    document.body.classList.toggle('menu-open',active);
    $('#surface').inert = active;
    $('#side').inert = !active && mobile.matches;
    $('#show-menu').setAttribute('aria-expanded',String(active));
    if (active) $('#hide-menu').focus();
    else if (mobile.matches && open !== undefined) $('#show-menu').focus();
}
function hideBell() {
    alerts.hidden = true;
    bell.setAttribute('aria-expanded','false');
}
function notice(message) {
    $('#notice').hidden = !message;
    $('#notice').textContent = message;
}
function go(next, options = {}) {
    if (!nav.some(a => a.dataset.tab === next) && next !== 'search') next = 'home';
    if (next === 'invite' && !demo) return;
    if (next !== 'search') search.value = '';
    tab = next; state = Object.assign(blank(),options);
    if (!$('#shade').hidden) menu(false);
    hideBell();
    if (tab !== 'search' && location.hash !== '#'+tab && location.protocol !== 'file:') {
        history.replaceState(null,'','#'+tab);
    }
    render();
    if (next !== 'search') {
        window.scrollTo(0,0);$('#title').focus({preventScroll:true});
    }
}
function openRow(row) {
    const section = reviewable(row) ? 'requests' : 'labs';
    const i = data.rows.filter(r => reviewable(row) === reviewable(r)).indexOf(row);
    go(section,{id:row.id,page:Math.floor(i/10)});
    if (matchMedia('(max-width: 980px)').matches) $('#case-detail')?.scrollIntoView();
}
function notifications() {
    const items = data?.rows.filter(r => r.phase !== 'active') || [];
    const unread = items.filter(r => !notificationSeen.has(r.id + r.phase));
    $('#bell i').hidden = !unread.length;
    const mark = btn(t('تمييز كمقروء','Mark read'),() => {
        notificationSeen = new Set(items.map(r => r.id + r.phase));notifications();bell.focus();
    },'link');
    alerts.replaceChildren(heading(t('الإشعارات','Notifications'),unread.length ? mark : ''));
    if (!items.length) alerts.append(el('p','sub',t('لا توجد إشعارات حالياً.','No notifications.')));
    for (const r of items.slice(0,8)) {
        const b = btn('',() => openRow(r),'alert-row');
        b.append(icon(unread.includes(r) ? 'bell' : 'check'),box('',el('strong','',r.name),el('small','sub',phases()[r.phase])));
        alerts.append(b);
    }
    if (items.length > 8) alerts.append(btn(t('عرض كل النتائج','See all results'),() => go('search'),'link'));
}
function audit(events) {
    const labels = {
        'registration.review_queue.viewed': t('عرض قائمة الطلبات','Viewed the review queue'),
        'registration.approval_candidate.viewed': t('فتح طلب للمراجعة','Opened an application'),
        'registration.evidence.attested': t('تسجيل نتيجة التحقق','Recorded verification'),
        'registration.application.rejected': t('رفض طلب','Rejected an application'),
        'identity.password_verified': t('تأكيد كلمة المرور','Verified password'),
        'identity.logout': t('تسجيل الخروج','Signed out'),
        'identity.sessions_revoked': t('إنهاء الجلسات','Ended sessions')
    };
    const panel = el('section','panel',heading(t('نشاط حسابي','My activity'),icon('security')),
        el('p','sub',t('آخر 15 عملية متاحة لحسابك بتوقيت بغداد.','Up to 15 recent actions on your account, Baghdad time.')));
    const list = el('ul','events');
    events.forEach(item => list.append(el('li','',icon('activity'),
        el('span','',labels[item.event] || t('نشاط إداري','Admin activity')),el('time','sub',dateTime(item.at)))));
    panel.append(list);
    if (!events.length) panel.append(el('p','',t('لا توجد عمليات متاحة.','No activity available.')));
    return panel;
}
function settings() {
    const dark = root.dataset.theme === 'dark';
    return el('section','panel',heading(t('تفضيلات العرض','Display settings')),
        box('quick',btn(dark ? t('الوضع النهاري','Light mode') : t('الوضع الليلي','Dark mode'),() => $('#theme').click(),'minor',dark ? 'sun':'moon'),
        btn(t('English','العربية'),() => $('#language').click()),btn(t('طباعة الصفحة','Print page'),() => window.print(),'minor','requests')));
}
function render() {
    const title = tab === 'search' ? t('بحث شامل','Global search') : nav.find(a => a.dataset.tab === tab)?.querySelector('span').textContent;
    $('#title').textContent = title;document.title = title + ' | LI-System';
    for (const a of nav) {
        if (a.dataset.tab === tab) a.setAttribute('aria-current','page'); else a.removeAttribute('aria-current');
    }
    $('#guide').hidden = !['plans','settings','income'].includes(tab) && source !== 'off';
    $('#account').hidden = local && !['home','settings'].includes(tab);
    $('#quick').hidden = local && !['home','requests','settings'].includes(tab);
    view.replaceChildren();
    if (tab === 'settings') {view.append(settings());return;}
    if (tab === 'invite' && demo) {
        view.append(box('panel',empty(t('تجديد دعوة مدير مختبر','Renew manager invitation'),
            t('تجديد الدعوات يتطلب جلسة إدارية في النظام المحلي.','Invitation renewal requires a local admin session.'),'invite')));return;
    }
    if (!data) {
        if (source === 'off') view.append(box('panel',empty(t('خدمات الإدارة','Administration'),
            t('المؤشرات غير متاحة في هذه البيئة. استخدم روابط الحساب المتاحة أدناه.',
                'Data is disabled here. Available account actions are below.'),'security')));
        else if (!problem) view.append(box('panel loading',t('جارٍ تحديث البيانات…','Loading dashboard…')));
        return;
    }
    const rows = data.rows;
    const plans = rows.filter(r => !reviewable(r));
    const mix = () => planList(plans,tier => go('plans',{tier,filters:true}));
    const graph = () => growth(rows,period,p => {period = p;render();$('.growth select')?.focus();});
    const map = () => geography(rows,place => go('search',{place,filters:true}));
    const toPhase = phase => go(['review','held'].includes(phase) ? 'requests' : 'labs',{phase,filters:true});
    if (tab === 'home') view.append(summary(rows,toPhase));
    if (['home','requests','labs','plans','search'].includes(tab)) {
        view.append(caseList(rows,tab,state,normalize(search.value),data.asOf,go,render,local && Boolean($('#queue'))));
    }
    if (tab === 'chart') {
        view.append(box('totals',numbered(t('طلبات الويب','Web submissions'),rows.length,'requests'),
            numbered(t('باقات معتمدة','Plans assigned'),plans.length,'plans'),
            numbered(t('تم التفعيل','Activated'),plans.filter(r => r.started).length,'labs')));
    }
    if (tab === 'home' || tab === 'chart') view.append(box('insights',graph(),map()));
    if (tab === 'plans' || tab === 'chart') view.append(mix());
    if (tab === 'income') view.append(revenue(rows,amount,v => {amount = v;}));
    if (tab === 'activity') view.append(audit(data.events));
    if (['home','chart','labs','plans'].includes(tab)) view.append(el('small','scope',
        t('يشمل طلبات الويب المؤكدة الحالية فقط. التفعيل لا يحدّد صلاحية الاشتراك.',
            'Current confirmed web applications only. Activation does not establish subscription validity.')));
}
function accept(packet) {
    if (!Array.isArray(packet.rows) || !Array.isArray(packet.events) || !Number.isInteger(packet.asOf)
        || (local && (packet.rows.length > 25 || packet.events.length > 15 || packet.rows.some(r =>
            !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(r.id) || !Object.hasOwn(phases(),r.phase)
            || typeof r.name !== 'string' || typeof r.province !== 'string' || !Number.isInteger(r.submitted))))) throw new Error();
    const changed = JSON.stringify([packet.rows,packet.events]);
    const update = previous !== changed;
    if (previous && update) $('#announce').textContent = t('تحدّثت بيانات اللوحة','Dashboard updated');
    previous = changed;data = packet;problem = '';notice('');
    $('#sync').textContent = (demo ? t('معاينة مستقلة','Standalone preview') : t('آخر تحديث','Updated')) + ' · ' + dateTime(data.asOf);
    const count = data.rows.filter(reviewable).length;
    $('#nav-count').textContent = String(count);$('#nav-count').hidden = !count;
    if (update) {
        notifications();
        if (!['settings','income'].includes(tab) || !view.childElementCount) render();
    }
}
function clearFeed() {
    previous = ''; data = null;notificationSeen.clear();search.value = '';
    $('#sync').textContent = '';$('#nav-count').hidden = true;
    view.replaceChildren();hideBell();notifications();
}
async function refresh() {
    if (!local || inFlight || paused || (document.hidden && lastRead > 0)) return;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(),10000);
    inFlight = controller; lastRead = Date.now();
    $('#refresh').disabled = true;
    try {
        const response = await fetch('/api/v1/platform/dashboard',{credentials:'same-origin',cache:'no-store',
            redirect:'error',signal:controller.signal,headers:{Accept:'application/json'}});
        if ([401,403,419].includes(response.status)) {
            paused = true;clearFeed();location.replace('/platform/sign-in');return;
        }
        if (!response.ok) throw new Error();
        const packet = await response.json();
        if (controller === inFlight) accept(packet);
    } catch (error) {
        if (controller !== inFlight) return;
        if (error instanceof ReferenceError || error instanceof TypeError) {
            const line = String(error.stack).match(/(?:dashboard[-a-z]*|platform-dashboard)\.js:\d+:\d+/)?.[0];
            if (line) console.error('Dashboard unavailable', error.name, line);
        }
        clearFeed();paused = true;
        problem = navigator.onLine ? t('تعذّر عرض البيانات. اضغط زر التحديث لإعادة المحاولة.','Unable to load. Use Refresh to retry.')
            : t('انقطع الاتصال. أعد التحديث عند عودته.','Offline. Refresh when reconnected.');
        notice(problem);
    } finally {
        clearTimeout(timeout);
        if (controller === inFlight) {inFlight = null;$('#refresh').disabled = false;}
    }
}

function refreshIfActive() {
    if (Date.now() - lastRead > 29000 && Date.now() - lastInteraction < 90000 && !document.hidden
        && !$('#account details')?.open && !view.contains(document.activeElement) && alerts.hidden) refresh();
}
$('#theme').onclick = () => {theme(root.dataset.theme !== 'dark');pref('theme',root.dataset.theme);if (tab === 'settings') render();};
$('#language').onclick = () => {
    translate(t('en','ar'));pref('language',root.lang);notifications();render();
};
$('#fold').onclick = () => {collapse(!document.body.classList.contains('narrow'));pref('fold',String(document.body.classList.contains('narrow')));};
$('#show-menu').onclick = () => menu(true);
$('#hide-menu').onclick = $('#shade').onclick = () => menu(false);
mobile.addEventListener('change',() => menu());
document.addEventListener('keydown',event => {
    lastInteraction = Date.now();
    if (event.key === 'Escape') {
        if (!alerts.hidden) {hideBell();bell.focus();}
        else if (!$('#shade').hidden) menu(false);
        else if (tab === 'search') go('home');
    }
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && !search.disabled) {
        event.preventDefault();menu(false);hideBell();search.focus();search.select();
    }
});
document.addEventListener('pointerdown',e => {
    lastInteraction = Date.now();
    if (!alerts.contains(e.target) && !bell.contains(e.target)) hideBell();
});
bell.onclick = () => {
    alerts.hidden = !alerts.hidden;
    bell.setAttribute('aria-expanded',String(!alerts.hidden));
    if (!alerts.hidden) {notifications();alerts.querySelector('button')?.focus();}
};
search.oninput = () => {
    const term = normalize(search.value);
    if (tab !== 'search' && term) {tab = 'search';state = blank();hideBell();}
    if (!term) {tab = 'home';state = blank();}
    state.page = 0;state.id = null;state.closed = false;
    render();$('#announce').textContent = $('.table-foot bdi')?.textContent || t('لا توجد نتائج','No matches');
};
search.onkeydown = e => {if (e.key === 'Enter') $('.case-name')?.focus();};
for (const link of [...nav,$('.operator')]) {
    const key = link.dataset.tab || 'settings';
    if (key === 'invite' && !demo) continue;
    link.addEventListener('click',e => { e.preventDefault();go(key); });
}
theme(pref('theme') === 'dark');
collapse(pref('fold') === 'true');
translate(pref('language') === 'en' ? 'en' : 'ar');
menu();
const initial = location.hash.slice(1);
tab = dataTabs.includes(initial) || initial === 'settings' ? initial : 'home';
if (source === 'off') {
    search.disabled = true;bell.disabled = true;
    for (const node of nav) if (dataTabs.includes(node.dataset.tab) && node.dataset.tab !== 'home') node.hidden = true;
    tab = tab === 'settings' ? tab : 'home';
}
render();
if (demo) accept(JSON.parse($('#example').textContent));
if (local) {
    $('#refresh').onclick = () => {paused = false;refresh();};
    window.addEventListener('pagehide',() => {
        inFlight?.abort();inFlight = null;clearFeed();$('#session-password').value = '';
    });
    window.addEventListener('pageshow',e => {if (e.persisted) location.reload();});
    window.addEventListener('online',() => {paused = false;refresh();});
    window.addEventListener('offline',() => {
        paused = true;inFlight?.abort();clearFeed();notice(t('انقطع الاتصال','Offline'));
    });
    document.addEventListener('visibilitychange',() => {if (!document.hidden) {lastInteraction = Date.now();refreshIfActive();}});
    refresh();
    setInterval(refreshIfActive,30000);
}
