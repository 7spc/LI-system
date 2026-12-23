const form = document.querySelector('#apply');
const steps = [...form.querySelectorAll('fieldset')];
const next = document.querySelector('#next');
const back = document.querySelector('#back');
const summary = document.querySelector('#summary');
let index = 0;

function review() {
    summary.replaceChildren();
    for (const field of form.querySelectorAll('input,select')) {
        if (['hidden','checkbox'].includes(field.type) || !field.value ||
            (field.type === 'radio' && !field.checked)) continue;
        const label = document.createElement('dt');
        const value = document.createElement('dd');
        label.textContent = field.type === 'radio' ? 'الباقة' : field.labels[0].textContent;
        value.textContent = field.type === 'radio' ? field.labels[0].textContent :
            field.files ? field.files[0].name : field.selectedOptions ? field.selectedOptions[0].textContent : field.value;
        summary.append(label, value);
    }
}
function show(i) {
    index = i;
    steps.forEach((step,j) => {step.hidden = j !== i;});
    back.disabled = !i;
    next.hidden = i === steps.length - 1;
    if (next.hidden) review();
    next.textContent = i === steps.length - 2 ? 'مراجعة الطلب' : 'التالي';
    document.querySelector('#counter').textContent = (i+1)+' / '+steps.length;
    const legend = steps[i].querySelector('legend');
    legend.tabIndex = -1;
    legend.focus();
}
function advance() {
    for (const field of steps[index].elements) {
        if (!field.reportValidity()) return;
    }
    if (index < steps.length - 1) show(index+1);
}
for (const file of form.querySelectorAll('[type=file]')) {
    file.onchange = () => file.setCustomValidity(file.files[0]?.size > 524288 ? 'حجم الصورة يتجاوز 512 كيلوبايت' : '');
}
form.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.tagName === 'INPUT' && !next.hidden) {
        event.preventDefault();
        advance();
    }
});
form.addEventListener('invalid', event => {
    const step = event.target.closest('fieldset');
    if (step?.hidden) show(steps.indexOf(step));
}, true);
form.addEventListener('submit', event => {if (!next.hidden) event.preventDefault();});
next.onclick = advance;
back.onclick = () => show(index-1);
show(0);
