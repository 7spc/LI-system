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
