// Yönetim › Resim üretim merkezi: araç kartları (ChatGPT sırası / Gemini sırası), sıra listesi, betik durumu.
// Sıra tarayıcıda durduğu için (chatgpt-queue.js) bu kısım burada, sayılar ve son işler sunucudan gelir (data-live).
import { t } from './i18n';
import { toast } from './toast';
import { cancelMany, lane, moveToFront, snapshot, stopAll, unpause } from './chatgpt-queue';
import { engineName, engines, onModeChange, setMode } from './image-engine';

const root = document.querySelector('[data-image-center]');

if (root) {
    const el = (html) => {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        return template.content.firstElementChild;
    };
    const esc = (text) => String(text ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const svg = (paths, cls = 'size-5') => `<svg class="${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    const LOGO = {
        chatgpt: '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/>',
        gemini: '<path d="M12 2c.6 5.4 4.6 9.4 10 10-5.4.6-9.4 4.6-10 10-.6-5.4-4.6-9.4-10-10 5.4-.6 9.4-4.6 10-10z"/>',
    };
    const SPIN = '<path d="M21 12a9 9 0 1 1-6.2-8.6"/>';
    const minutes = (ms) => Math.max(0, Math.floor(ms / 60000));
    const ago = (since) => {
        const s = Math.max(0, Math.round((Date.now() - since) / 1000));
        return s < 60 ? t(':s sn', { s }) : t(':m dk :s sn', { m: Math.floor(s / 60), s: s % 60 });
    };

    // --- Betik durumu ---
    const scriptBox = root.querySelector('[data-ic-script]');
    const latest = root.dataset.scriptVersion;
    const drawScript = () => {
        const have = document.documentElement.dataset.tsHelper;
        const install = scriptBox.closest('main, body').querySelector('a[href$="tripspoiler-chatgpt.user.js"]')?.href || '/tripspoiler-chatgpt.user.js';
        let tone;
        let text;
        if (!have) {
            tone = 'bg-red-50 text-red-800 ring-red-200';
            text = t('Bu tarayıcıda betik kurulu değil (ya da Tampermonkey kapalı). Resimler kendiliğinden kaydedilmez.');
        } else if (latest && parseFloat(have) < parseFloat(latest)) {
            tone = 'bg-amber-50 text-amber-900 ring-amber-200';
            text = t('Betik eski (kurulu :have, güncel :latest). Gemini için güncellemen gerekiyor.', { have, latest });
        } else {
            tone = 'bg-emerald-50 text-emerald-800 ring-emerald-200';
            text = t('Betik kurulu ve güncel (:have). ChatGPT ve Gemini hazır.', { have });
        }
        const key = tone + text;
        if (scriptBox.dataset.key === key) return;
        scriptBox.dataset.key = key;
        scriptBox.innerHTML = '';
        const box = el(`<div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl px-5 py-3.5 text-sm ring-1 ${tone}"><p class="font-medium"></p></div>`);
        box.querySelector('p').textContent = text;
        if (!have || (latest && parseFloat(have) < parseFloat(latest))) {
            const link = el(`<a target="_blank" rel="noopener" class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-current/20 hover:bg-white/70"></a>`);
            link.href = install;
            link.textContent = have ? t('Güncelle') : t('Kur');
            box.append(link);
        }
        scriptBox.append(box);
    };

    // --- Araç kartları ---
    const lanesBox = root.querySelector('[data-ic-lanes]');
    const laneCards = ['chatgpt', 'gemini'].map((engine) => {
        const button = el('<button type="button" class="group flex w-full items-center gap-4 rounded-2xl bg-white p-5 text-left shadow-sm ring-1 transition hover:-translate-y-0.5 hover:shadow-md"></button>');
        button.addEventListener('click', () => {
            const info = lane(engine);
            if (info.on && info.pausedUntil && !info.running) {
                unpause(engine);
                return toast(t(':engine sınır beklemesi kaldırıldı, hemen dener.', { engine: engineName(engine) }));
            }
            const on = new Set(engines());
            if (on.has(engine) && on.size === 1) return toast(t('En az bir araç açık kalmalı. Önce diğerini aç.'), true);
            on.has(engine) ? on.delete(engine) : on.add(engine);
            setMode(on.size === 2 ? 'both' : [...on][0]);
            toast(on.has(engine)
                ? t(':engine açıldı: sıradaki resimleri o da yapacak.', { engine: engineName(engine) })
                : t(':engine kapatıldı. Üretmekte olduğu resim biter, yenisini almaz.', { engine: engineName(engine) }));
        });
        lanesBox.append(button);
        return { engine, button };
    });
    const drawLane = ({ engine, button }) => {
        const info = lane(engine);
        const run = snapshot().running.find((entry) => entry.engine === engine);
        const green = engine === 'chatgpt';
        const slow = run && Date.now() - run.startedAt > 4 * 60 * 1000;
        const state = !info.on ? t('Kapalı') : run ? (slow ? t('Takılmış olabilir') : t('Üretiyor')) : info.pausedUntil ? t('Sınırda') : info.waiting ? t('Sıradakini alıyor') : t('Boşta');
        const detail = !info.on ? t('Açmak için bas. Açınca sıradaki resimleri o da yapar.')
            : run ? `${run.title || t('bir resim')} · ${ago(run.startedAt)}` + (slow ? ' · ' + t('4 dakikayı geçti, birazdan kendiliğinden bırakılır') : '')
            : info.pausedUntil ? t('Günlük sınır dolu, saat :time\'de kendiliğinden devam eder. Hemen denemek için bas.', { time: info.pausedUntil })
            : t('Kapatmak için bas.');
        const badge = !info.on ? 'bg-slate-100 text-slate-500' : slow ? 'bg-amber-100 text-amber-800' : run ? (green ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800') : info.pausedUntil ? 'bg-orange-100 text-orange-800' : 'bg-slate-100 text-slate-600';
        const tone = !info.on ? 'bg-slate-300' : info.pausedUntil && !run ? 'bg-gradient-to-br from-amber-400 to-orange-500' : green ? 'bg-gradient-to-br from-emerald-500 to-emerald-700' : 'bg-gradient-to-br from-blue-500 to-indigo-600';
        button.className = 'group flex w-full items-center gap-4 rounded-2xl bg-white p-5 text-left shadow-sm ring-1 transition hover:-translate-y-0.5 hover:shadow-md '
            + (info.on ? (green ? 'ring-emerald-200' : 'ring-blue-200') : 'ring-slate-200 opacity-75 hover:opacity-100');
        button.innerHTML = `<span class="grid size-12 shrink-0 place-items-center rounded-2xl text-white shadow-sm ${tone}">${svg(run ? SPIN : LOGO[engine], 'size-6' + (run ? ' animate-spin' : ''))}</span>`
            + `<span class="min-w-0 flex-1"><span class="flex items-center gap-2"><span class="text-base font-semibold text-slate-900">${esc(t(':engine sırası', { engine: engineName(engine) }))}</span><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold ${badge}">${esc(state)}</span></span>`
            + `<span class="mt-1 block truncate text-sm text-slate-500">${esc(detail)}</span></span>`
            + `<span class="text-right"><b class="block text-3xl font-bold tabular-nums ${info.on ? (green ? 'text-emerald-600' : 'text-blue-600') : 'text-slate-400'}">${info.done}</b><span class="block text-[11px] text-slate-400">${esc(t('bugün bu tarayıcıda'))}</span></span>`;
    };

    // --- Sıra listesi ---
    const queueBox = root.querySelector('[data-ic-queue]');
    const actions = root.querySelector('[data-ic-actions]');
    const stop = el(`<button type="button" class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-semibold text-rose-700 ring-1 ring-rose-200 transition hover:bg-rose-50">${svg('<rect x="6" y="6" width="12" height="12" rx="2" fill="currentColor" stroke="none"/>', 'size-4')}<span></span></button>`);
    stop.querySelector('span').textContent = t('Hepsini durdur');
    stop.addEventListener('click', () => { stopAll(); draw(); });
    actions.append(stop);
    queueBox.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ic-do]');
        if (!button) return;
        if (button.dataset.icDo === 'front') moveToFront(button.dataset.key);
        else cancelMany([button.dataset.key]);
        draw();
    });
    const SHOW = 100;
    const drawQueue = () => {
        const { running, waiting, resumeAt } = snapshot();
        stop.hidden = !running.length && !waiting.length;
        const key = JSON.stringify([running.map((r) => [r.key, r.engine, Math.floor((Date.now() - r.startedAt) / 5000)]), waiting.slice(0, SHOW).map((w) => w.key), waiting.length, resumeAt]);
        if (queueBox.dataset.key === key) return;
        queueBox.dataset.key = key;
        if (!running.length && !waiting.length) {
            queueBox.innerHTML = `<p class="px-6 pb-6 text-sm text-slate-500">${esc(t('Sıra boş. Blog, şehir rehberi, yerler ya da aktivitelerde "Eksik resimleri üret" ile sıraya alabilirsin.'))}</p>`;
            return;
        }
        const rows = [];
        running.forEach((entry) => {
            const slow = Date.now() - entry.startedAt > 4 * 60 * 1000;
            const green = entry.engine === 'chatgpt';
            rows.push(`<li class="flex items-center gap-3 px-6 py-2.5 ${slow ? 'bg-amber-50/60' : green ? 'bg-emerald-50/50' : 'bg-blue-50/50'}">`
                + `<span class="grid size-7 shrink-0 place-items-center rounded-lg text-white ${green ? 'bg-emerald-600' : 'bg-blue-600'}">${svg(SPIN, 'size-4 animate-spin')}</span>`
                + `<span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">${esc(entry.title || t('bir resim'))}</span>`
                + `<span class="shrink-0 text-xs ${slow ? 'font-semibold text-amber-800' : 'text-slate-500'}">${esc(engineName(entry.engine))} · ${esc(slow ? t('takılmış olabilir') : t('üretiyor'))} · ${esc(ago(entry.startedAt))}</span>`
                + `<button type="button" data-ic-do="cancel" data-key="${esc(entry.key)}" class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">${esc(t('İptal'))}</button></li>`);
        });
        waiting.slice(0, SHOW).forEach((entry, i) => {
            rows.push('<li class="flex items-center gap-3 px-6 py-2">'
                + `<span class="grid size-7 shrink-0 place-items-center rounded-lg bg-slate-100 text-xs font-semibold tabular-nums text-slate-600">${i + 1}</span>`
                + `<span class="min-w-0 flex-1 truncate text-sm text-slate-700">${esc(entry.title || t('bir resim'))}</span>`
                + (i ? `<button type="button" data-ic-do="front" data-key="${esc(entry.key)}" class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100">${esc(t('Öne al'))}</button>` : '')
                + `<button type="button" data-ic-do="cancel" data-key="${esc(entry.key)}" class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">${esc(t('Çıkar'))}</button></li>`);
        });
        const head = `<div class="flex flex-wrap gap-x-5 gap-y-1 border-y border-slate-200 bg-slate-50 px-6 py-2 text-xs font-semibold text-slate-600">`
            + `<span>${esc(t('Üretilen: :n', { n: running.length }))}</span><span>${esc(t('Sırada: :n', { n: waiting.length }))}</span>`
            + (resumeAt ? `<span class="text-orange-700">${esc(t('Günlük sınır dolu, saat :time\'de devam eder', { time: resumeAt }))}</span>` : '')
            + (waiting.length ? `<span class="font-normal text-slate-500">${esc(t('İkisi açıkken yaklaşık :m dk sürer', { m: minutes(waiting.length * 90 * 1000 / engines().length) }))}</span>` : '')
            + '</div>';
        const more = waiting.length > SHOW ? `<p class="px-6 py-3 text-xs text-slate-500">${esc(t('… ve :n resim daha', { n: waiting.length - SHOW }))}</p>` : '';
        queueBox.innerHTML = head + `<ul class="divide-y divide-slate-100">${rows.join('')}</ul>` + more;
    };

    const draw = () => {
        drawScript();
        laneCards.forEach(drawLane);
        drawQueue();
    };
    onModeChange(draw);
    window.addEventListener('storage', draw);
    draw();
    setInterval(draw, 1000);
    setInterval(() => window.liveRefresh?.(), 20000); // sayılar ve son işler
}

// Zil: resim üretimi sürerken çevirideki gibi dönen işaret + menüde "Resim üretimi" satırları (her panel sayfasında)
const bellSpin = document.querySelector('[data-image-running]');
const bellStatus = document.querySelector('[data-image-status]');
if (bellSpin && bellStatus) {
    const spin = '<svg class="size-3.5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-20"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>';
    const esc = (text) => String(text ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const drawBell = () => {
        const { running, waiting, resumeAt } = snapshot();
        const active = running.length + waiting.length > 0;
        bellSpin.classList.toggle('hidden', !active);
        bellSpin.classList.toggle('grid', active);
        bellStatus.classList.toggle('hidden', !active);
        bellStatus.classList.toggle('block', active);
        if (!active) return;
        const lines = running.map((entry) => t(':engine üretiyor: :title', { engine: engineName(entry.engine), title: entry.title || t('bir resim') }));
        lines.push(t('Resim üretimi: :n resim sırada', { n: waiting.length }) + (resumeAt ? ' · ' + t('sınır dolu, saat :time\'de devam', { time: resumeAt }) : ''));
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
