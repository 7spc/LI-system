import { t, en, el, box, btn, heading, titleFor, normalize, icon } from './dashboard-ui.js';

const levels = ['governorates', 'districts', 'subdistricts'];
const requests = [];
export function closeDirectory(from = 0) {
    for (const request of requests.splice(from)) request?.abort();
}

export function areaDirectory() {
    const names = [t('المحافظات', 'Governorates'), t('الأقضية', 'Districts'), t('النواحي', 'Subdistricts')];
    const prompts = [null, t('اختر محافظة لعرض أقضيتها', 'Choose a governorate to see its districts'),
        t('اختر قضاء لعرض نواحيه', 'Choose a district to see its subdistricts')];
    const panes = levels.map((key, index) => {
        const pane = el('section', 'panel area-pane');
        pane.dataset.level = key;
        pane.setAttribute('aria-label', names[index]);
        pane.tabIndex = -1;
        return pane;
    });
    const trail = box('area-trail');
    trail.setAttribute('role', 'status');
    const selected = [];
    const display = row => en() ? row.en : row.ar;
    const bilingual = row => {
        const ar = el('bdi', '', row.ar), english = el('bdi', '', row.en);
        ar.lang = 'ar'; english.lang = 'en';
        return box('area-label', ...(en() ? [english, ar] : [ar, english]));
    };
    function redrawTrail() {
        trail.replaceChildren(icon('places'), el('strong', '', t('العراق','Iraq')));
        for (const row of selected) trail.append(el('span', 'area-separator', '/'), el('bdi','',display(row)));
    }
    function clearFrom(index) {
        closeDirectory(index);
        selected.splice(index);
        redrawTrail();
        for (let i = index + 1; i < panes.length; i++) {
            panes[i].removeAttribute('aria-busy');
            panes[i].replaceChildren(heading(names[i]), el('p', 'area-note', prompts[i]));
        }
    }
    function showPage(i, packet, history) {
        const pane = panes[i];
        const list = box('area-list');
        const total = el('bdi','area-count');
        const missing = el('p', 'area-note', t('لم تُدرج مناطق هنا بعد. التغطية قيد المراجعة.',
            'No entries here yet. Coverage is under review.'));
        pane.replaceChildren(heading(names[i], total));
        if (!packet.rows.length) {
            total.textContent = '0';
            pane.append(missing);
            return;
        }
        const filter = titleFor(el('input','area-filter'), t('البحث في ','Search ') + names[i]);
        filter.type = 'search';
        filter.maxLength = 80;
        filter.dir = 'auto';
        filter.placeholder = t('بحث بالعربية أو الإنكليزية','Find by either name');
        const options = packet.rows.map(row => {
            const option = btn('', () => {
                if (selected[i]?.code === row.code) {
                    panes[i+1]?.focus();
                    return;
                }
                clearFrom(i + 1);
                selected[i] = row;
                redrawTrail();
                for (const item of list.children) item.setAttribute('aria-pressed', String(item === option));
                if (i < 2) load(i+1, [], true);
            }, 'area-option');
            option.dataset.code = row.code;
            option.setAttribute('aria-pressed','false');
            option.append(bilingual(row), icon('check'));
            list.append(option);
            return [option, normalize(row.ar + ' ' + row.en)];
        });
        const none = el('p','area-note', t('ما من تطابق في هذه الصفحة','No match on this page'));
        function find() {
            const term = normalize(filter.value);
            let count = 0;
            for (const [item, label] of options) {
                item.hidden = !label.includes(term);
                if (!item.hidden) count++;
            }
            none.hidden = count !== 0;
            total.textContent = String(count);
        }
        filter.addEventListener('input', find);
        find();
        pane.append(filter, list, none);
        const pages = box('area-pages');
        if (history.length) pages.append(btn(t('السابق', 'Previous'), () => load(i,history.slice(0,-1),true)));
        if (packet.next) pages.append(btn(t('التالي', 'Next'), () => load(i,[...history, packet.next],true)));
        if (pages.childElementCount) pane.append(pages);
    }
    async function load(i, history = [], move = false) {
        clearFrom(i);
        const pane = panes[i];
        const params = new URLSearchParams();
        if (i > 0) params.set('governorate', selected[0].code);
        if (i > 1) params.set('district', selected[1].code);
        if (history.length) params.set('after', history.at(-1));
        pane.replaceChildren(heading(names[i]), el('p','area-note', t('جارٍ التحميل…','Loading…')));
        pane.setAttribute('aria-busy', 'true');
        if (move) pane.focus();
        const request = new AbortController();
        requests[i] = request;
        const timer = setTimeout(() => request.abort(), 8000);
        try {
            const response = await fetch('/api/v1/platform/geography' + (params.size ? '?' + params : ''),
                {cache:'no-store', credentials:'same-origin', headers:{Accept:'application/json'}, signal:request.signal});
            if (requests[i] !== request) return;
            if ([401,403].includes(response.status)) {
                closeDirectory();
                for (const node of panes) node.replaceChildren();
                trail.replaceChildren();
                location.replace('/platform/sign-in');
                return;
            }
            if (!response.ok) throw Error('Directory unavailable');
            const data = await response.json();
            if (requests[i] !== request) return;
            if (data.level !== levels[i] || !Array.isArray(data.rows) || data.rows.length > 25 ||
                data.rows.some(r => !r || !['code','ar','en'].every(k => typeof r[k] === 'string')) ||
                (data.next !== null && (!data.rows.length || data.rows.at(-1).code !== data.next))) throw Error('Invalid response');
            showPage(i, data, history);
        } catch {
            if (requests[i] !== request) return;
            pane.replaceChildren(heading(names[i]), el('p','area-note',t('تعذّر فتح هذا المستوى','Could not load this level')),
                btn(t('إعادة المحاولة','Try again'), () => load(i, history, true)));
        } finally {
            clearTimeout(timer);
            if (requests[i] === request) pane.removeAttribute('aria-busy');
        }
    }
    const notice = el('p', 'area-warning', t('دليل جزئي للمراجعة فقط. لا يغيّر عناوين المختبرات.',
        'Partial directory for review only. Laboratory addresses stay unchanged.'));
    load(0);
    return box('area-directory',box('panel area-header',trail,notice),box('area-grid',...panes));
}
