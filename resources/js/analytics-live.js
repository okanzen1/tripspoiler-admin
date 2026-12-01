// Analitik sayfası sayfa yenilenmeden güncellenir (resources/views/admin/analytics/index.blade.php):
//  - canlı bölüm (şu an sitede + ziyaretçi listesi) 10 sn'de bir: analytics.live
//  - geri kalan her şey (kartlar, grafik, en çok tıklanan sayfalar, dağılımlar) 30 sn'de bir: aynı adres arka planda
// Değişen sayılar silindir gibi döner (roll.js), yeni gelen ziyaretçi satırı yukarıdan kayarak gelir ve kısa parlar.
// Sekme arkadayken ya da arama kutusuna yazılırken yenilemez.
import { initRolls, swapRolling } from './roll';

const root = document.querySelector('[data-live-analytics]');

const busy = () => document.hidden || document.activeElement?.matches('input[type=search], input[name=q]');

async function getDoc(url) {
    const res = await fetch(url, { headers: { Accept: 'text/html', 'X-Live-Refresh': '1' }, credentials: 'same-origin', cache: 'no-store' });
    if (!res.ok || res.redirected) return null;
    return new DOMParser().parseFromString(await res.text(), 'text/html');
}

const rowKeys = (scope) => new Set([...scope.querySelectorAll('tr[data-href]')].map((tr) => tr.dataset.href));

async function refreshLive() {
    if (busy()) return;
    try {
        const doc = await getDoc(root.dataset.url + location.search);
        if (!doc) return;
        const table = root.querySelector('[data-live-part="visitors"]');
        const before = rowKeys(table);
        doc.querySelectorAll('[data-live-part]').forEach((part) => {
            const target = root.querySelector(`[data-live-part="${part.dataset.livePart}"]`);
            if (target) swapRolling(target, part.innerHTML, { pulseSelector: '[data-roll-box]' });
        });
        // yeni gelen (ya da yeniden gelen ve en üste çıkan) ziyaretçi: kayarak gelir, yeşil parlar
        table.querySelectorAll('tr[data-href]').forEach((tr, i) => {
            if (before.size && (!before.has(tr.dataset.href) || i === 0 && [...before][0] !== tr.dataset.href)) tr.classList.add('row-arrive');
        });
        root.querySelector('[data-live-shown]').textContent = table.querySelector('[data-live-count]')?.textContent ?? '0';
        root.querySelector('[data-live-active]').textContent = table.querySelector('[data-live-active-count]')?.textContent ?? '0';
    } catch { /* bir sonraki turda tekrar */ }
}

async function refreshPage() {
    if (busy()) return;
    try {
        const doc = await getDoc(location.href);
        if (!doc) return;
        doc.querySelectorAll('[data-page-part]').forEach((part) => {
            const target = document.querySelector(`[data-page-part="${part.dataset.pagePart}"]`);
            if (!target) return;
            // seçili kart (grafik metriği) yerinde kalsın
            const selected = target.querySelector('[aria-selected="true"]')?.dataset.metric;
            if (selected) part.querySelectorAll('[data-metric]').forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.metric === selected)));
            swapRolling(target, part.innerHTML, { pulseSelector: '[data-metric], tr' });
        });
        const data = doc.getElementById('analytics-data');
        const current = document.getElementById('analytics-data');
        if (data && current && data.textContent !== current.textContent) {
            current.textContent = data.textContent;
            document.dispatchEvent(new CustomEvent('analytics:data', { detail: JSON.parse(data.textContent) }));
        }
    } catch { /* bir sonraki turda tekrar */ }
}

if (root) {
    initRolls();
    setInterval(refreshLive, 10_000);
    setInterval(refreshPage, 30_000);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        refreshLive();
        refreshPage();
    });
}
