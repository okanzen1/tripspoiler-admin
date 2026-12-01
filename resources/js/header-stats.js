// Üst çubuktaki sayılar (components/admin/header-stats + header-today): sayfa yenilenmeden 30 sn'de bir güncellenir.
// Değişen rakam silindir gibi döner (resources/js/roll.js), kutu kısa bir an parlar.
// Sekme arka plandayken sorgulamaz; sekmeye dönünce hemen yeniler.
import { pulse, roll } from './roll';

const header = document.querySelector('[data-header-stats]');
const fields = header ? [...header.querySelectorAll('[data-roll]')] : [];
const format = (n) => new Intl.NumberFormat('tr-TR').format(n);

async function refresh() {
    if (document.hidden) return;
    try {
        const res = await fetch(header.dataset.headerStats, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return;
        const data = await res.json();
        for (const el of fields) {
            const next = Number(data[el.dataset.roll]);
            if (Number.isFinite(next) && roll(el, format(next), true)) pulse(el.closest('.rounded-full'));
        }
    } catch {
        // ağ hatası: bir sonraki turda tekrar dener
    }
}

if (header && fields.length) {
    fields.forEach((el) => roll(el, el.textContent, false));
    setInterval(refresh, 30_000);
    document.addEventListener('visibilitychange', () => !document.hidden && refresh());
}
