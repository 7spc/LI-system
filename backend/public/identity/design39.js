(()=>{
    'use strict';
    const root=document.documentElement, surface=document.currentScript.dataset.surface;
    root.dataset.surface=surface;
    if(surface==='dash') return; // Both dashboards own their language controls.
    const key='li.appearance.language';
    function preference(value){
        try{
            if(value) localStorage.setItem(key,value);
            return localStorage.getItem(key);
        }catch{return null;}
    }
    if(surface==='portal'){
        document.addEventListener('DOMContentLoaded',()=>{
            const button=document.getElementById('language');
            if(preference()==='en') button.click();
            button.addEventListener('click',()=>preference(root.lang));
        });
        return;
    }
    const words=window.liWords39;
    const en=()=>root.lang==='en';
    const original=new WeakMap();
    function setLanguage(lang){
        root.lang=lang;
        root.dir=en()?'ltr':'rtl';
    }
    setLanguage(preference()==='en'?'en':'ar');
    const text=window.liText39=value=>{
        const k=value.trim();
        return en() && Object.hasOwn(words,k)?value.replace(k,words[k]):value;
    };
    window.liPlans39=()=>{
        document.querySelectorAll('#plan-options input[name=tier]').forEach(radio=>{
            const label=radio.closest('label'), data=radio.dataset;
            label.querySelector('b').textContent=en()?data.english:data.name;
            label.querySelector('[data-capacity]').textContent=Number(data.slots).toLocaleString('en-US')+
                (en()?' bookings per month':' حجز شهرياً');
        });
    };
    function translate(el){
        for(const n of el.childNodes){
            if(n.nodeType!==Node.TEXT_NODE) continue;
            const source=original.get(n)??n.data;
            if(!Object.hasOwn(words,source.trim())) continue;
            original.set(n,source);
            const target=text(source);
            if(target!==n.data) n.data=target;
        }
    }
    document.addEventListener('DOMContentLoaded',()=>{
        const button=document.createElement('button');
        button.type='button';
        button.id='language39';
        const lab=surface==='lab';
        if(lab) document.getElementById('theme38').before(button);
        else {
            const header=document.querySelector('.entry-top, header .wrap, main header');
            if(header) header.append(button);
            else (document.querySelector('main')||document.body).prepend(button);
        }
        const attrs=[];
        for(const el of document.querySelectorAll('[placeholder],[aria-label],[title]')){
            for(const attr of ['placeholder','aria-label','title']){
                const ar=el.getAttribute(attr);
                if(ar&&Object.hasOwn(words,ar)) attrs.push([el,attr,ar]);
            }
        }
        const entry='title,.review-head span,h1,h2,h3,p,legend,label,button,a,small,li,summary,th,dt,caption,summary strong,option[value],.alert,.form-text,#setup-status,#confirmation-status';
        function apply(){
            button.textContent=en()?'عربي':'EN';
            button.lang=en()?'ar':'en';
            button.title=button.ariaLabel=en()?'العربية':'English';
            for(const el of document.querySelectorAll(lab?'[data-ui39],#rail38 a span':entry)){
                if(el.matches('option')&&el.value&&el.closest('#governorate,#district,#subdistrict')) continue;
                if(el.closest('#summary,.secret,.choice,pre,code,textarea,bdi')) continue;
                translate(el);
            }
            for(const [el,attr,ar] of attrs) el.setAttribute(attr,text(ar));
            if(!lab) window.liPlans39();
            window.dispatchEvent(new Event('language39'));
        }
        window.addEventListener('receipt39',apply);
        button.onclick=()=>{
            setLanguage(en()?'ar':'en');
            preference(root.lang);
            apply();
        };
        for(const status of document.querySelectorAll('#notice,#setup-status,#confirmation-status,#send-status,#plan-change')){
            new MutationObserver(()=>translate(status)).observe(status,{childList:true,characterData:true,subtree:true});
        }
        apply();
    });
})();
