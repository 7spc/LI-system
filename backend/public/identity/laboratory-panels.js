import { el, box, btn, t, titleFor, choose, icon, heading, svg, normalize, dateTime, empty } from './dashboard-ui.js';

const mark = (kind, glyph) => el('span','lab-icon ' + kind,icon(glyph));
const reportNames = () => ({
    team:t('إحصائيات الفريق','Team statistics'), invitations:t('إحصائيات الدعوات','Invitation statistics')
});
export function metrics(data, go) {
    const grid = box('metrics');
    const tile = (label, value, cls, glyph, target, status) => {
        const card = data.manager || (data.deputy && target==='members') ? btn('', () => go(target, status),'metric ' + cls) : box('metric ' + cls);
        card.append(box('line',el('strong','',label),icon(glyph)),el('bdi','',String(value)));
        grid.append(card);
    };
    const {team, invitations} = data;
    if (team) tile(t('الموظفون النشطون','Active employees'), team.active, 'review', 'user', 'members','active');
    if (invitations) tile(t('دعوات معلّقة','Pending invitations'), invitations.pending, 'approved', 'invite', 'invitations');
    if (team) {
        tile(t('وصول موقوف','Paused access'),team.paused,'held','clock','members','paused');
        tile(t('انضموا خلال ٧ أيام','Joined in 7 days'), team.recent, 'active','activity','members','recent');
    }
    if (!team && invitations) tile(t('دعوات مقبولة','Accepted invitations'),invitations.accepted,'active','check');
    if (grid.children.length < 4) grid.classList.add('compact-metrics');
    return grid;
}

function ring(value, total) {
    const art = svg('svg', {viewBox:'0 0 130 130', 'aria-hidden':'true'});
    const ratio = total ? Math.round(value * 100 / total) : 0;
    const base = {cx:65,cy:65,r:54,'stroke-width':12,fill:'none',pathLength:100};
    art.append(svg('circle',{...base,stroke:'var(--rule)'}));
    if (ratio) art.append(svg('circle',{...base,stroke:'#0bad91','stroke-dasharray':ratio+' 100',
        transform:'rotate(-90 65 65)','stroke-linecap':'round'}));
    return box('team-ring', art,el('bdi','', total ? ratio + '%' : '—'));
}
export function invitationChart(data, go) {
    const {issued,accepted,pending,soon} = data.invitations;
    const line = (label, n, color) => box('key-row', el('i',color),el('span','',label),el('bdi','',String(n)));
    const panel = box('panel accept-rate', heading(t('استجابة الدعوات','Invitation responses'),icon('chart')),
        box('accept-body',ring(accepted,issued),box('keys',
            line(t('مقبولة','Accepted'),accepted,'green'),line(t('بانتظار القبول','Pending'),pending,'purple'),
            line(t('ملغاة أو منتهية','Closed or expired'),issued-accepted-pending,'grey'))));
    panel.append(el('p','sub', soon ? t(soon+' من الدعوات تنتهي خلال ٤ ساعات.',soon+' expiring in the next 4 hours.')
        : t('كل دعوة صالحة لمدة ٢٤ ساعة.','Invitations are valid for 24 hours.')));
    if (data.manager) panel.append(btn(t('متابعة الدعوات','Manage invitations'),()=>go('invitations'),'link','arrow'));
    return panel;
}

export function accessPanel(data) {
    const names = reportNames();
    const item = (title, description, available) => box('capability',mark(available?'':'muted-mark', available?'check':'security'),
        box('',el('strong','',title),el('span','sub',description)),
        el('span','status ' + (available?'active':'held'),available?t('متاح','Enabled'):t('مغلق','Off')));
    return box('panel grants',heading(data.manager?t('صلاحيات مدير المختبر','Manager permissions'):t('صلاحياتي','My permissions'),icon('security')),
        item(t('دخول المختبر','Workspace'), t('عرض اسم المختبر وحالته.','View the laboratory name and status.'),true),
        item(names.team,t('أعداد الموظفين وحركة الانضمام دون بيانات شخصية.','Headcounts and recent joins without personal details.'),!!data.team),
        item(names.invitations,t('نسب القبول والدعوات المعلّقة دون روابط.','Acceptance and pending totals without links.'),!!data.invitations),
        item(t('دليل الفريق','Employee directory'),t('رموز الموظفين وحالة الوصول وتاريخ الانضمام.','Employee references, access status and join dates.'),!!data.members),
        item(t('إدارة الموظفين','Manage employees'),t('الدعوات والتحكم بوصول الموظفين لهذا المختبر.','Invite employees and manage their access to this lab.'),data.manager));
}

export function memberPanel(data, options) {
    const {go, edit, page, cursor, query, filter, setFilter, preview, access} = options;
    const selected = data.members.rows.filter(row =>
        (filter==='all' || (filter==='active' && row.status==='active') ||
            (filter==='paused' && row.status==='paused_by_manager') ||
            (filter==='recent' && row.joined >= data.asOf-604800)) &&
        normalize(row.email ?? row.reference).includes(normalize(query)));
    const head = preview ? btn(t('عرض الكل','View all'),()=>go('members'),'link','arrow') :
        choose(t('تصفية الموظفين','Employee filter'),[
            ['all',t('كل الحالات','All statuses')],['active',t('نشط','Active')],
            ['paused',t('موقوف','Paused')],['recent',t('آخر ٧ أيام','Last 7 days')]],filter,setFilter);
    const label = preview ? t('آخر المنضمين','Recent employees') :
        access?t('صلاحيات الموظفين','Employee permissions'):t('فريق المختبر','Laboratory team');
    const panel = box('panel team-list',heading(label,head));
    if (data.deputy) panel.append(el('p','sub',t('عرض فقط. تظهر رموز الموظفين دون البريد أو صلاحيات التعديل.',
        'Read-only employee references. Email addresses and editing are restricted.')));
    if (!selected.length) {
        const first = !data.team.active && !data.team.paused;
        panel.append(first ? empty(t('ابدأ بتكوين فريقك','Build your team'),
            t('ادعُ أول موظف. بعد قبول الدعوة تقدر تحدّد صلاحياته هنا.','Invite your first employee. You can set their permissions once they join.'),'user') :
            empty(t('ماكو نتائج في هذه الصفحة','No matches on this page'),t('جرّب بريد ثاني أو غيّر الفلتر.','Try another email or filter.'),'search'));
    }
    const list = el('ul','staff-rows');
    for (const member of selected.slice(0,preview ? 5 : 25)) {
        const active = member.status==='active';
        const names = Object.entries(reportNames()).filter(([key])=>member[key]).map(([,value])=>value);
        const label=member.email ?? member.reference;
        const email=el('bdi','staff-email',label);
        if (member.deputy) names.unshift(t('مدير فرعي','Deputy manager'));
        email.dir='ltr';
        const detail=access ? (names.join(' · ') || t('دخول المختبر فقط','Workspace only')) :
            (member.deputy?t('مدير فرعي · ','Deputy manager · '):'') + t('انضمّ في ','Joined ') + dateTime(member.joined);
        const row = el('li','person',el('span','initial',label.slice(0,1).toUpperCase()),
            box('person-id',email,el('span','sub',active ? detail : t('الوصول موقوف','Access paused'))),
            el('span','status ' + (active?'active':'held'),active?t('فعّال','Enabled'):t('موقوف','Paused')));
        if (!data.manager) { list.append(row);continue; }
        const actions = box('person-actions');
        const action = (key,title,symbol,cls='minor') => {
            const button = titleFor(btn(title,()=>edit(key,member),cls,symbol),title+' · '+member.email);
            button.dataset.action=key;
            actions.append(button);
        };
        if (active) action('reports',t('الصلاحيات','Permissions'),'security');
        if (!preview || !active) {
            if (active) action('pause',t('إيقاف','Pause'),'clock','minor danger');
            else action('resume',t('استئناف','Resume'),'check');
        }
        row.append(actions);
        list.append(row);
    }
    panel.append(list);
    if (!preview) panel.append(pager(data.members, cursor, page));
    return panel;
}

function pager(group, cursor, page) {
    const row = box('table-foot',el('span','sub',t('حتى ٢٥ سجل في الصفحة','Up to 25 per page')));
    if (cursor) row.append(btn(t('الصفحة الأولى','First page'),()=>page(null)));
    if (group.next) row.append(btn(t('التالي','Next'),()=>page(group.next),'minor','arrow'));
    return row;
}

export function pendingPanel(data, {edit, cursor, page, query}) {
    const panel = box('panel team-list',heading(t('دعوات بانتظار القبول','Awaiting acceptance'),icon('invite')),
        el('p','sub',t('طابق رمز الدعوة مع صندوق التجربة الخاص. الرابط متاح داخل الصندوق فقط.',
            'Match the reference in the private inbox. Invitation links are available there only.')));
    const rows = data.pending.rows.filter(row=>normalize(row.id.slice(-8)).includes(normalize(query)));
    if (!rows.length) panel.append(empty(t('لا توجد دعوات مطابقة','No matching invitations'),
        t('تظهر هنا الدعوات المفتوحة فقط.','Only open invitations appear here.'),'invite'));
    const list = el('ul','staff-rows');
    for (const row of rows) {
        const cancel = titleFor(btn(t('إلغاء الدعوة','Cancel invitation'),()=>edit('cancel',row),'minor danger','close'),
            t('إلغاء الدعوة ','Cancel invitation ') + row.id.slice(-8));
        cancel.dataset.action='cancel';
        list.append(el('li','person',mark('','invite'),
            box('person-id',el('bdi','staff-email',row.id.slice(-8)),el('span','sub',t('تنتهي ','Expires ')+dateTime(row.expires))),
            el('span','status approved',t('بانتظار القبول','Pending')),box('person-actions',cancel)));
    }
    panel.append(list,pager(data.pending,cursor,page));
    return panel;
}

export function permissionOption(name, value, checked) {
    const control = el('input');
    control.type='checkbox'; control.name=name; control.checked=checked;
    return el('label','report-check',control,box('',el('strong','',reportNames()[name]),el('span','sub',value)));
}
