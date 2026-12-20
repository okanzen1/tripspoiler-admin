// Resim aracı seçimi: ChatGPT, Gemini ya da ikisi birden (aynı anda ikisi de üretir, her biri kendi içinde tek tek).
// Seçim tarayıcıda kalır (localStorage); bütün düğmeler ve panel sekmeleri hemen güncellenir.
import { t } from './i18n';

const STORE = 'ts-image-engine';
export const MODES = ['chatgpt', 'gemini', 'both'];
const NAMES = { chatgpt: 'ChatGPT', gemini: 'Gemini' };
const listeners = new Set();

export const mode = () => (MODES.includes(localStorage.getItem(STORE)) ? localStorage.getItem(STORE) : 'chatgpt');
/** Kullanılan araçlar: ['chatgpt'], ['gemini'] ya da ikisi */
export const engines = () => (mode() === 'both' ? ['chatgpt', 'gemini'] : [mode()]);
export const engineName = (engine) => NAMES[engine] ?? 'ChatGPT';
/** Düğme yazılarında: "ChatGPT", "Gemini" ya da "ChatGPT + Gemini" */
export const modeName = () => engines().map(engineName).join(' + ');

export function setMode(next) {
    localStorage.setItem(STORE, next);
    listeners.forEach((listener) => listener());
}
export const onModeChange = (listener) => listeners.add(listener);
window.addEventListener('storage', (event) => { if (event.key === STORE) listeners.forEach((listener) => listener()); });

// Tarifi seçilen araçta açacak adres. Sıradaki işler ChatGPT adresiyle saklanır (?q=…&tsauto=1&tsup=…); Gemini adresten
// tarif almadığı için tarif ts-q ile gider, Gemini'yi betik doldurur.
export function urlFor(url, engine) {
    if (engine !== 'gemini' || !url.startsWith('https://chatgpt.com/')) return url;
    const params = new URL(url).searchParams;
    const out = new URLSearchParams();
    out.set('tsq', params.get('q') || '');
    out.set('tsauto', '1');
    if (params.get('tsup')) out.set('tsup', params.get('tsup'));
    return 'https://gemini.google.com/app?' + out.toString();
}

const LOGO = {
    chatgpt: '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/>',
    gemini: '<path d="M12 2c.6 5.4 4.6 9.4 10 10-5.4.6-9.4 4.6-10 10-.6-5.4-4.6-9.4-10-10 5.4-.6 9.4-4.6 10-10z"/>',
    both: '<path d="M8 3l1.4 3.6L13 8l-3.6 1.4L8 13l-1.4-3.6L3 8l3.6-1.4z"/><path d="M16.5 10c.4 3.4 2.6 5.6 6 6-3.4.4-5.6 2.6-6 6-.4-3.4-2.6-5.6-6-6 3.4-.4 5.6-2.6 6-6z"/>',
};
const TONE = {
    chatgpt: 'bg-emerald-600 text-white hover:bg-emerald-700',
    gemini: 'bg-blue-600 text-white hover:bg-blue-700',
    both: 'bg-gradient-to-br from-emerald-500 to-blue-600 text-white hover:opacity-90',
};
const icon = (engine, size) => `<svg class="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${LOGO[engine]}</svg>`;

/**
 * Araç seçme düğmesi; her basışta ChatGPT → Gemini → İkisi birden.
 * look: 'small' (liste satırı), 'button' (form alanı), 'tile' (toplu iş kartı), 'header' (başlık düğmesi)
 */
export function engineSwitch(look = 'small') {
    const button = document.createElement('button');
    button.type = 'button';
    const draw = () => {
        const current = mode();
        const name = current === 'both' ? t('İkisi birden') : engineName(current);
        const tip = t('Resim aracı: :name · basınca değişir (ChatGPT → Gemini → İkisi birden)', { name });
        button.dataset.tip = tip;
        button.setAttribute('aria-label', tip);
        if (look === 'small') {
            button.className = 'grid size-9 shrink-0 place-items-center rounded-lg shadow-sm transition ' + TONE[current];
            button.innerHTML = icon(current, 'size-[18px]');
        } else if (look === 'tile') {
            button.className = 'group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-blue-200';
            button.innerHTML = `<span class="grid size-11 shrink-0 place-items-center rounded-xl shadow-sm ${TONE[current]}">${icon(current, 'size-5')}</span>`
                + '<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900"></span><span class="block text-xs text-slate-500"></span></span>';
            const [title, sub] = button.querySelectorAll('.flex-1 > span');
            title.textContent = t('Resim aracı: :name', { name });
            sub.textContent = current === 'both' ? t('İkisi aynı anda üretir · basınca değişir') : t('Basınca değişir: ChatGPT → Gemini → İkisi birden');
        } else {
            button.className = 'inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm transition ' + TONE[current];
            button.innerHTML = icon(current, 'size-4') + '<span></span>';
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
