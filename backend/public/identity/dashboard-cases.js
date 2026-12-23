import { $, t, el, box, icon, btn, choose, heading, empty, clock, dateTime, phases, tiers, terms,
    reviewable, badge, labBadge, normalize, elapsed, progression, titleFor, statusName } from './dashboard-ui.js';

import { subscription, states, termBadge } from './dashboard-subscription.js';

export const blank = () => ({ validity:'', phase:'', place:'', tier:'', term:'', page:0, id:null, filters:false, closed:false });
export function summary(rows, select) {
    const items = box('metrics');
    const glyphs = ['requests','copy','clock','labs'];
    Object.entries(phases()).forEach(([key,label],index) => {
        const card = btn('', () => select(key),'metric ' + key);
        const count = rows.filter(r => r.phase === key).length;
        card.append(box('line',el('bdi','',String(count)),icon(glyphs[index])),el('strong','',label));
        items.append(card);
    });
    return items;
}

function details(row, close, open) {
    const aside = el('section','panel details');
    aside.id = 'case-detail'; aside.tabIndex = -1;
    const closeBtn = titleFor(btn('',close,'iconbtn','close'), t('إغلاق التفاصيل','Close details'));
    aside.append(heading(reviewable(row) ? t('تفاصيل الطلب','Application') : t('تفاصيل المختبر','Lab details'),closeBtn),
        box('identity',labBadge(row),box('',el('h3','',row.name),el('bdi','ref',row.id))),
        box('location',icon('pin'),[...new Set([row.province,row.district])].filter(Boolean).join(t('، ', ', '))));
    if (row.requestedTier && Object.hasOwn(tiers(),row.requestedTier)
        && Object.hasOwn(terms(),row.requestedTerm) && Number.isInteger(row.requestedSlots)) {
        const choice = [tiers()[row.requestedTier], terms()[row.requestedTerm],
            row.requestedSlots.toLocaleString('en-US') + t(' حجز شهرياً',' bookings per month')];
        aside.append(el('h3','section-title',t('اختيار مقدّم الطلب','Requested plan')),
            el('p','requested-plan',choice.join(' · ')));
    }
    if (reviewable(row)) {
        aside.append(el('h3','section-title',t('خطوات التحقق','Verification')),progression(row));
        if (row.phase === 'held') aside.append(el('p','sub',t('الموافقة متوقفة لحين حسم المطابقة.','Approval is blocked pending a match check.')));
        if (open) {
            const link = el('a','primary', t('متابعة المراجعة','Continue review'),icon('arrow'));
            link.href = $('#queue').getAttribute('href') + '/' + encodeURIComponent(row.id) + '/approval';
            aside.append(link);
        } else {
            const action = btn(t('معاينة المراجعة','Preview review'),() => {
                const dlg = el('dialog','panel');
                const finish = btn(t('رجوع','Back'),() => dlg.close(),'primary');
                dlg.append(heading(t('معاينة الطلب','Application preview')),el('h3','',row.name),badge(row),progression(row),
                    el('p','sub',t('هذه المعاينة للقراءة فقط. يتطلب القرار دخول الإدارة والتحقق بخطوتين في النظام المحلي.',
                        'Read-only preview. Decisions require a verified platform session in the local app.')),finish);
                document.body.append(dlg);dlg.addEventListener('close',() => dlg.remove(),{once:true});dlg.showModal();
            },'primary','arrow');
            aside.append(action);
        }
    } else {
        const list = el('dl','facts');
        for (const [key,val] of [[t('الحالة','State'),badge(row)], [t('الباقة','Plan'),tiers()[row.tier]],
            [t('مدة التفعيل','Initial term'),terms()[row.term]], [t('بدء الاشتراك','Start'), row.started ? dateTime(row.started) : t('بعد التفعيل','After activation')]]) {
            list.append(el('dt','',key),el('dd','',val));
        }
        aside.append(list);
        if (row.subscription) aside.append(subscription(row));
    }
    return aside;
}

export function caseList(rows, tab, state, query, asOf, go, redraw, canReview) {
    const home = tab === 'home';
    const subs = tab === 'plans';
    const directory = tab === 'labs' || subs;
    const searching = tab === 'search';
    const entries = rows.filter(row => searching || (directory ? !reviewable(row) : reviewable(row)));
    const matches = entries.filter(row => (!state.phase || state.phase === row.phase)
        && (!state.place || state.place === row.province) && (!state.tier || state.tier === row.tier)
        && (!state.validity || state.validity === row.subscription?.state)
        && (!state.term || state.term === (row.subscription?.term ?? row.term)) && (!query || normalize([row.name,row.id,
            row.province,row.district,tiers()[row.requestedTier],tiers()[row.tier],terms()[row.subscription?.term ?? row.term],statusName(row)].join(' ')).includes(query)));
    const limit = home ? 5 : 10;
    state.page = Math.min(Math.max(0, Math.ceil(matches.length / limit) - 1),state.page);
    const visible = matches.slice(state.page * limit, state.page * limit + limit);
    const selected = visible.find(r => r.id === state.id) || visible[0];
    state.id = selected?.id ?? null;
    const panel = el('section','panel table-panel');
    const activeFilter = state.validity || state.phase || state.place || state.term || state.tier;
    const filter = btn(t('تصفية','Filter'), () => {
        state.filters = !state.filters; redraw(); $('#filters-btn')?.focus();
    },'minor' + (activeFilter ? ' applied' : ''),'filter');
    filter.id = 'filters-btn';filter.setAttribute('aria-expanded',String(state.filters));
    const caption = searching ? t('نتائج البحث','Search results') : subs ? t('سجل الاشتراكات','Subscriptions')
        : directory ? t('دليل المختبرات','Laboratories') : t('طلبات التسجيل','Applications');
    panel.append(heading(caption,filter));
    if (state.filters) {
        const filters = box('filterbox');
        const add = (key, label, items) => {
            const node = choose(label,[['',label],...items],state[key],value => {
                Object.assign(state,{[key]:value,page:0,id:null,closed:false});redraw();$('#filter-'+key)?.focus();
            });
            node.id = 'filter-'+key;filters.append(node);
        };
        add('phase',t('كل الحالات','All states'), Object.entries(phases()).filter(([k]) =>
            searching || (directory ? ['active','approved'] : ['review','held']).includes(k)));
        add('place',t('كل المحافظات','All locations'),[...new Set(entries.map(r => r.province))].sort().map(p => [p,p]));
        if (directory || searching) {
            add('tier',t('كل الباقات','All plans'),Object.entries(tiers()));
            if (entries.some(r=>r.subscription)) add('validity',t('صلاحية الاشتراك','Validity'),Object.entries(states()));
            add('term',t('كل المدد','All terms'),Object.entries(terms()));
        }
        filters.append(btn(t('مسح','Reset'),() => {Object.assign(state,blank());redraw();$('#filters-btn')?.focus();},'link'));
        panel.append(filters);
    }
    if (!selected) {
        panel.append(empty(query || activeFilter ? t('لا توجد نتائج','No matches') : t('لا توجد سجلات حالياً','No records yet'),
            query || activeFilter ? t('جرّب بحثاً آخر أو امسح التصفية.','Change the search or filters.')
                : directory ? t('تظهر المختبرات هنا بعد الموافقة.','Laboratories appear after approval.')
                : t('تظهر الطلبات هنا بعد تأكيد البريد.','Applications appear once email is confirmed.')));
        if (activeFilter && !state.filters) panel.append(btn(t('مسح التصفية','Clear filters'),() => {Object.assign(state,blank());redraw();},'minor'));
        return panel;
    }
    const table = el('table','cases');
    const head = el('tr');
    const labels = [t('المختبر','Lab'),subs ? t('الباقة','Plan') : t('المحافظة','Location'),
        subs ? t('المدة','Term') : directory || searching ? t('تاريخ الطلب','Submitted') : t('وقت الانتظار','Waiting'),t('الحالة','State')];
    labels.forEach(label => {const th = el('th','',label);th.scope = 'col';head.append(th);});
    const body = el('tbody');
    for (const row of visible) {
        const current = row === selected && !state.closed;
        const select = () => {
            state.id = row.id; state.closed = false; redraw();
            const target = $('#case-detail');
            if (matchMedia('(max-width: 980px)').matches) {
                target.focus({preventScroll:true});target.scrollIntoView({block:'start'});
            } else $('.cases [aria-pressed=true]')?.focus({preventScroll:true});
        };
        const name = btn('',select,'case-name');
        name.setAttribute('aria-pressed',String(current));
        name.append(labBadge(row),box('lab-id',el('strong','',row.name),
            el('bdi','ref',row.id.length > 15 ? '…' + row.id.slice(-10) : row.id)));
        name.title = row.name + ' · ' + row.id;
        const tr = el('tr',current ? 'selected' : '');
        const values = [name,subs ? tiers()[row.tier] : row.province,subs ? terms()[row.subscription?.term ?? row.term] :
            directory || searching ? clock(row.submitted,{month:'short', day:'numeric'}) : elapsed(row.submitted,asOf),
            subs && row.subscription ? termBadge(row.subscription) : badge(row)];
        values.forEach((v,i) => {const cell = el('td','',v); cell.dataset.label = labels[i];tr.append(cell);});
        tr.addEventListener('click',e => {if (!name.contains(e.target)) select();});
        body.append(tr);
    }
    table.append(el('caption','visually-hidden',caption),el('thead','',head),body);
    panel.append(table);
    const foot = box('table-foot');
    if (home) {
        foot.append(btn(t('عرض كل الطلبات','All applications'),() => go('requests'),'link','arrow'));
    } else {
        const change = step => {state.page += step;state.closed = false;redraw();$('#title').focus();};
        const prev = btn(t('السابق','Previous'),() => change(-1));
        const next = btn(t('التالي','Next'),() => change(1));
        prev.disabled = !state.page;next.disabled = (state.page + 1) * limit >= matches.length;
        if (matches.length > limit) foot.append(prev, next);
    }
    foot.append(el('bdi','sub', (state.page*limit+1)+'–'+(state.page*limit+visible.length)+' / '+matches.length));
    panel.append(foot);
    const grid = box('casegrid',panel);
    if (!state.closed) grid.append(details(selected, () => {
        state.closed = true;redraw();
        document.querySelectorAll('.case-name')[visible.indexOf(selected)]?.focus();
    },canReview));
    return grid;
}
