// Listelerdeki küçük resimler (<img data-zoom>) tıklanınca büyük hâli açılır.
// Büyük adres: data-zoom="…" verilmişse o; yoksa küçük kopyanın ("-sm.webp") asıl dosyası.
// Asıl dosya açılamazsa küçük resim gösterilir. Esc, dışına tıklama ya da × ile kapanır.
let dialog;

function build() {
    dialog = document.createElement('dialog');
    dialog.className = 'm-auto max-h-[92vh] max-w-[92vw] overflow-visible bg-transparent p-0 backdrop:bg-slate-950/80 backdrop:backdrop-blur-sm';
    dialog.innerHTML = `
        <img alt="" class="block max-h-[88vh] max-w-[92vw] rounded-2xl object-contain shadow-2xl">
        <button type="button" aria-label="Kapat" class="absolute -right-3 -top-3 grid size-9 place-items-center rounded-full bg-white text-slate-700 shadow-lg ring-1 ring-black/10 transition hover:bg-slate-100">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12" /></svg>
        </button>`;
    dialog.addEventListener('click', (event) => { if (event.target === dialog || event.target.closest('button')) dialog.close(); });
    document.body.append(dialog);
}

document.addEventListener('click', (event) => {
    // Galeri kartları (aktivite görselleri vb., [data-image-grid]): resim sürüklenebilsin diye tıklanamaz,
    // bu yüzden kartın kendisine tıklanınca büyür (Sil / Kapak yap düğmeleri hariç)
    const card = event.target.closest?.('[data-image-grid] > *');
    const thumb = event.target.closest?.('img[data-zoom]')
        ?? (card && !event.target.closest('button, label, input, a') ? card.querySelector('img') : null);
    if (!thumb) return;
    event.preventDefault();
    event.stopPropagation();
    if (!dialog) build();
    const big = dialog.querySelector('img');
    const small = thumb.currentSrc || thumb.src;
    big.onerror = () => { big.onerror = null; big.src = small; };
    big.src = thumb.dataset.zoom || small.replace(/-sm\.webp(\?|$)/, '.webp$1');
    dialog.showModal();
}, true);
