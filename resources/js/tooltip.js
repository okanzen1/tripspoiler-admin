// Küçük ikon düğmelerin yazısı: [data-tip] üstüne gelince hemen altında çıkar (sayfanın üstünde durur, tablo kesmez)
let tip = null;

function hide() {
    tip?.remove();
    tip = null;
}

document.addEventListener('pointerover', (e) => {
    const el = e.target.closest?.('[data-tip]');
    if (!el) return hide();
    if (tip?.owner === el) return;
    hide();
    tip = document.createElement('div');
    tip.owner = el;
    tip.textContent = el.dataset.tip;
    tip.className = 'pointer-events-none fixed z-[100] max-w-60 rounded-lg bg-slate-900 px-2.5 py-1.5 text-center text-xs font-medium text-white shadow-lg';
    document.body.append(tip);
    const box = el.getBoundingClientRect();
    const w = tip.offsetWidth;
    let left = box.left + box.width / 2 - w / 2;
    left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
    let top = box.bottom + 6;
    if (top + tip.offsetHeight > window.innerHeight - 8) top = box.top - tip.offsetHeight - 6;
    tip.style.left = left + 'px';
    tip.style.top = top + 'px';
});
document.addEventListener('scroll', hide, true);
document.addEventListener('click', () => setTimeout(() => tip?.owner && (tip.textContent = tip.owner.dataset.tip), 0));
