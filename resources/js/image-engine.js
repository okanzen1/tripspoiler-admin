// Satırdaki tek resim düğmesi hangi sıraya eklesin: ChatGPT sırası ya da Gemini sırası (toplu eklemede iki ayrı düğme var).
// Seçim tarayıcıda kalır (localStorage); bütün düğmeler ve panel sekmeleri hemen güncellenir.
import { t } from './i18n';
import { logoSvg } from './engine-logos';

const STORE = 'ts-image-engine';
export const MODES = ['chatgpt', 'gemini', 'flow', 'aimode'];
const NAMES = { chatgpt: 'ChatGPT', gemini: 'Gemini', flow: 'Flow', aimode: 'AI Mode' };
const listeners = new Set();

/** Satır düğmesinin aracı: 'chatgpt' ya da 'gemini' */
export const current = () => (MODES.includes(localStorage.getItem(STORE)) ? localStorage.getItem(STORE) : 'chatgpt');
export const mode = current;
export const engines = () => [current()];
export const engineName = (engine) => NAMES[engine] ?? 'ChatGPT';
export const modeName = () => engineName(current());

export function setMode(next) {
    localStorage.setItem(STORE, next);
    listeners.forEach((listener) => listener());
}
export const onModeChange = (listener) => listeners.add(listener);
window.addEventListener('storage', (event) => { if (event.key === STORE) listeners.forEach((listener) => listener()); });

// Tarifi seçilen araçta açacak adres. Sıradaki işler ChatGPT adresiyle saklanır (?q=…&tsauto=1&tsup=…); Gemini adresten
// tarif almadığı için tarif ts-q ile gider, Gemini'yi betik doldurur.
// Flow (Google Flow) da adresten tarif almaz: aynı biçimde flow.google.com/?tsq=… açılır; betik tarifi yazar, Enter'a kullanıcı basar.
// AI Mode (Google Arama, udm=50) tarifi adresten alıp kendisi gönderir: google.com/search?udm=50&q=…&tsauto=1&tsup=…
export function urlFor(url, engine) {
    if ((engine !== 'gemini' && engine !== 'flow' && engine !== 'aimode') || !url.startsWith('https://chatgpt.com/')) return url;
    const params = new URL(url).searchParams;
    if (engine === 'aimode') {
        const out = new URLSearchParams({ udm: '50', q: params.get('q') || '', tsauto: '1' });
        if (params.get('tsup')) out.set('tsup', params.get('tsup'));
        return 'https://www.google.com/search?' + out.toString();
    }
    const out = new URLSearchParams();
    // Flow varsayılan olarak her tarifte 2 resim yapar; biz 1 tanesini kullanıyoruz: 1 resim istenir (daha hızlı biter)
    out.set('tsq', (params.get('q') || '') + (engine === 'flow' ? ' Generate exactly 1 image (1x), not 2.' : ''));
    out.set('tsauto', '1');
    if (params.get('tsup')) out.set('tsup', params.get('tsup'));
    return (engine === 'flow' ? 'https://flow.google.com/?' : 'https://gemini.google.com/app?') + out.toString();
}

const TONE = {
    chatgpt: 'bg-emerald-600 text-white hover:bg-emerald-700',
    gemini: 'bg-blue-600 text-white hover:bg-blue-700',
    flow: 'bg-violet-600 text-white hover:bg-violet-700',
    aimode: 'bg-cyan-600 text-white hover:bg-cyan-700',
};
const icon = (engine, size) => logoSvg(engine, size);

/**
 * Araç seçme düğmesi; her basışta ChatGPT ↔ Gemini (satırdaki resim düğmesi o sıraya ekler).
 * look: 'small' (liste satırı), 'button' (form alanı), 'tile' (toplu iş kartı), 'header' (başlık düğmesi)
 */
export function engineSwitch(look = 'small') {
    const button = document.createElement('button');
    button.type = 'button';
    const draw = () => {
        const now = current();
        const name = engineName(now);
        const tip = t('Satırdaki resim düğmesi :name sırasına ekler · basınca değişir (ChatGPT → Gemini → Flow → AI Mode)', { name });
        button.dataset.tip = tip;
        button.setAttribute('aria-label', tip);
        if (look === 'small') {
            button.className = 'grid size-9 shrink-0 place-items-center rounded-lg shadow-sm transition ' + TONE[now];
            button.innerHTML = icon(now, 'size-[18px]');
        } else if (look === 'tile') {
            button.className = 'group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-blue-200';
            button.innerHTML = `<span class="grid size-11 shrink-0 place-items-center rounded-xl shadow-sm ${TONE[now]}">${icon(now, 'size-5')}</span>`
                + '<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900"></span><span class="block text-xs text-slate-500"></span></span>';
            const [title, sub] = button.querySelectorAll('.flex-1 > span');
            title.textContent = t('Resim aracı: :name', { name });
            sub.textContent = t('Basınca değişir: ChatGPT → Gemini → Flow → AI Mode');
        } else {
            button.className = 'inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm transition ' + TONE[now];
            button.innerHTML = icon(now, 'size-4') + '<span></span>';
            button.querySelector('span').textContent = look === 'header' ? t('Araç: :name', { name }) : name;
        }
    };
    button.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        setMode(MODES[(MODES.indexOf(mode()) + 1) % MODES.length]);
    });
    onModeChange(draw);
    draw();
    return button;
}
