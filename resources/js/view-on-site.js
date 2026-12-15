// "Sitede göster" düğmeleri (x-admin.view-on-site): yayında değilken tıklanmaz; yayın anahtarı değişince yenilemeden güncellenir
document.addEventListener('click', (e) => {
    const link = e.target.closest?.('[data-view-site][aria-disabled="true"]');
    if (link) e.preventDefault();
}, true);

document.addEventListener('toggled', (e) => {
    const action = e.target.action;
    if (!action) return;
    document.querySelectorAll('[data-view-site][data-toggle-url]').forEach((link) => {
        if (new URL(link.dataset.toggleUrl, location.href).href !== action) return;
        const on = !!e.detail?.active;
        if (on) link.removeAttribute('aria-disabled');
        else link.setAttribute('aria-disabled', 'true');
        link.dataset.tip = on ? link.dataset.onTip : link.dataset.offTip;
    });
});
