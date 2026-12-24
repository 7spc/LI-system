// The DOM is a presentation surface only. All values from the feed stay text.
export const $ = selector => document.querySelector(selector);
export const en = () => document.documentElement.lang === 'en';
export const t = (ar, english) => en() ? english : ar;
export function el(tag, cls = '', ...children) {
    const item = document.createElement(tag);
    if (cls) item.className = cls;
    item.append(...children);
    return item;
}
export const box = (cls, ...nodes) => el('div', cls, ...nodes);
export function svg(tag, attrs) {
    const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
    return node;
}
export function icon(id) {
    const i = svg('svg', { 'aria-hidden': true, class: 'ico' });
    i.append(svg('use', { href: '#i-' + id }));
    return i;
}
export function btn(title, fn, cls = 'minor', glyph = '') {
    const node = el('button', cls);
    node.type = 'button';
    if (glyph) node.append(icon(glyph));
    if (title) node.append(title);
    node.addEventListener('click', fn);
    return node;
}
export function titleFor(item, text) {
    item.title = text;
    item.setAttribute('aria-label', text);
    return item;
}
export function choose(label, options, current, change) {
    const node = titleFor(el('select'), label);
    for (const [key, title] of options) node.add(new Option(title, key));
    node.value = current;
    node.addEventListener('change', () => change(node.value));
    return node;
}
export const heading = (title, ...extra) => box('panel-head', el('h2', '', title), ...extra);
export const empty = (title, text, glyph = 'requests') => box('empty', icon(glyph), el('strong', '', title), el('p', '', text));
export const clock = (stamp, opts) => new Intl.DateTimeFormat(t('ar-IQ-u-nu-latn', 'en-GB'),
    { timeZone: 'Asia/Baghdad', ...opts }).format(stamp * 1000);
export const dateTime = stamp => clock(stamp, { day: 'numeric', month: 'short', year: 'numeric', hour:'2-digit', minute:'2-digit' });
export const phases = () => ({
    review: t('بانتظار المراجعة', 'Awaiting review'), held: t('موقوفة للمطابقة', 'On hold'),
    approved: t('بانتظار التفعيل', 'Awaiting activation'), active: t('مختبرات مفعّلة', 'Activated labs')
});
export const tiers = () => {
    const names = [...document.querySelectorAll('#catalog-names [data-plan]')];
    if (names.length) return Object.fromEntries(names.map(n=>[n.dataset.plan,en()?n.dataset.english:n.dataset.arabic]));
    return ({
    diamond:t('ماسي','Diamond'), platinum:t('بلاتيني','Platinum'), gold:t('ذهبي','Gold'),
    silver:t('فضي','Silver'), bronze:t('برونزي','Bronze')
});
};
export const terms = () => ({ monthly:t('شهري','Monthly'), yearly:t('سنوي','Annual') });
export const reviewable = row => row.phase === 'review' || row.phase === 'held';
export const statusName = row => ({
    review:row.verified ? t('جاهز للقرار','Verified') : t('للمراجعة','Review'),
    held:t('للمطابقة','On hold'), approved:t('بانتظار التفعيل','Pending setup'), active:t('تم التفعيل','Activated')
})[row.phase];
export function badge(row) {
    return el('span', 'status ' + row.phase, statusName(row));
}
export function labBadge(row) {
    const colour = [...row.id].reduce((v, c) => (v + c.charCodeAt(0)) % 5, 0);
    return el('span', 'lab-icon tone' + colour, icon(['labs','copy','leaf','heart','security'][colour]));
}
export const normalize = txt => txt.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/[ى]/g, 'ي')
    .replace(/[ة]/g, 'ه').replace(/[ً-ْـ]/g, '').replace(/[٠-٩]/g, c => String(c.charCodeAt(0) - 1632)).trim();
export function elapsed(start, end) {
    const mins = Math.max(0, Math.floor((end - start) / 60));
    if (!mins) return t('الآن','Now');
    if (mins < 60) return t(mins + ' د', mins + ' min');
    if (mins < 1440) return t(Math.floor(mins / 60) + ' س', Math.floor(mins / 60) + ' h');
    return t(Math.floor(mins / 1440) + ' يوم', Math.floor(mins / 1440) + ' d');
}
export function numbered(label, number, glyph) {
    return box('numbered', box('line', icon(glyph), el('strong', '', label)), el('bdi', '', String(number)));
}
export function progression(row) {
    const labels = [t('تأكيد البريد','Email verified'), t('إجازة المختبر','Laboratory licence'),
        t('صفة مقدّم الطلب','Applicant authority'), t('قرار الموافقة','Approval'), t('تفعيل المدير','Manager activation')];
    const count = row.phase === 'active' ? 5 : row.phase === 'approved' ? 4 : row.verified ? 3 : 1;
    const ol = el('ol', 'steps');
    labels.slice(0, Math.min(5, Math.max(3, count + 1))).forEach((label, i) => {
        const done = i < count;
        const description = done ? t('مكتمل','Completed') : i === count ? t('التالي','Next') : t('لاحقاً','Upcoming');
        ol.append(el('li', done ? 'done' : i === count ? 'next' : '',
            el('span', '', done ? icon('check') : ''), label, el('small', 'visually-hidden', ' ' + description)));
    });
    return ol;
}
