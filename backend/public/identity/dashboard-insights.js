import { t, el, box, icon, btn, titleFor, svg, choose, heading, clock, tiers, numbered, normalize } from './dashboard-ui.js';

// Illustrative reference points, never address choices, boundaries, or database keys.
// Natural Earth 1:110m national outline. See ASSETS.md for provenance.
const outline = '32,229 18,180 93,138 106,90 103,61 122,51 139,26 154,20 193,25 205,35 221,28 243,76 266,88 268,111 251,125 243,156 267,194 309,216 326,247 320,276 331,276 332,297 350,318 330,316 307,313 282,351 219,348 123,267 73,239';
const points = [
    ['بغداد','Baghdad',207,183], ['الأنبار','Anbar',109,194], ['نينوى','Nineveh',146,77],
    ['البصرة','Basra',313,295], ['أربيل','Erbil',203,66], ['السليمانية','Sulaymaniyah',235,95],
    ['دهوك','Duhok',158,45], ['كركوك','Kirkuk',194,102], ['حلبجة','Halabja',258,106],
    ['صلاح الدين','Saladin',172,137], ['ديالى','Diyala',229,152], ['واسط','Wasit',248,214],
    ['بابل','Babil',209,217], ['كربلاء','Karbala',178,215], ['النجف','Najaf',190,259],
    ['القادسية','Qadisiyah',221,244], ['المثنى','Muthanna',240,302], ['ذي قار','Dhi Qar',267,263],
    ['ميسان','Maysan',294,240]
];

export function geography(rows, openList) {
    const panel = el('section','panel map-panel',heading(t('التوزيع الجغرافي','Geography'), icon('pin')));
    const places = points.map(([name, label, x, y]) => ({ name, label: t(name, label), x, y, group: [] }));
    for (const item of rows) {
        const found = places.find(p => normalize(p.name) === normalize(item.province));
        if (found) found.group.push(item);
        else places.push({ name:item.province, label:item.province, group:[item] });
    }
    places.sort((a,b) => b.group.length - a.group.length);
    const chart = svg('svg', {viewBox:'0 0 370 370', class:'iraq', role:'group',
        'aria-label':t('خريطة العراق التقريبية','Schematic map of Iraq')});
    chart.append(svg('polygon', {points:outline}));
    const menu = choose(t('المحافظة','Governorate'),
        places.map((p,i) => [i, p.label + ' · ' + p.group.length]), 0, val => highlight(Number(val)));
    const detail = box('place-data');
    function highlight(index) {
        const p = places[index];
        menu.value = String(index);
        for (const dot of chart.querySelectorAll('[data-place]')) {
            dot.setAttribute('aria-pressed', String(dot.dataset.place === String(index)));
        }
        const total = p.group.length;
        detail.replaceChildren(el('strong','', p.label), el('bdi','',String(total)),
            el('span','sub',t('إجمالي طلبات الويب','Web applications')),
            el('p','', t('تم التفعيل','Activated') + ' · ' + p.group.filter(r => r.phase === 'active').length));
        if (total) detail.append(btn(t('عرض النتائج','View results'), () => openList(p.group[0].province), 'link', 'arrow'));
        if (!p.x) detail.append(el('small','sub',t('موقع تجريبي خارج الخريطة.','Unmapped test location.')));
    }
    places.forEach((p, i) => {
        if (!p.x) return;
        const label = p.label + ' · ' + p.group.length;
        const group = svg('g', {transform:'translate('+p.x+' '+p.y+')', 'data-place':i,
            'aria-label':label, role:'button', tabindex:0, class:p.group.length ? 'populated' : ''});
        const tip = svg('title', {});
        tip.textContent = label;
        group.append(tip, svg('circle',{r:12,class:'target'}), svg('circle',{r:Math.min(10, 5 + Math.sqrt(p.group.length))}));
        group.addEventListener('click', () => highlight(i));
        group.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); highlight(i); }
        });
        chart.append(group);
    });
    const stats = box('map-summary',menu,detail);
    detail.setAttribute('aria-live','polite');
    panel.append(box('map-content',chart,stats),
        el('small','sub', t('نقاط تقريبية لا تُستخدم لتسجيل العناوين.','Approximate markers. Not for address entry.')));
    highlight(0);
    return panel;
}

// Calendar grouping uses the same Baghdad time zone as the table.
function buckets(rows, daily) {
    const n = daily ? 7 : 6;
    const parts = new Intl.DateTimeFormat('en-CA', {timeZone:'Asia/Baghdad',year:'numeric',month:'numeric',day:'numeric'})
        .formatToParts(new Date());
    const number = key => Number(parts.find(d => d.type === key).value);
    const result = [];
    const key = time => clock(time, {year:'numeric',month:'numeric',...(daily ? {day:'numeric'} : {})});
    for (let i = n - 1; i >= 0; i--) {
        const time = Date.UTC(number('year'),number('month') - 1 - (daily ? 0 : i),daily ? number('day') - i : 1,12) / 1000;
        result.push({ label:clock(time, daily ? {weekday:'short'} : {month:'short'}), key:key(time), count:0 });
    }
    for (const row of rows) {
        if (!row.started || row.phase !== 'active') continue;
        const target = key(row.started);
        const match = result.find(b => b.key === target);
        if (match) match.count++;
    }
    return result;
}

function bars(series, amount = 1) {
    const max = Math.max(...series.map(b => b.count),1);
    const area = el('ul','bars');
    for (const b of series) {
        const y = Math.round(112 * b.count / max);
        const bar = svg('svg',{ viewBox:'0 0 40 114', preserveAspectRatio:'none', 'aria-hidden':true });
        bar.append(svg('rect',{ x:1, y:114-y, width:38, height:y, rx:5 }));
        const value = b.count * amount;
        const display = value >= 1000000 ? (value/1000000).toFixed(1)+'M' : value >= 1000 ? +(value/1000).toFixed(1)+'K' : value;
        const column = el('li','', el('bdi','',String(display)), bar, el('span','',b.label));
        titleFor(column,b.key + ' · ' + value.toLocaleString('en-US'));
        area.append(column);
    }
    return area;
}
export function growth(rows, period, change) {
    const menu = choose(t('الفترة','Period'), [['month',t('آخر 6 أشهر','Last 6 months')],['day',t('آخر 7 أيام','Last 7 days')]],period,change);
    const series = buckets(rows,period === 'day');
    const total = series.reduce((n,b) => n + b.count,0);
    return el('section','panel growth', heading(t('تفعيل الاشتراكات','New activations'),menu),
        box('chart-total', el('strong','',String(total)),el('span','sub',t('تفعيل خلال الفترة','activations in period'))),
        bars(series), el('small','sub',t('تُحسب من تاريخ تفعيل المدير بتوقيت بغداد.','Manager activation date, Baghdad time.')));
}

export function planList(rows, pick) {
    const list = box('plan-list');
    for (const [key, label] of Object.entries(tiers())) {
        const group = rows.filter(row => row.tier === key);
        const button = btn('',() => pick(key),'plan-row');
        const meter = el('progress','');
        meter.max = Math.max(1, rows.length);
        meter.value = group.length;
        button.append(el('span','metal '+key,label),meter,el('bdi','',String(group.length)),icon('arrow'));
        button.disabled = !group.length;
        list.append(button);
    }
    return el('section','panel',heading(t('توزيع الباقات','Plan mix')),list);
}
export function revenue(rows, initial, save) {
    const section = el('section','panel');
    const live = box('scenario');
    const input = el('input');
    input.id = 'estimate';
    input.type = 'number';
    input.min = '0'; input.max = '999999999'; input.step = '1'; input.inputMode = 'numeric';
    input.placeholder = t('أدخل مبلغاً افتراضياً','Enter an assumed amount');
    input.value = initial;
    const label = el('label','',t('قيمة افتراضية لكل تفعيل بالدينار العراقي','Assumed value per activation in IQD'));
    label.htmlFor = input.id;
    const monthly = buckets(rows,false);
    function update() {
        const rate = input.valueAsNumber;
        save(input.value);
        if (!input.validity.valid || !Number.isSafeInteger(rate) || rate <= 0) {
            live.replaceChildren(el('p','sub',t('أدخل عدداً صحيحاً من 1 إلى 999,999,999 لعرض الرسم.','Enter a whole amount from 1 to 999,999,999.')));
            return;
        }
        const total = monthly.reduce((n,b) => n + b.count * rate,0);
        live.replaceChildren(numbered(t('تقدير 6 أشهر بالدينار','6-month estimate in IQD'),total.toLocaleString('en-US'),'income'),
            bars(monthly,rate));
    }
    input.addEventListener('input',update);
    section.append(heading(t('محاكاة الإيرادات','Revenue scenario'),el('span','chip',t('تقديري','Estimate'))),
        el('p','sub',t('عدد التفعيلات الجديدة × القيمة التي تدخلها. لا توجد مدفوعات مسجّلة ولا يتغيّر سعر أي باقة.',
            'New activations × your amount. No payments are recorded and no plan price will change.')),
        box('amount', label, input),live);
    update();
    return section;
}
