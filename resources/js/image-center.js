// Yönetim › Resim üretim merkezi: ChatGPT, Gemini ve Flow sırası yan yana (durum, liste, durdur, aktar), betik durumu.
// Sıra tarayıcıda durduğu için (chatgpt-queue.js) bu kısım burada; sayılar ve son işler sunucudan gelir (data-live).
import { t } from './i18n';
import { toast } from './toast';
import { cancelMany, ENGINES, lane, moveHalf, moveToFront, snapshot, stopAll, switchEngine, unpause } from './chatgpt-queue';
import { engineName } from './image-engine';
import { logoSvg } from './engine-logos';

const esc = (text) => String(text ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
const svg = (paths, cls = 'size-5') => `<svg class="${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
const SPIN = '<path d="M21 12a9 9 0 1 1-6.2-8.6"/>';
const STOP = '<rect x="6" y="6" width="12" height="12" rx="2" fill="currentColor" stroke="none"/>';
const SWAP = '<path d="M7 7h11l-3-3M17 17H6l3 3"/>';
const ago = (since) => {
    const s = Math.max(0, Math.round((Date.now() - since) / 1000));
    return s < 60 ? t(':s sn', { s }) : t(':m dk :s sn', { m: Math.floor(s / 60), s: s % 60 });
};

const root = document.querySelector('[data-image-center]');

if (root) {
    // --- Betik durumu ---
    const scriptBox = root.querySelector('[data-ic-script]');
    const latest = root.dataset.scriptVersion;
    const drawScript = () => {
        const have = document.documentElement.dataset.tsHelper;
        const old = have && latest && parseFloat(have) < parseFloat(latest);
        const tone = !have ? 'bg-red-50 text-red-800 ring-red-200' : old ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-emerald-50 text-emerald-800 ring-emerald-200';
        const text = !have ? t('Bu tarayıcıda betik kurulu değil (ya da Tampermonkey kapalı). Resimler kendiliğinden kaydedilmez.')
            : old ? t('Betik eski (kurulu :have, güncel :latest). Flow ve AI Mode için güncelle: Tampermonkey sayfasında "Güncelle"ye bas, sonra bu sayfayı yenile.', { have, latest })
            : t('Betik kurulu ve güncel (:have). ChatGPT, Gemini, Flow ve AI Mode hazır.', { have });
        if (scriptBox.dataset.key === tone + text) return;
        scriptBox.dataset.key = tone + text;
        scriptBox.innerHTML = `<div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl px-5 py-3.5 text-sm ring-1 ${tone}"><p class="font-medium">${esc(text)}</p>`
            + (!have || old ? `<a href="/tripspoiler-chatgpt.user.js" target="_blank" rel="noopener" class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-current/20">${esc(have ? t('Güncelle') : t('Kur'))}</a>` : '')
            + '</div>';
    };

    // --- İki sıra ---
    const TONE = {
        chatgpt: { icon: 'from-emerald-500 to-emerald-700', ring: 'ring-emerald-200', num: 'text-emerald-600', run: 'bg-emerald-50/70', head: 'bg-emerald-50/50' },
        gemini: { icon: 'from-blue-500 to-indigo-600', ring: 'ring-blue-200', num: 'text-blue-600', run: 'bg-blue-50/70', head: 'bg-blue-50/50' },
        flow: { icon: 'from-violet-500 to-purple-700', ring: 'ring-violet-200', num: 'text-violet-600', run: 'bg-violet-50/70', head: 'bg-violet-50/50' },
        aimode: { icon: 'from-cyan-500 to-cyan-700', ring: 'ring-cyan-200', num: 'text-cyan-600', run: 'bg-cyan-50/70', head: 'bg-cyan-50/50' },
    };
    const BADGE = { chatgpt: 'bg-emerald-100 text-emerald-800', gemini: 'bg-blue-100 text-blue-800', flow: 'bg-violet-100 text-violet-800', aimode: 'bg-cyan-100 text-cyan-800' };
    const SHOW = 60;
    const lanesBox = root.querySelector('[data-ic-lanes]');
    // Geniş ekranda iki bağımsız sütun (solda ChatGPT + Flow, sağda Gemini + AI Mode): bir kart kısalınca altındaki yukarı kayar.
    // Dar ekranda sütunlar yok sayılır (contents), kartlar order ile ENGINES sırasında alt alta durur.
    const columns = [0, 1].map(() => {
        const column = document.createElement('div');
        column.className = 'contents lg:flex lg:min-w-0 lg:flex-1 lg:flex-col lg:gap-4';
        lanesBox.append(column);
        return column;
    });
    const panels = Object.fromEntries(ENGINES.map((engine, i) => {
        const panel = document.createElement('div');
        panel.style.order = i;
        columns[i % 2].append(panel);
        panel.addEventListener('click', (event) => {
            const button = event.target.closest('[data-do]');
            if (!button) return;
            const to = button.dataset.to;
            ({
                stop: () => stopAll(engine),
                unpause: () => { unpause(engine); toast(t(':engine sınır beklemesi kaldırıldı, hemen dener.', { engine: engineName(engine) })); },
                half: () => moveHalf(engine, to),
                front: () => moveToFront(button.dataset.key),
                swap: () => switchEngine(button.dataset.key, to),
                cancel: () => cancelMany([button.dataset.key]),
            })[button.dataset.do]?.();
            draw();
        });
        return [engine, panel];
    }));

    const drawPanel = (engine, snap) => {
        const panel = panels[engine];
        const c = TONE[engine];
        const name = engineName(engine);
        const others = ENGINES.filter((other) => other !== engine);
        const info = lane(engine);
        const running = snap.running.find((entry) => entry.engine === engine);
        const waiting = snap.waiting.filter((entry) => entry.engine === engine);
        const slow = running && Date.now() - running.startedAt > 4 * 60 * 1000;
        const left = waiting.length + (running ? 1 : 0);
        const state = running ? (slow ? [t('Takılmış olabilir'), 'bg-amber-100 text-amber-800'] : [engine === 'flow' ? t('Enter bekliyor / üretiyor') : t('Üretiyor'), BADGE[engine]])
            : info.stale ? [t('Sayfayı yenile'), 'bg-amber-100 text-amber-800']
            : info.pausedUntil ? [t('Sınır dolu'), 'bg-orange-100 text-orange-800']
            : left ? [t('Açılıyor'), 'bg-slate-100 text-slate-600'] : [t('Boş'), 'bg-slate-100 text-slate-500'];
        const key = JSON.stringify([info.stale, running?.key, running && Math.floor((Date.now() - running.startedAt) / 5000), waiting.slice(0, SHOW).map((w) => w.key), waiting.length, info.pausedUntil, info.done]);
        if (panel.dataset.key === key) return;
        panel.dataset.key = key;

        const button = (action, label, cls, extra = '') => `<button type="button" data-do="${action}" ${extra} class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition ${cls}">${label}</button>`;
        let html = `<div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ${left ? c.ring : 'ring-slate-200'}">`
            // başlık
            + `<div class="flex items-center gap-4 p-5 ${c.head}">`
            + `<span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-gradient-to-br text-white shadow-sm ${c.icon}">${running ? svg(SPIN, 'size-6 animate-spin') : logoSvg(engine, 'size-6')}</span>`
            + `<div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><h2 class="text-base font-semibold text-slate-900">${esc(t(':engine sırası', { engine: name }))}</h2><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold ${state[1]}">${esc(state[0])}</span></div>`
            + `<p class="mt-0.5 text-xs text-slate-500">${esc(info.pausedUntil ? (info.pauseText && (engine === 'flow' || engine === 'aimode') ? info.pauseText : t('Günlük sınır dolu, saat :time\'de kendiliğinden devam eder.', { time: info.pausedUntil })) : engine === 'flow' ? t('Flow sekmesi öne açılır, tarif yazılı gelir: Enter\'a sen basarsın, gerisi kendiliğinden.') : t('Bu sıraya eklenen resimleri sadece :engine yapar, tek tek.', { engine: name }))}</p></div>`
            + `<div class="flex shrink-0 gap-5 text-right"><div><b class="block text-3xl font-bold leading-none tabular-nums ${left ? c.num : 'text-slate-300'}">${left}</b><span class="text-[11px] text-slate-500">${esc(t('sırada'))}</span></div>`
            + `<div><b class="block text-3xl font-bold leading-none tabular-nums text-slate-700">${info.done}</b><span class="text-[11px] text-slate-500">${esc(t('bugün yapıldı'))}</span></div></div></div>`
            // düğmeler
            + '<div class="flex flex-wrap gap-2 border-y border-slate-100 px-5 py-2.5">'
            + (left ? button('stop', svg(STOP, 'size-3') + esc(t('Bu sırayı durdur')), 'text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50') : '')
            + (waiting.length > 1 ? others.map((other) => button('half', svg(SWAP, 'size-3.5') + esc(t('Yarısını :other sırasına aktar', { other: engineName(other) })), 'text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50', `data-to="${other}" data-tip="${esc(t('Bekleyenlerin son yarısı :other sırasına geçer; ikisi aynı anda yapar', { other: engineName(other) }))}"`)).join('') : '')
            + (info.pausedUntil ? button('unpause', esc(t('Sınırı bekleme, hemen dene')), 'text-orange-800 ring-1 ring-orange-200 hover:bg-orange-50') : '')
            + (!left ? `<p class="py-1.5 text-xs text-slate-500">${esc(t('Sıra boş. Blog, rehber, yerler ya da aktivitelerde ":engine sırasına ekle"ye bas.', { engine: name }).replace(':engine', name))}</p>` : '')
            + '</div>';
        // liste
        if (left) {
            html += '<ul class="max-h-[32rem] divide-y divide-slate-100 overflow-y-auto">';
            if (running) {
                html += `<li class="flex items-center gap-3 px-5 py-2.5 ${slow ? 'bg-amber-50' : c.run}">`
                    + `<span class="grid size-7 shrink-0 place-items-center rounded-lg bg-gradient-to-br text-white ${c.icon}">${svg(SPIN, 'size-4 animate-spin')}</span>`
                    + `<span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">${esc(running.title || t('bir resim'))}</span>`
                    + `<span class="shrink-0 text-xs ${slow ? 'font-semibold text-amber-800' : 'text-slate-500'}">${esc(slow ? t('takılmış olabilir') : t('üretiyor'))} · ${esc(ago(running.startedAt))}</span>`
                    + button('cancel', esc(t('İptal')), 'text-rose-700 hover:bg-rose-50', `data-key="${esc(running.key)}"`) + '</li>';
            }
            waiting.slice(0, SHOW).forEach((entry, i) => {
                html += '<li class="group flex items-center gap-3 px-5 py-2">'
                    + `<span class="grid size-7 shrink-0 place-items-center rounded-lg bg-slate-100 text-xs font-semibold tabular-nums text-slate-600">${i + 1}</span>`
                    + `<span class="min-w-0 flex-1 truncate text-sm text-slate-700">${esc(entry.title || t('bir resim'))}</span>`
                    + '<span class="flex shrink-0 gap-0.5 opacity-60 transition group-hover:opacity-100">'
                    + (i ? button('front', esc(t('Öne al')), 'text-slate-600 hover:bg-slate-100', `data-key="${esc(entry.key)}"`) : '')
                    + others.map((other) => button('swap', esc(t('→ :other', { other: engineName(other) })), 'text-slate-600 hover:bg-slate-100', `data-key="${esc(entry.key)}" data-to="${other}" data-tip="${esc(t(':other sırasına geçir', { other: engineName(other) }))}"`)).join('')
                    + button('cancel', esc(t('Çıkar')), 'text-rose-700 hover:bg-rose-50', `data-key="${esc(entry.key)}"`)
                    + '</span></li>';
            });
            html += '</ul>';
            if (waiting.length > SHOW) html += `<p class="border-t border-slate-100 px-5 py-2.5 text-xs text-slate-500">${esc(t('… ve :n resim daha', { n: waiting.length - SHOW }))}</p>`;
        }
        html += '</div>';
        if (panel.dataset.html === html) return; // değişmediyse dokunma (her saniye baştan çizmek sayfayı yoruyordu)
        panel.dataset.html = html;
        panel.innerHTML = html;
    };

    const draw = () => {
        drawScript();
        const snap = snapshot();
        ENGINES.forEach((engine) => drawPanel(engine, snap));
    };
    window.addEventListener('storage', draw);
    draw();
    setInterval(draw, 1000);
    // sayılar ve son işler: 60 sn'de bir, sekme arkadayken hiç (2026-12-25: 20 sn'de bir bütün sayfa yeniden hazırlanıyordu);
    // sekmeye dönünce hemen. Sıranın kendisi (resim üretimi) bundan bağımsız, arkada da yürür.
    setInterval(() => { if (!document.hidden) window.liveRefresh?.(); }, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) window.liveRefresh?.(); });
}

// Zil: resim üretimi sürerken çevirideki gibi dönen işaret + menüde sıra başına bir satır (her panel sayfasında)
const bellSpin = document.querySelector('[data-image-running]');
const bellStatus = document.querySelector('[data-image-status]');
if (bellSpin && bellStatus) {
    const spin = '<svg class="size-3.5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-20"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>';
    const drawBell = () => {
        const { running, waiting, paused } = snapshot();
        const lines = ENGINES.map((engine) => {
            const run = running.find((entry) => entry.engine === engine);
            const count = waiting.filter((entry) => entry.engine === engine).length + (run ? 1 : 0);
            if (!count) return null;
            return t(':engine sırası: :n resim', { engine: engineName(engine), n: count })
                + (run ? ' · ' + t('şimdi: :title', { title: run.title || t('bir resim') }) : paused[engine] ? ' · ' + t('sınır dolu, saat :time\'de devam', { time: paused[engine] }) : '');
        }).filter(Boolean);
        const active = lines.length > 0;
        bellSpin.classList.toggle('hidden', !active);
        bellSpin.classList.toggle('grid', active);
        bellStatus.classList.toggle('hidden', !active);
        bellStatus.classList.toggle('block', active);
        const html = lines.map((line) => `<p class="flex items-center gap-2">${spin}<span class="truncate">${esc(line)}</span></p>`).join('');
        if (bellStatus.dataset.html !== html) {
            bellStatus.dataset.html = html;
            bellStatus.innerHTML = html;
        }
    };
    drawBell();
    setInterval(drawBell, 2000);
    window.addEventListener('storage', drawBell);
}
