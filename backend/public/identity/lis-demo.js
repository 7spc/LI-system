'use strict';
const normalize = text => text.toLowerCase().trim().replace(/[أإآ]/g,'ا')
    .replace(/[٠-٩]/g, n => String('٠١٢٣٤٥٦٧٨٩'.indexOf(n)));
for (const panel of document.querySelectorAll('.panel')) {
    const input = panel.querySelector('input[type=search]');
    if (!input) continue;
    const status = panel.querySelector('#state');
    const rows = [...panel.querySelectorAll('[data-search]')];
    function filter() {
        const q = normalize(input.value);
        for (const row of rows) {
            row.hidden = !normalize(row.dataset.search).includes(q)
                || Boolean(status?.value && status.value !== row.dataset.state);
        }
        panel.querySelector('.none').hidden = rows.some(row => !row.hidden);
    }
    panel.querySelector('.search').hidden = false;
    if (status) {
        panel.querySelector('.filters').hidden = false;
        status.addEventListener('change',filter);
    }
    input.addEventListener('input',filter);
    filter();
}
const feedback=document.querySelector('[role=status]');
if(feedback) {
    const panel = document.getElementById(location.hash.slice(1));
    if (panel?.matches('.panel')) panel.prepend(feedback);
}
window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
