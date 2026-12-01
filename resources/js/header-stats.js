// Üst çubuktaki sayılar (components/admin/header-stats + header-today): sayfa yenilenmeden 30 sn'de bir güncellenir.
// Değişen rakam silindir gibi döner (her hane 0–9'luk dikey bir şerit; yukarı/aşağı kayar), kutu kısa bir an parlar.
// Sekme arka plandayken sorgulamaz; sekmeye dönünce hemen yeniler.
const header = document.querySelector('[data-header-stats]');
const fields = header ? [...header.querySelectorAll('[data-roll]')] : [];

const format = (n) => new Intl.NumberFormat('tr-TR').format(n);

// Haneyi şerit olarak kur: 0..9 alt alta, görünen pencere 1 satır
function digitColumn() {
    const col = document.createElement('span');
    col.className = 'roll-digit';
    const strip = document.createElement('span');
    strip.className = 'roll-strip';
    strip.innerHTML = Array.from({ length: 10 }, (_, i) => `<span>${i}</span>`).join('');
    col.appendChild(strip);
    return col;
}

function setDigit(col, digit, animate) {
    const strip = col.firstChild;
    if (!animate) strip.style.transition = 'none';
    strip.style.transform = `translateY(-${digit * 10}%)`;
    if (!animate) {
        strip.offsetHeight; // geçişsiz yerleşsin
        strip.style.transition = '';
    }
    col.dataset.digit = digit;
}

function render(el, value, animate) {
    const text = format(value);
    el.setAttribute('aria-label', text);
    // Hane sayısı değiştiyse yeniden kur; yeni haneler 0'dan dönerek gelsin
    if (el.dataset.text?.length !== text.length || !el.querySelector('.roll-digit')) {
        el.textContent = '';
        for (const ch of text) {
            if (/\d/.test(ch)) {
                const col = digitColumn();
                el.appendChild(col);
                setDigit(col, animate ? 0 : Number(ch), false);
            } else {
                const sep = document.createElement('span');
                sep.textContent = ch;
                el.appendChild(sep);
            }
        }
    }
    const cols = el.querySelectorAll('.roll-digit');
    const digits = text.replace(/\D/g, '');
    requestAnimationFrame(() => cols.forEach((col, i) => setDigit(col, Number(digits[i]), animate)));
    el.dataset.text = text;
    el.dataset.value = value;
}

function pulse(box) {
    box.classList.remove('roll-pulse');
    box.offsetWidth;
    box.classList.add('roll-pulse');
}

async function refresh() {
    if (document.hidden) return;
    try {
        const res = await fetch(header.dataset.headerStats, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return;
        const data = await res.json();
        for (const el of fields) {
            const next = Number(data[el.dataset.roll]);
            if (!Number.isFinite(next) || next === Number(el.dataset.value)) continue;
            render(el, next, true);
            pulse(el.closest('[class*="rounded-full"]') ?? el);
        }
    } catch {
        // ağ hatası: bir sonraki turda tekrar dener
    }
}

if (header && fields.length) {
    // Sayfa açılışında sunucunun yazdığı sayı şeride çevrilir (hareketsiz)
    for (const el of fields) render(el, Number(el.textContent.replace(/\D/g, '')) || 0, false);
    setInterval(refresh, 30_000);
    document.addEventListener('visibilitychange', () => !document.hidden && refresh());
}
