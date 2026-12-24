const form = document.querySelector('#apply');
const steps = [...form.querySelectorAll('fieldset')];
const next = document.querySelector('#next');
const back = document.querySelector('#back');
const summary = document.querySelector('#summary');
let index = 0;

function updatePlan() {
    const plan = document.querySelector('input[name=tier]:checked');
    const term = document.querySelector('#term').value;
    const slots = Number(plan?.dataset.slots);
    const number = n => n.toLocaleString('en-US');
    document.querySelector('#plan-title').textContent = plan ? 'تفاصيل الباقة · ' + plan.dataset.name : 'تفاصيل الباقة';
    document.querySelector('#plan-capacity').textContent = plan
        ? number(slots) + ' حجز شهرياً عبر تطبيق المريض' : 'اختر إحدى الباقات أعلاه لمعاينة السعة.';
    document.querySelector('#plan-daily').textContent = plan
        ? 'حوالي ' + number(Math.round(slots / 26)) + ' حجز باليوم على أساس 26 يوم عمل. هذا متوسط تقريبي وليس حدّاً يومياً.' : '';
    document.querySelector('#plan-period').textContent = term === 'yearly'
        ? 'اشتراك سنوي لمدة 12 شهراً. تتجدد الحصة شهرياً.' +
          (plan ? ' مجموع الحصص خلال السنة ' + number(slots * 12) + ' حجز.' : '')
        : term === 'monthly' ? 'اشتراك شهري لمدة شهر واحد. تتجدد الحصة مع تجديد الاشتراك.'
        : 'اختر مدة الاشتراك لعرض تفاصيلها.';
}
form.addEventListener('change', event => {
    if (['tier','term'].includes(event.target.name)) updatePlan();
});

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
    if (i === 3) updatePlan();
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
let sending = false;
form.addEventListener('submit', async event => {
    event.preventDefault();
    if (!next.hidden || sending) return;
    const submit = form.querySelector('[type=submit]');
    const status = document.querySelector('#send-status');
    const message = text => {
        status.textContent = text;
        status.hidden = false;
        status.scrollIntoView({block:'center'});
    };
    sending = submit.disabled = back.disabled = true;
    submit.textContent = 'جارٍ إرسال الطلب…';
    status.hidden = true;
    try {
        const response = await fetch(form.action, {
            method:'POST', body:new FormData(form), credentials:'same-origin',
            redirect:'error', signal:AbortSignal.timeout(30000)
        });
        if (response.status === 202) {
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const receipt = page.querySelector('main [role=status]');
            if (!receipt) throw new Error();
            form.reset();
            document.querySelector('main').replaceWith(page.querySelector('main'));
            window.scrollTo(0,0);
            return;
        }
        const messages = {
            419:'انتهت صلاحية الجلسة. افتح الاستمارة مجدداً قبل الإرسال.',
            422:'راجع الاسم والبريد التجريبي وحجم الصور. استخدم زر السابق لتصحيح المعلومات.',
            429:'تعذّر استقبال طلب جديد الآن. انتظر قليلاً وراجع صندوق التجربة قبل إعادة المحاولة.'
        };
        message(messages[response.status] || 'تعذّر إرسال الطلب. بقيت بياناتك في هذه الصفحة.');
    } catch {
        message('لم نتأكد من الاستلام. راجع صندوق التجربة قبل المحاولة مرة أخرى.');
    } finally {
        sending = submit.disabled = back.disabled = false;
        submit.textContent = 'إرسال طلب التسجيل';
    }
});
next.onclick = advance;
back.onclick = () => show(index-1);
show(0);
