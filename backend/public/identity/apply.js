const form = document.querySelector('#apply');
const steps = [...form.querySelectorAll('fieldset')];
const next = document.querySelector('#next');
const back = document.querySelector('#back');
const summary = document.querySelector('#summary');
let index = 0;

function updatePlan() {
    window.liPlans39();
    const plan = document.querySelector('input[name=tier]:checked');
    const term = document.querySelector('#term').value;
    const slots = Number(plan?.dataset.slots);
    const data = plan?.dataset;
    document.querySelector('#plan-revision').value = data?.revision ?? '';
    document.querySelector('#plan-price').textContent = plan ? (term ? data[term] :
        window.liText39('شهري · ')+data.monthly+window.liText39(' | سنوي · ')+data.yearly) : '';
    const coupon = document.querySelector('#coupon');
    const offerVersion = document.querySelector('#offer-version');
    if (coupon && offerVersion && typeof coupon.value === 'string') {
        offerVersion.value = data?.offer || '';
        const code = coupon.value.trim().toUpperCase();
        coupon.setCustomValidity(code && code !== data?.coupon ? window.liText39('الرمز غير صالح أو انتهت مدة العرض.') : '');
        if (code && code === data?.coupon && term) {
            document.querySelector('#plan-price').textContent = data['deal'+term];
        }
    }
    document.querySelector('#plan-staff').textContent = plan ?
        window.liText39('حسابات الموظفين ')+data.staff+window.liText39('، من ضمنها ')+data.deputies+window.liText39(' لمناصب نواب المدير.') : '';
    document.querySelector('#plan-flags').textContent = plan ?
        window.liText39('قيد التطوير · أولوية البحث ')+data.priority+window.liText39(' · الفروع الإضافية ')+data.branches+
        (data.flags ? ' · '+data.flags.split('، ').map(window.liText39).join(document.documentElement.lang==='en'?', ':'، ') : '')+(data.extra ? ' · '+data.extra : '') : '';
    const number = n => n.toLocaleString('en-US');
    document.querySelector('#plan-title').textContent = plan ? window.liText39('تفاصيل الباقة · ') + (document.documentElement.lang==="en" ? data.english : data.name) : window.liText39('تفاصيل الباقة');
    document.querySelector('#plan-capacity').textContent = plan
        ? number(slots) + window.liText39(' حجز شهرياً عبر تطبيق المريض') : window.liText39('اختر إحدى الباقات أعلاه لمعاينة السعة.');
    document.querySelector('#plan-daily').textContent = plan
        ? window.liText39('حوالي ') + number(Math.round(slots / 26)) + window.liText39(' حجز باليوم على أساس 26 يوم عمل. هذا متوسط تقريبي وليس حدّاً يومياً.') : '';
    document.querySelector('#plan-period').textContent = term === 'yearly'
        ? window.liText39('اشتراك سنوي لمدة 12 شهراً. تتجدد الحصة شهرياً.') +
          (plan ? window.liText39(' مجموع الحصص خلال السنة ') + number(slots * 12) + window.liText39(' حجز.') : '')
        : term === 'monthly' ? window.liText39('اشتراك شهري لمدة شهر واحد. تتجدد الحصة مع تجديد الاشتراك.')
        : window.liText39('اختر مدة الاشتراك لعرض تفاصيلها.');
    const price=document.querySelector('#plan-price');
    if(document.documentElement.lang==='en') price.textContent=price.textContent.replaceAll('د.ع','IQD').replaceAll(' أو ',' or ').replaceAll(' بعد خصم ',' after discount ').replaceAll('السعر غير محدد','Price not set');
}
form.addEventListener('change', event => {
    if (['tier','term'].includes(event.target.name)) updatePlan();
});

window.addEventListener('language39',()=>{
    if(!form.isConnected) return;
    next.textContent = window.liText39(index===steps.length-2?'مراجعة الطلب':'التالي');
    for(const [id,prompt] of [['governorate','اختر المحافظة'],['district','اختر القضاء'],['subdistrict','اختر الناحية أو المركز']]){
        const first=document.getElementById(id)?.options[0];
        if(first && first.value==='') first.textContent=window.liText39(prompt);
    }
    updatePlan();
    if(index===steps.length-1) review();
});
function review() {
    summary.replaceChildren();
    for (const field of form.querySelectorAll('input,select')) {
        if (['hidden','checkbox'].includes(field.type) || !field.value ||
            (field.type === 'radio' && !field.checked)) continue;
        const label = document.createElement('dt');
        const value = document.createElement('dd');
        label.textContent = field.type === 'radio' ? window.liText39('الباقة') : field.labels[0].textContent;
        value.textContent = field.type === 'radio' ? [field.labels[0].textContent,document.querySelector('#plan-price').textContent,document.querySelector('#plan-staff').textContent,document.querySelector('#plan-flags').textContent].join(' · ') :
            field.files ? field.files[0].name : field.selectedOptions ? field.selectedOptions[0].textContent : field.value;
        summary.append(label, value);
    }
}
function show(i) {
    index = i;
    const progress = document.querySelector('#progress');
    if (progress) progress.value = i+1;
    steps.forEach((step,j) => {step.hidden = j !== i;});
    back.disabled = !i;
    next.hidden = i === steps.length - 1;
    if (i === 3) {
        updatePlan();
        if (document.querySelector('#plan-options')) refreshPlans();
    }
    if (next.hidden) review();
    next.textContent = i === steps.length - 2 ? window.liText39('مراجعة الطلب') : window.liText39('التالي');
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
    file.onchange = () => file.setCustomValidity(file.files[0]?.size > 524288 ? window.liText39('حجم الصورة يتجاوز 512 كيلوبايت') : '');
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
    submit.textContent = window.liText39('جارٍ إرسال الطلب…');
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
            window.dispatchEvent(new Event('receipt39'));
            window.scrollTo(0,0);
            return;
        }
        if (response.status === 409) {
            sending = false;
            await refreshPlans(true);
            return;
        }
        const messages = {
            419:window.liText39('انتهت صلاحية الجلسة. افتح الاستمارة مجدداً قبل الإرسال.'),
            422:window.liText39('راجع الاسم والبريد التجريبي وحجم الصور وصلاحية الكوبون ورابط التصحيح. استخدم زر السابق لتصحيح المعلومات.'),
            429:window.liText39('تعذّر استقبال طلب جديد الآن. انتظر قليلاً وراجع صندوق التجربة قبل إعادة المحاولة.')
        };
        message(messages[response.status] || window.liText39('تعذّر إرسال الطلب. بقيت بياناتك في هذه الصفحة.'));
    } catch {
        message(window.liText39('لم نتأكد من الاستلام. راجع صندوق التجربة قبل المحاولة مرة أخرى.'));
    } finally {
        sending = submit.disabled = back.disabled = false;
        submit.textContent = window.liText39('إرسال طلب التسجيل');
    }
});
next.onclick = advance;
back.onclick = () => show(index-1);
show(0);

const options = document.querySelector('#plan-options');
let polling = false;
function versionList(root) {
    return [...root.querySelectorAll('input[name=tier]')].map(el=>el.value+':'+el.dataset.revision+':'+(el.dataset.offer || '')).join(',');
}
async function refreshPlans(force = false) {
    if (!options?.isConnected || sending || (polling && !force) || document.hidden) return;
    const notice = document.querySelector('#plan-change');
    const before = versionList(options);
    polling = true;
    try {
        const response = await fetch('/registration/plans',{cache:'no-store',redirect:'error',signal:AbortSignal.timeout(8000)});
        if (!response.ok) throw new Error();
        const grid = new DOMParser().parseFromString(await response.text(),'text/html').querySelector('.plan-grid');
        if (!grid || !versionList(grid)) throw new Error();
        if (sending || versionList(options) !== before) return;
        if (!force && before === versionList(grid)) {
            if (notice.dataset.error) notice.hidden = true;
            return;
        }
        delete notice.dataset.error;
        const selected = options.querySelector('input:checked');
        const retained = [...grid.querySelectorAll('input')].find(el=>el.value===selected?.value &&
            el.dataset.revision===selected.dataset.revision && el.dataset.offer===selected.dataset.offer);
        const hadFocus = options.contains(document.activeElement);
        options.replaceChildren(grid);
        if (retained && !force) {
            retained.checked = true;
            if (hadFocus) retained.focus();
        } else if (selected || force) {
            form.querySelector('[name=consent]').checked = false;
            if (index >= 3) show(3);
        }
        updatePlan();
        notice.textContent = selected && !retained ? window.liText39('تغيّرت باقتك. راجع التفاصيل واختر الباقة من جديد.') :
            window.liText39('تحدّثت الباقات المتاحة للتسجيل.');
        notice.hidden = false;
    } catch {
        notice.dataset.error = '1';
        notice.textContent = window.liText39('تعذّر تحديث الباقات. سنعيد المحاولة تلقائياً، وسيتم التحقق من السعر عند الإرسال.');
        notice.hidden = false;
        if (force) {
            form.querySelector('[name=consent]').checked = false;
            show(3);
        }
    } finally { polling = false; }
}
if (options) {
    const timer = setInterval(()=>options.isConnected ? (index >= 3 && refreshPlans()) : clearInterval(timer), 5000);
    document.addEventListener('visibilitychange',()=>refreshPlans());
    window.addEventListener('pageshow',()=>refreshPlans());
}
if (options && 'BroadcastChannel' in window) {
    const changes = new BroadcastChannel('li-public-plan-changes');
    changes.onmessage = () => { if (!document.hidden) refreshPlans(); };
    window.addEventListener('pagehide',()=>changes.close(),{once:true});
}

function bindDirectory(container) {
    const tree = JSON.parse(container.dataset.tree);
    const province = document.querySelector('#governorate');
    const district = document.querySelector('#district');
    const area = document.querySelector('#subdistrict');
    function populate(field, names, prompt) {
        field.replaceChildren(new Option(prompt, ''), ...names.map(name => new Option(name, name)));
        field.disabled = names.length === 0;
    }
    function updateAreas() {
        populate(area, tree[province.value]?.[district.value] || [], window.liText39('اختر الناحية أو المركز'));
    }
    function updateDistricts() {
        populate(district, Object.keys(tree[province.value] || {}), window.liText39('اختر القضاء'));
        updateAreas();
    }
    function resetDirectory() {
        populate(province, Object.keys(tree).sort((a,b)=>a.localeCompare(b,'ar')), window.liText39('اختر المحافظة'));
        updateDistricts();
    }
    const point = document.querySelector('#location');
    const map = document.querySelector('#show-point');
    function preview() {
        const [lat, lon] = point.value.split(',').map(Number);
        const valid = !point.validity.patternMismatch && lat >= 29 && lat <= 37.5 && lon >= 38.7 && lon <= 48.7;
        point.setCustomValidity(!point.value || valid ? '' : window.liText39('تحقق من الإحداثيات ضمن نطاق العراق، مثال 33.42, 43.30'));
        map.hidden = !valid;
        if (valid) map.href = 'https://www.openstreetmap.org/?mlat='+lat+'&mlon='+lon+'#map=16/'+lat+'/'+lon;
        else map.removeAttribute('href');
    }
    point.addEventListener('input',preview);
    province.addEventListener('change',updateDistricts);
    district.addEventListener('change',updateAreas);
    form.addEventListener('reset',()=>queueMicrotask(()=>{resetDirectory();preview();}));
    resetDirectory();
}
const directory = document.querySelector('#iraq-directory');
if (directory?.dataset?.tree) {
    bindDirectory(directory);
    document.querySelector('#coupon').addEventListener('input',updatePlan);
    const correction = new URLSearchParams(location.hash.slice(1)).get('correct');
    if (correction) {
        history.replaceState(null,'',location.pathname);
        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = 'correction';
        token.value = correction;
        form.append(token);
        const note = document.createElement('p');
        note.textContent = window.liText39('استكمال طلب سابق. أعد إدخال البيانات المصححة بنفس البريد واختر الباقة مجدداً.');
        form.prepend(note);
    }
}
