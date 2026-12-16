// Liste filtreleri (x-admin.filter-bar): tarayıcının düz açılır listesi yerine modern bir panel açılır.
// Seçenek çoksa (Şehir gibi) en üstte arama kutusu olur: yazdıkça liste süzülür (Türkçe harf ve aksan farkı gözetmez),
// Enter ilk sonucu seçer, oklarla gezilir, Esc kapatır. Seçince form kendini gönderir (eskisi gibi).
import { t } from './i18n';

const SEARCH_FROM = 7; // bu kadar ve fazla seçenek varsa arama kutusu çıkar

// "İstanbul" / "istanbul" / "Malmö" / "malmo" aynı sayılsın
const fold = (text) => (text || '').toLocaleLowerCase('tr').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i');

let openPanel = null;
const close = () => {
    openPanel?.remove();
    openPanel = null;
};

function open(select) {
    close();
    const pill = select.closest('label')?.parentElement ?? select;
    const options = [...select.options].map((option, index) => ({ index, value: option.value, label: option.textContent.trim() }));
    const choices = options.filter((option) => option.value !== '');
    const searchable = choices.length >= SEARCH_FROM;

    const panel = document.createElement('div');
    panel.className = 'fixed z-50 w-72 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200';
    panel.setAttribute('role', 'dialog');
    panel.innerHTML = (searchable
        ? `<div class="border-b border-slate-100 p-2"><div class="relative">
            <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" class="block h-10 w-full rounded-xl border-0 bg-slate-100/80 pl-9 pr-3 text-sm outline-none ring-1 ring-transparent placeholder:text-slate-400 focus:bg-white focus:ring-2 focus:ring-brand-900/30" autocomplete="off">
           </div></div>`
        : '') + '<ul class="max-h-80 overflow-y-auto p-1.5" role="listbox"></ul>';
    const input = panel.querySelector('input');
    const list = panel.querySelector('ul');
    if (input) input.placeholder = t('Ara…');
    let active = 0;
    let shown = [];

    const choose = (option) => {
        close();
        if (select.value === option.value) return;
        select.value = option.value;
        select.form?.submit();
    };

    const render = () => {
        const query = fold(input?.value);
        // "Tümü" (boş değer) en üstte, sadece arama yokken
        shown = options.filter((option) => (option.value === '' ? !query : fold(option.label).includes(query)));
        active = Math.min(active, Math.max(shown.length - 1, 0));
        list.innerHTML = '';
        if (!shown.length) {
            const empty = document.createElement('li');
            empty.className = 'px-3 py-6 text-center text-sm text-slate-400';
            empty.textContent = t('Sonuç yok');
            list.append(empty);
            return;
        }
        shown.forEach((option, i) => {
            const item = document.createElement('li');
            const selected = select.value === option.value;
            item.setAttribute('role', 'option');
            item.className = 'flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-sm transition '
                + (i === active ? 'bg-slate-100 ' : '')
                + (selected ? 'font-semibold text-brand-900' : option.value === '' ? 'text-slate-500' : 'text-slate-700');
            item.innerHTML = '<span class="min-w-0 flex-1 truncate"></span>'
                + (selected ? '<svg class="size-4 shrink-0 text-brand-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>' : '');
            item.firstChild.textContent = option.value === '' ? t('Tümü') : option.label;
            item.addEventListener('mouseenter', () => {
                active = i;
                [...list.children].forEach((child, j) => child.classList.toggle('bg-slate-100', j === i));
            });
            item.addEventListener('click', () => choose(option));
            list.append(item);
        });
        list.children[active]?.scrollIntoView({ block: 'nearest' });
    };

    // hapın altına yerleş; ekrandan taşarsa sola/yukarı kay
    const place = () => {
        const box = pill.getBoundingClientRect();
        const width = panel.offsetWidth;
        panel.style.left = Math.max(12, Math.min(box.left, window.innerWidth - width - 12)) + 'px';
        const below = window.innerHeight - box.bottom;
        if (below < 260 && box.top > below) {
            panel.style.top = '';
            panel.style.bottom = window.innerHeight - box.top + 6 + 'px';
        } else {
            panel.style.bottom = '';
            panel.style.top = box.bottom + 6 + 'px';
        }
    };

    panel.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + shown.length) % Math.max(shown.length, 1);
            render();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (shown[active]) choose(shown[active]);
        } else if (event.key === 'Escape') {
            close();
            select.focus();
        }
    });
    input?.addEventListener('input', () => {
        active = 0;
        render();
    });

    document.body.append(panel);
    openPanel = panel;
    active = Math.max(0, options.findIndex((option) => option.value === select.value && option.value !== ''));
    render();
    place();
    (input ?? list).focus?.();
    if (!input) {
        list.tabIndex = -1;
        list.focus();
    }
}

document.querySelectorAll('select[data-filter-select]').forEach((select) => {
    // tarayıcının kendi listesi açılmasın, bizim panel açılsın (klavyeyle de: Enter / Boşluk / Aşağı ok)
    // hapın her yeri (ikon, "Şehir:" yazısı, ok) tıklanınca açılır
    (select.closest('label') ?? select).addEventListener('mousedown', (event) => {
        event.preventDefault();
        if (openPanel) return close();
        select.focus();
        open(select);
    });
    select.addEventListener('keydown', (event) => {
        if (['Enter', ' ', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            open(select);
        }
    });
});

document.addEventListener('mousedown', (event) => {
    if (openPanel && !openPanel.contains(event.target) && !event.target.closest?.('label:has(select[data-filter-select]), select[data-filter-select]')) close();
});
window.addEventListener('resize', close);
document.addEventListener('scroll', (event) => {
    if (openPanel && !openPanel.contains(event.target)) close();
}, true);
