// Silindir gibi dönen sayılar: her rakam 0–9'luk dikey bir şerittir, değişince yeni rakama kayar.
// Rakam dışındaki karakterler (nokta, virgül, %, harf) olduğu gibi kalır. Stil: app.css .roll-digit / .roll-strip / .roll-pulse
// Kullanım: roll(el, '1.234', true) · swapRolling(kutu, yeniHtml) — kutunun içindeki [data-roll]'lar eski değerden döner.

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
    else if (strip.style.transform !== `translateY(-${digit * 1.2}em)`) {
        col.classList.add('is-rolling');
        strip.addEventListener('transitionend', () => col.classList.remove('is-rolling'), { once: true });
    }
    // em ile kaydır: yüzde, şeridin yüksekliğine göre hesaplanır ve yuvarlamada rakamı yarım gösterebiliyordu
    strip.style.transform = `translateY(-${digit * 1.2}em)`;
    if (!animate) {
        strip.offsetHeight; // geçişsiz yerleşsin
        strip.style.transition = '';
    }
}

// Aynı "kalıp" (rakamların yeri aynı) ise şeritler kayar; değilse yeniden kurulur, yeni rakamlar 0'dan döner
const shape = (text) => text.replace(/\d/g, '0');

export function roll(el, text, animate = true) {
    text = String(text).trim();
    if (el.dataset.rollText === text && el.querySelector('.roll-digit')) return false;
    const changed = el.dataset.rollText !== undefined && el.dataset.rollText !== text;
    el.setAttribute('aria-label', text);
    if (el.dataset.rollShape !== shape(text) || !el.querySelector('.roll-digit')) {
        el.textContent = '';
        for (const ch of text) {
            if (/\d/.test(ch)) {
                const col = digitColumn();
                el.appendChild(col);
                setDigit(col, animate ? 0 : Number(ch), false);
            } else {
                const span = document.createElement('span');
                span.textContent = ch;
                el.appendChild(span);
            }
        }
    }
    const cols = el.querySelectorAll('.roll-digit');
    const digits = text.replace(/\D/g, '');
    requestAnimationFrame(() => cols.forEach((col, i) => setDigit(col, Number(digits[i]), animate)));
    el.dataset.rollText = text;
    el.dataset.rollShape = shape(text);
    return changed;
}

/** Kutuyu kısa bir an parlat (değer değişti) */
export function pulse(box) {
    if (!box) return;
    box.classList.remove('roll-pulse');
    box.offsetWidth;
    box.classList.add('roll-pulse');
}

/** Sayfadaki [data-roll]'ları şeride çevir (sayfa açılışında, hareketsiz) */
export function initRolls(root = document) {
    root.querySelectorAll('[data-roll]').forEach((el) => roll(el, el.textContent, false));
}

/**
 * Kutunun içeriğini yenisiyle değiştir; içindeki [data-roll] sayılar eski değerden yeni değere döner.
 * İçerik aynıysa dokunmaz. Döndürür: içerik değişti mi.
 */
export function swapRolling(target, html, { pulseSelector = null } = {}) {
    const old = new Map([...target.querySelectorAll('[data-roll]')].map((el) => [el.dataset.roll, el.dataset.rollText ?? el.textContent.trim()]));
    const tmp = document.createElement('div');
    tmp.innerHTML = html;
    // karşılaştırma için: yeni içerikteki sayıların metni
    const fresh = new Map([...tmp.querySelectorAll('[data-roll]')].map((el) => [el.dataset.roll, el.textContent.trim()]));
    tmp.querySelectorAll('[data-roll]').forEach((el) => { el.textContent = old.get(el.dataset.roll) ?? el.textContent; });
    if (target.dataset.lastHtml === html) return false;
    target.dataset.lastHtml = html;
    target.replaceChildren(...tmp.childNodes);
    target.querySelectorAll('[data-roll]').forEach((el) => {
        const before = old.get(el.dataset.roll);
        const next = fresh.get(el.dataset.roll);
        roll(el, before ?? next, false);
        if (before !== undefined && before !== next) {
            roll(el, next, true);
            pulse(pulseSelector ? el.closest(pulseSelector) : el);
        }
    });
    return true;
}

window.TsRoll = { roll, pulse, initRolls, swapRolling };
