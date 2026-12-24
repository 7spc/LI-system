const toggle = document.querySelector('#language');
toggle.addEventListener('click', () => {
    const en = document.documentElement.lang === 'ar';
    document.documentElement.lang = en ? 'en' : 'ar';
    document.documentElement.dir = en ? 'ltr' : 'rtl';
    for (const item of document.querySelectorAll('[data-en]')) {
        item.dataset.ar ??= item.textContent;
        item.textContent = en ? item.dataset.en : item.dataset.ar;
    }
    toggle.textContent = en ? 'العربية' : 'English';
});

if (document.querySelector('#strand')?.tagName) initialisePortal();
function initialisePortal() {
    const get = id => document.getElementById(id);
    const all = q => [...document.querySelectorAll(q)];
    const t = (ar,en) => document.documentElement.lang === 'ar' ? ar : en;
    const node = (tag,value) => {
        const n=document.createElement(tag);
        if(value!==undefined) n.textContent=value;
        return n;
    };
    const menu = get('menu');
    function closeMenu(){
        menu.setAttribute('aria-expanded','false');
        get('links').classList.remove('open');
    }
    menu.onclick = ()=>menu.setAttribute('aria-expanded',String(get('links').classList.toggle('open')));
    get('links').onclick = closeMenu;
    document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMenu();});
    document.addEventListener('click',e=>{if(!e.target.closest('header')) closeMenu();});
    for(const button of all('[data-dialog]')) button.onclick=()=>get(button.dataset.dialog).showModal();

    // Two strands projected from a rotating helix. Depth changes bead radius and opacity.
    const root=get('helix');
    const svg=(kind,attrs)=>{
        const element=document.createElementNS('http://www.w3.org/2000/svg',kind);
        for(const [key,value] of Object.entries(attrs)) element.setAttribute(key,value);
        root.append(element);
        return element;
    };
    const rails=['#76e7db','#d6f7aa'].map(stroke=>svg('polyline',{stroke,'stroke-width':4,fill:'none',opacity:.65}));
    const rungs=Array.from({length:26},(_,i)=>{
        const y=(i-12.5)*16;
        const line=svg('line',{y1:y,y2:y,stroke:'url(#bridge)','stroke-width':5,'stroke-linecap':'round'});
        const beads=['mint','gold'].map(id=>svg('circle',{cy:y,fill:'url(#'+id+')'}));
        return {line,beads,y};
    });
    let elapsed=0, last=0, frame=0, inView=true;
    const reduce=matchMedia('(prefers-reduced-motion: reduce)');
    let paused=reduce.matches;
    function draw(time) {
        const points=[[],[]];
        rungs.forEach(({line,beads,y},i)=>{
            const phase=i*.365+time*.00056;
            const x=Math.cos(phase)*100;
            line.setAttribute('x1',x);line.setAttribute('x2',-x);
            line.setAttribute('opacity',.25+.42*Math.abs(Math.cos(phase)));
            beads.forEach((bead,j)=>{
                const sign=j?-1:1;
                const depth=sign*Math.sin(phase);
                bead.setAttribute('cx',sign*x);
                bead.setAttribute('r',10+depth*4);
                bead.setAttribute('opacity',.77+depth*.23);
                points[j].push(sign*x+','+y);
            });
        });
        rails.forEach((rail,j)=>rail.setAttribute('points',points[j].join(' ')));
    }
    function tick(now){
        if(now-last>=32){
            elapsed+=Math.min(52,now-last);
            draw(elapsed);last=now;
        }
        frame=requestAnimationFrame(tick);
    }
    function syncMotion(){
        cancelAnimationFrame(frame);
        const btn=get('motion');
        document.body.classList.toggle('paused',paused);
        btn.textContent=paused?'▶':'Ⅱ';
        btn.setAttribute('aria-pressed',String(paused));
        btn.setAttribute('aria-label',paused?t('تشغيل الحركة','Play motion'):t('إيقاف الحركة','Pause motion'));
        if(!paused&&inView&&!document.hidden) frame=requestAnimationFrame(tick);
    }
    draw(0);syncMotion();
    get('motion').onclick=()=>{paused=!paused;syncMotion();};
    document.addEventListener('visibilitychange',syncMotion);
    reduce.addEventListener('change',()=>{paused=reduce.matches;syncMotion();});
    if('IntersectionObserver' in window){
        const observer=new IntersectionObserver(entries=>{
            for(const e of entries) {
                if(e.target===root.ownerSVGElement){inView=e.isIntersecting;syncMotion();}
                else if(e.isIntersecting){e.target.classList.add('visible');observer.unobserve(e.target);}
            }
        });
        observer.observe(root.ownerSVGElement);
        all('.reveal').forEach(el=>observer.observe(el));
    }
    const labels=[
        ['walkins','مراجعات حضورية غير محدودة','Unlimited walk-ins'],
        ['results','التحاليل والنتائج','Lab results'],['delivery','إرسال النتائج للتطبيق','App delivery'],
        ['statistics','الإحصائيات الأساسية','Basic statistics'],['templates','تصميم النتائج','Report templates'],
        ['offers','العروض والخصومات','Promotions'],['finance','التقارير المالية','Financial reports'],
        ['stock','إدارة المخزون','Inventory'],['ai','التحليلات الذكية','AI analytics'],
        ['home','السحب المنزلي','Home collection'],['ads','الحملات الإعلانية','Campaigns'],
        ['devices','ربط الأجهزة','Instruments'],['api','واجهة التكامل','API'],['support','أولوية الدعم','Priority support']
    ];
    let term='monthly',page=0;
    const plans=all('.offer');
    function compare(){
        if(!get('matrix')) return;
        const price = p=> t(p[term],p[term].replace('السعر غير محدد','Price pending').replace('د.ع','IQD').replace(' أو ',' or ').replace('بعد خصم','after discount'));
        for(const card of plans){
            card.querySelector('.price').textContent=price(card.dataset);
            const a=card.querySelector('.choose');
            a.href='/registration/laboratory?tier='+encodeURIComponent(card.dataset.key)+'&term='+term;
        }
        const head=node('thead'),body=node('tbody');
        const row=(title,value,header=false)=>{
            const tr=node('tr'),th=node('th',title);
            th.scope=header?'col':'row';tr.append(th);
            for(const card of plans) {
                const v=value(card.dataset);
                const td=node(header?'th':'td',typeof v==='boolean'?(v?t('نعم','Yes'):t('لا','No')):v);
                if(header)td.scope='col';
                if(v===true)td.className='yes';
                tr.append(td);
            }
            (header?head:body).append(tr);
        };
        row(t('الباقة','Plan'),d=>t(d.ar,d.english),true);
        row(term==='monthly'?t('سعر الشهر','Monthly price'):t('سعر السنة','Annual price'),price);
        row(t('حجوزات شهرياً *','Monthly bookings *'),d=>Number(d.slots).toLocaleString('en-US'));
        row(t('حسابات الموظفين','Staff'),d=>d.staff);
        row(t('النواب ضمن الموظفين','Deputies within staff'),d=>d.deputies);
        row(t('الفروع الإضافية *','Extra branches *'),d=>d.branches);
        row(t('أولوية البحث *','Search priority *'),d=>d.priority);
        labels.forEach(([k,ar,en])=>row(t(ar,en)+' *',d=>d.flags.split(',').includes(k)));
        if(plans.some(c=>c.dataset.extra))row(t('مزايا إضافية *','Extras *'),d=>d.extra||'—');
        get('matrix').replaceChildren(head,body);
    }
    for(const b of all('[data-term]')) b.onclick=()=>{
        term=b.dataset.term;all('[data-term]').forEach(el=>el.setAttribute('aria-pressed',String(el===b)));compare();
    };
    function phone(){
        const slides=[
            [t('مختبرات قريبة','Nearby labs'),[t('مختبر النور','Al Noor Lab'),t('١٫٢ كم · متاح غداً','1.2 km · Tomorrow')],[t('مختبر الرافدين','Rafidain Lab'),t('٢٫٥ كم · موعد صباحي','2.5 km · Morning')]],
            [t('زياراتي','My visits'),[t('زيارة تجريبية','Sample appointment'),t('الأحد · ٩ صباحاً','Sunday · 9 AM')],[t('مختبر النور','Al Noor Lab'),t('معاينة فقط','Preview only')]],
            [t('نتائجي','My results'),[t('تقرير تجريبي','Sample report'),t('جاهز للعرض','Ready to view')],[t('أرشيف التقارير','Report archive'),t('لا توجد بيانات طبية','No clinical data')]]
        ];
        const [title,...list]=slides[page];
        get('screen').replaceChildren(node('h3',title),...list.map(([name,info])=>{
            const card=node('div',name);card.append(node('small',info));return card;
        }));
    }
    for(const b of all('[data-page]')) b.onclick=()=>{
        page=Number(b.dataset.page);all('[data-page]').forEach(el=>el.setAttribute('aria-pressed',String(el===b)));phone();
    };
    function render(){compare();phone();syncMotion();document.title=t('LI System | بوابة المختبرات','LI System | Laboratory portal');}
    toggle.addEventListener('click',render);render();
    const form=get('support');
    if(form) form.onsubmit=async e=>{
        e.preventDefault();
        const submit=form.querySelector('button'),feedback=get('feedback');
        if(submit.disabled)return;
        submit.disabled=true;
        feedback.textContent=t('جارٍ الإرسال…','Sending…');
        try{
            const r=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'},redirect:'error',signal:AbortSignal.timeout(15000)});
            if(r.status!==201){
                feedback.textContent=r.status===422?t('راجع بريد التجربة ونص الرسالة.','Check the test address and message.'):
                  r.status===429?t('انتظر دقيقة قبل إعادة المحاولة.','Please wait one minute.'):t('تعذّر الإرسال. حدّث الصفحة.','Could not send. Refresh the page.');
                return;
            }
            const result=await r.json();
            feedback.textContent=t('تم الاستلام. رقم الرسالة ','Received. Reference ')+result.reference;
            form.reset();
        }catch{feedback.textContent=t('تعذّر تأكيد الاستلام.','Unable to confirm delivery.');}
        finally{submit.disabled=false;}
    };
}
