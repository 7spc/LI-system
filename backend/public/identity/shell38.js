const by=id=>document.getElementById(id+'38'), palette=by('palette'), input=by('input'),
    body=document.body, root=document.documentElement, home=palette.dataset.dashboard==='yes',
    base=palette.dataset.base, endpoint=base+'?shell=1', mobile=matchMedia('(max-width: 820px)');
let links=[], version=0, query=0, stats;
const t=(ar,en)=>root.lang==='en'?en:ar;
function node(tag,text,cls){
    const el=document.createElement(tag);
    if(text!=null) el.textContent=text;
    if(cls) el.className=cls;
    return el;
}
function link(url,label,icon){
    const a=node('a');
    a.href=url;
    a.title=label;
    if(icon){
        const ns='http://www.w3.org/2000/svg', svg=document.createElementNS(ns,'svg'), u=document.createElementNS(ns,'use');
        u.setAttribute('href','#i-'+icon);
        svg.append(u);
        a.append(svg);
    }
    a.append(node('span',label));
    return a;
}
async function json(url,headers={},payload){
    const res=await fetch(url,{headers:{Accept:'application/json',...headers},cache:'no-store',redirect:'error',
        method:payload?'POST':'GET',body:payload,credentials:'same-origin',signal:AbortSignal.timeout(15000)});
    if(!res.ok) throw Error();
    return res.json();
}
function draw(){
    by('links').replaceChildren(...links.slice(home?1:0).map(([icon,ar,url,en])=>link(url,t(ar,en),icon)));
    highlight();
    if(!stats) return;
    const panel=by('overview'), graph=node('div',null,'graph38'), bars=node('div',null,'bars38');
    graph.append(node('strong',t('طلبات آخر ٧ أيام','Orders · last 7 days')),bars);
    const max=Math.max(1,...Object.values(stats.week));
    for(const [day,count] of Object.entries(stats.week)){
        const col=node('div'), bar=node('progress');
        bar.max=max;
        bar.value=count;
        bar.setAttribute('aria-label',day);
        col.title=day;
        col.append(node('b',count),bar,node('small',day.slice(5).replace('-','/')));
        bars.append(col);
    }
    panel.replaceChildren(graph);
    for(const [label,value,path] of [
        [t('طلبات اليوم','Today’s orders'),stats.orders,'#flow'],
        [t('حجوزات بانتظار القرار','Pending bookings'),stats.pending,'#appointments'],
        [t('تقارير اليوم','Reports today'),stats.reports,'?work=1#reports'],
        [t('المتبقي من حجوزات الشهر','Monthly slots left'),stats.quota==null?'—':Math.max(0,stats.quota-stats.used),'#appointments']
    ]){
        const a=link(base+path,label);
        a.append(node('strong',value));
        panel.append(a);
    }
    panel.hidden=false;
}
function highlight(){
    const items=[...by('links').children];
    items.forEach(a=>a.removeAttribute('aria-current'));
    const active=items.find(a=>a.href===location.href)||items.find(a=>a.href.split('#')[0]===location.href.split('#')[0]);
    active?.setAttribute('aria-current','page');
}
function reveal(){
    highlight();
    if(!location.hash || home) return;
    const item=document.getElementById(location.hash.slice(1));
    if(!item) return;
    for(let p=item;p;p=p.parentElement) if(p.tagName==='DETAILS') p.open=true;
    item.scrollIntoView({block:'center'});
}
function reset(){
    version++;
    links=[];
    stats=null;
    palette.close();
    by('hits').replaceChildren();
    by('links').replaceChildren();
    if(home){by('overview').hidden=true;by('overview').replaceChildren();}
    body.classList.remove('ready38');
}
async function load(){
    const id=++version;
    try{
        const data=await json(endpoint,home?{'X-LI-Overview':'1'}:{});
        if(id!==version) return;
        links=data.links;
        stats=data.stats;
        draw();
        body.classList.add('ready38');
        if(!home){
            const badge=await json(base+'?hub=1',{Accept:'application/vnd.li.hub+json'});
            document.querySelector('.bell38 sup').textContent=badge.total||'';
        }
    }catch{
        if(id===version && !links.length) by('help').textContent=t('تعذر تحميل الأقسام. أعد تحميل الصفحة.','Reload to retry loading sections.');
    }
}
function local(){
    query++;
    const q=input.value.trim().toLowerCase();
    by('hits').replaceChildren(...links.filter(([i,a,u,e])=>(a+' '+e).toLowerCase().includes(q))
        .map(([i,a,u,e])=>link(u,t(a,e),i)));
    by('go').disabled=q.length<2;
}
async function search(){
    const q=input.value.trim();
    if(q.length<2) return;
    local();
    const id=query, note=node('p',t('جارٍ البحث…','Searching…'));
    by('hits').prepend(note);
    try{
        const token=await json('/api/v1/auth/csrf');
        if(id!==query) return;
        const data=await json(endpoint,{'X-CSRF-TOKEN':token.csrf_token},new URLSearchParams({q}));
        if(id!==query) return;
        note.textContent=data.matches.length?t('السجلات','Records'):t('لا توجد سجلات مطابقة','No matching records');
        note.after(...data.matches.map(([type,label,url])=>link(url,(window.liText39?.(type)??type)+' · '+label,'arrow')));
    }catch{note.textContent=t('تعذر البحث. حاول مجدداً.','Search failed. Try again.');}
}
function open(){
    if(document.querySelector('dialog[open]') || (home&&!body.dataset.page38)) return;
    input.value='';
    local();
    palette.showModal();
    input.focus();
}
document.querySelector('.launch38').onclick=open;
by('exit').onclick=()=>palette.close();
palette.onclose=()=>{query++;input.value='';by('hits').replaceChildren();};
by('go').onclick=search;
input.oninput=local;
input.onkeydown=e=>{
    if(e.key==='Enter'&&!e.isComposing){e.preventDefault();search();}
    if(e.key==='ArrowDown') by('hits').querySelector('a')?.focus();
};
by('hits').onclick=e=>{
    const a=e.target.closest('a');
    if(!a) return;
    palette.close();
    if(home&&a.href===palette.dataset.team){e.preventDefault();document.querySelector('[data-tab="home"]').click();}
    if(a.href===location.href) reveal();
};
addEventListener('keydown',e=>{
    if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();open();}
});
function language(){
    if(links.length) draw();
    input.placeholder=t('ابحث عن قسم أو سجل…','Find a section or record…');
    by('help').textContent=t('اكتب حرفين ثم اضغط Enter للبحث في السجلات المتاحة لك.','Type two characters and press Enter to search accessible records.');
    by('go').textContent=t('البحث في السجلات ↵','Search records ↵');
}
language();
if(home){
    addEventListener('workspace38',load);
    addEventListener('clear38',reset);
    if(body.dataset.page38) load();
    new MutationObserver(language).observe(root,{attributes:true,attributeFilter:['lang']});
}else{
    addEventListener('language39',language);
    function pref(key,value){
        try{
            if(value===undefined) return localStorage.getItem('li.appearance.'+key);
            localStorage.setItem('li.appearance.'+key,value);
        }catch{}
    }
    function theme(dark){
        root.dataset.theme=dark?'dark':'light';
        by('theme').querySelector('use').setAttribute('href',dark?'#i-sun':'#i-moon');
    }
    theme(pref('theme')==='dark');
    by('theme').onclick=()=>{theme(root.dataset.theme!=='dark');pref('theme',root.dataset.theme);};
    body.classList.toggle('fold38',pref('fold')==='true');
    function drawer(show){
        body.classList.toggle('open38',show);
        by('veil').hidden=!show;
        by('rail').inert=mobile.matches&&!show;
        by('fold').setAttribute('aria-expanded',String(mobile.matches?show:!body.classList.contains('fold38')));
        if(show) by('close').focus();
    }
    drawer(false);
    mobile.onchange=()=>drawer(false);
    by('fold').onclick=()=>{
        if(!mobile.matches) pref('fold',String(body.classList.toggle('fold38')));
        drawer(mobile.matches);
    };
    by('veil').onclick=by('close').onclick=()=>{drawer(false);by('fold').focus();};
    by('links').onclick=()=>drawer(false);
    addEventListener('keydown',e=>{if(e.key==='Escape'&&body.classList.contains('open38')) by('close').click();});
    addEventListener('hashchange',reveal);
    reveal();
    load();
}
