import { $, en, t, el, box, icon, btn, heading, empty, clock, titleFor } from './dashboard-ui.js';
import { send, editor, errorText } from './laboratory-actions.js';
import { dateTime, tiers } from './dashboard-ui.js';
import { metrics, memberPanel, pendingPanel, invitationChart, accessPanel } from './laboratory-panels.js';

const endpoint='/api/v1/organizations/'+encodeURIComponent(document.body.dataset.lab)+'/laboratory-team';
const root=document.documentElement, nav=[...document.querySelectorAll('[data-tab]')];
const view=$('#view'), search=$('#q'), dialog=$('#action'), mobile=matchMedia('(max-width: 760px)');
let data=null, tab=['account','members','invitations','access'].includes(location.hash.slice(1))?location.hash.slice(1):'home', filter='all', cursor=null, loading=false, signedOut=false;
const edit=editor(endpoint,async (message,key)=>{
    if (key==='invite') { tab='invitations';search.value='';cursor=null; }
    await reload(message);
    $('#title').focus();
});

function preference(key, value) {
    try {
        if (value === undefined) return localStorage.getItem('li.appearance.'+key);
        localStorage.setItem('li.appearance.'+key,value);
    } catch { /* Appearance can remain in memory. */ }
}
function theme(dark) {
    root.dataset.theme=dark?'dark':'light';
    $('#theme').replaceChildren(icon(dark?'sun':'moon'));
    titleFor($('#theme'),dark?t('الوضع النهاري','Light mode'):t('الوضع الليلي','Dark mode'));
}
function fold(value) {
    document.body.classList.toggle('narrow',value);
    $('#fold').setAttribute('aria-expanded',String(!value));
    titleFor($('#fold'),value?t('توسيع القائمة','Expand navigation'):t('طي القائمة','Collapse navigation'));
}
function menu(open) {
    const active=mobile.matches && open===true;
    $('#shade').hidden=!active;
    document.body.classList.toggle('menu-open',active);
    $('#surface').inert=active;
    $('#side').inert=!active && mobile.matches;
    $('#show-menu').setAttribute('aria-expanded',String(active));
    if (active) $('#hide-menu').focus();
    else if (mobile.matches && open!==undefined) $('#show-menu').focus();
}
function translate(language) {
    root.lang=language;
    root.dir=en()?'ltr':'rtl';
    for (const node of document.querySelectorAll('[data-en]')) {
        node.dataset.ar ??=node.textContent;
        node.textContent=en()?node.dataset.en:node.dataset.ar;
    }
    document.title=t('مساحة المختبر','Laboratory workspace')+' | LI-System';
    for (const node of [...nav,$('#switch')]) titleFor(node,node.querySelector('span').textContent);
    titleFor($('.operator'),t('حسابي','My account'));
    titleFor($('#side'),t('مساحة المختبر','Laboratory workspace'));
    $('#navigation').setAttribute('aria-label',t('أقسام المختبر','Laboratory sections'));
    $('#language').textContent=t('EN','ع');
    titleFor($('#language'),t('English','العربية'));
    titleFor($('#refresh'),t('تحديث البيانات','Refresh'));
    titleFor($('#show-menu'),t('فتح القائمة','Open navigation'));
    titleFor($('#hide-menu'),t('إغلاق القائمة','Close navigation'));
    titleFor($('#close-action'),t('إغلاق','Close'));
    $('#today').textContent=clock(Date.now()/1000,{year:'numeric',month:'long',day:'numeric'});
    theme(root.dataset.theme==='dark');
    fold(document.body.classList.contains('narrow'));
}
function notify(text) {
    $('#notice').textContent=text;
    $('#notice').hidden=!text;
}
function go(next, status='all') {
    if (loading) return;
    const reset=cursor!==null;
    cursor=null;filter=status;tab=next;search.value='';
    menu(false);notify('');
    if (reset) reload(); else render();
    $('#title').focus();
    window.scrollTo(0,0);
}
function toggleTools(manager, deputy=false) {
    for (const element of document.querySelectorAll('[data-manager]')) element.hidden=!manager;
    $('[data-tab=members]').hidden=!(manager || deputy);
    $('#find').hidden=!(manager || deputy);
}
async function logout() {
    signedOut=true;
    clear();
    try {
        await send('/api/v1/auth/logout','POST',{});
        location.replace('/identity?lab=1');
    } catch (error) {
        signedOut=false;
        notify(errorText(error));
        view.append(btn(t('إعادة تسجيل الخروج','Retry sign out'),logout,'minor danger','logout'));
    }
}
function account() {
    return box('panel',heading(t('الحساب والأمان','Account and security'),icon('security')),
        el('p','sub',t('تم التحقق من بريدك وهويتك بخطوتين. سجّل الخروج قبل تبديل الحساب في هذا المتصفح.',
            'Email and two-step verification complete. Sign out before switching accounts in this browser.')),
        box('quick',btn(t('تسجيل الخروج','Sign out'),logout,'minor danger','logout')));
}
function render() {
    if (!data) return;
    const {manager,team,invitations,deputy}=data;
    toggleTools(manager,deputy);
    if (nav.find(a=>a.dataset.tab===tab)?.hidden) tab="home";
    document.body.dataset.page38=tab;
    document.querySelector('.bell38').hidden=!(manager||data.employee);
    const snapshotHub=data;
    const hub=document.getElementById('hub-link');
    hub.hidden=!(data.manager||data.employee);
    if(!hub.hidden && !hub.dataset.loaded)fetch(hub.href,{headers:{Accept:'application/vnd.li.hub+json'},cache:'no-store'})
      .then(r=>r.ok?r.json():null).then(x=>{if(x&&snapshotHub===data){hub.querySelector('b').textContent=x.total;document.querySelector('.bell38 sup').textContent=x.total;hub.dataset.loaded='1';}}).catch(()=>{});
    document.getElementById('employee-link').hidden=!data?.employee;document.getElementById('fast-lis').hidden=document.getElementById('lis-link').hidden=!data.lis;
    $('.lab-context .status').hidden=false;
    const term=$('.term-info');
    if (term && Number.isInteger(data.termEnd)) {
        term.hidden=false;
        term.toggleAttribute('data-warning',data.termSoon);
        term.querySelector('strong').textContent=tiers()[term.dataset.tier]+' · '+
            (data.termSoon?t('ينتهي قريباً','Expires soon'):t('الاشتراك','Subscription'));
        term.querySelector('bdi').textContent=dateTime(data.termEnd);
    }
    if (!manager && (tab==='invitations' || (tab==='members' && !deputy))) tab='home';
    nav.forEach(a=>{
        if (a.dataset.tab===tab) a.setAttribute('aria-current','page'); else a.removeAttribute('aria-current');
    });
    $('#who').textContent=manager?t('مدير المختبر','Laboratory manager'):deputy?t('مدير فرعي','Deputy manager'):t('موظف المختبر','Employee');
    $('#context').textContent=$('#who').textContent+' · '+nav.find(a=>a.dataset.tab===tab).querySelector('span').textContent;
    $('#sync').textContent=t('آخر تحديث ','Updated ')+clock(data.asOf,{hour:'2-digit',minute:'2-digit'});
    search.placeholder=deputy?t('بحث برمز الموظف','Find employee reference'):tab==='invitations'?t('رمز الدعوة','Invitation reference'):t('بحث بالبريد','Search email');
    titleFor(search,t('بحث في الصفحة الحالية','Search current page'));
    const options = {
        go, edit, cursor, query:search.value, filter, access:tab==='access',
        setFilter:value=>{filter=value;render();$('.team-list select')?.focus();},
        page:value=>{if (!loading) {cursor=value;search.value='';reload();$('#title').focus();window.scrollTo(0,0);}}
    };
    view.replaceChildren();
    if (tab==='account') view.append(account());
    if (tab==='access') {
        view.append(accessPanel(data));
        if (manager) view.append(memberPanel(data,options));
    }
    if (tab==='members') view.append(memberPanel(data,options));
    if (tab==='invitations') view.append(box('team-split',pendingPanel(data,options),invitationChart(data,go)));
    if (tab==='home') {
        if (team || invitations) view.append(metrics(data,go));
        const content=box(invitations?'team-split':'single-area');
        content.append(manager || deputy ? memberPanel(data,{...options,preview:true}) : accessPanel(data));
        if (invitations) content.append(invitationChart(data,go));
        view.append(content);
        if (manager) {
            const hint=data.invitations.soon?t('أكو دعوات تنتهي خلال ٤ ساعات.','Invitations expire within 4 hours.') :
                t('صلاحيات الموظفين تخص هذا المختبر فقط.','Employee access is specific to this laboratory.');
            view.append(box('team-hint',icon('security'),el('span','',hint),
                btn(data.invitations.soon?t('مراجعة الدعوات','Review invitations'):t('مراجعة الصلاحيات','Review permissions'),
                    ()=>go(data.invitations.soon?'invitations':'access'),'link','arrow')));
        }
    }
}
function clear() {
    $('.lab-context .status').hidden=true;
    if ($('.term-info')) $('.term-info').hidden=true;
    window.dispatchEvent(new Event('clear38'));
    delete document.body.dataset.page38;
    document.querySelector(".bell38").hidden=true;
    data=null;toggleTools(false);document.getElementById('hub-link').hidden=true;document.getElementById('employee-link').hidden=!data?.employee;document.getElementById('fast-lis').hidden=document.getElementById('lis-link').hidden=true;search.value='';
    $('#who').textContent='';$('#context').textContent='';$('#sync').textContent='';
    view.replaceChildren();
}
async function reload(message='') {
    if (loading || signedOut) return;
    loading=true;
    $('#refresh').disabled=true;
    $('#invite-person').disabled=true;
    view.inert=true;view.setAttribute('aria-busy','true');
    const query=cursor?'?'+new URLSearchParams({[tab==='invitations'?'invitations':'members']:cursor}):'';
    try {
        const snapshot=await send(endpoint+query);
        if (signedOut) return;
        data=snapshot;
        delete document.getElementById('hub-link').dataset.loaded;
        window.dispatchEvent(new Event('workspace38'));
        render();notify(message);
    } catch (failure) {
        clear();notify(errorText(failure));cursor=null;
        const retry=btn(t('إعادة المحاولة','Retry'),()=>reload(),'minor','refresh');
        const signin=el('a','minor',t('تسجيل الدخول','Sign in'));signin.href='/identity?lab=1';
        view.append(box('quick',retry,signin));
    } finally {
        view.inert=false;view.setAttribute('aria-busy','false');loading=false;
        $('#refresh').disabled=false;$('#invite-person').disabled=false;
    }
}
for (const link of [...nav,$('.operator')]) link.onclick=e=>{e.preventDefault();go(link.dataset.tab||'account');};
$('#fold').onclick=()=>{fold(!document.body.classList.contains('narrow'));preference('fold',String(document.body.classList.contains('narrow')));};
$('#theme').onclick=()=>{theme(root.dataset.theme!=='dark');preference('theme',root.dataset.theme);};
$('#language').onclick=()=>{translate(t('en','ar'));preference('language',root.lang);notify('');if (data) render();else reload();};
$('#show-menu').onclick=()=>menu(true);
$('#hide-menu').onclick=$('#shade').onclick=()=>menu(false);
mobile.addEventListener('change',()=>menu());
$('#invite-person').onclick=()=>{if (data?.manager) edit('invite',data.invitations);};
$('#refresh').onclick=()=>reload();
search.oninput=()=>{
    if (!data?.members) return;
    if ((data.deputy && tab!=='members') || !['members','access','invitations'].includes(tab)) {tab='members';filter='all';}
    render();
    $('#announce').textContent=t('نتائج البحث ','Search matches ')+document.querySelectorAll('.staff-rows li').length;
};
document.addEventListener('keydown',event=>{
    if (dialog.open) return;
    if (event.key==='Escape') menu(false);
    if ((event.ctrlKey||event.metaKey) && event.key.toLowerCase()==='k' && data?.members && !document.getElementById('palette38')) {
        event.preventDefault();menu(false);search.focus();search.select();
    }
});
window.addEventListener('pagehide',()=>{clear();dialog.close();});
window.addEventListener('pageshow',event=>{if (event.persisted) location.reload();});
document.addEventListener('visibilitychange',()=>{
    if (!document.hidden && !dialog.open && !signedOut) reload();
});
theme(preference('theme')==='dark');
fold(preference('fold')==='true');
translate(preference('language')==='en'?'en':'ar');
menu();
reload();
