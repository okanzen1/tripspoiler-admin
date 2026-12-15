// "Sitede göster" düğmeleri (x-admin.view-on-site): yayın anahtarı değişince sayfa yenilenmeden açılır/kapanır
document.addEventListener('toggled', (e) => {
    const action = e.target.action;
    if (!action) return;
    document.querySelectorAll('[data-view-site][data-toggle-url]').forEach((link) => {
        if (new URL(link.dataset.toggleUrl, location.href).href !== action) return;
        const on = !!e.detail?.active;
        if (on) {
            link.removeAttribute('aria-disabled');
            link.removeAttribute('tabindex');
        } else {
            link.setAttribute('aria-disabled', 'true');
            link.setAttribute('tabindex', '-1');
        }
        link.title = on ? link.dataset.onTitle : link.dataset.offTitle;
    });
});
