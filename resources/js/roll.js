// Silindir gibi dönen sayılar. Dururken sayı DÜZ YAZIDIR (rakamlar hep aynı hizada);
// değer değişince bir anlığına her hane 0–9'luk dikey bir şerit olur, eski rakamdan yenisine kayar,
// dönüş bitince yeniden düz yazıya döner. Rakam dışındaki karakterler (nokta, virgül, %) yerinde kalır.
// Stil: app.css .roll-digit / .roll-strip / .roll-pulse
// Kullanım: roll(el, '1.234') · swapRolling(kutu, yeniHtml) — kutunun içindeki [data-roll]'lar eski değerden döner.

const DURATION = 900;

function column(from, to) {
    const col = document.createElement('span');
    col.className = 'roll-digit';
    const strip = document.createElement('span');
    strip.className = 'roll-strip';
    strip.innerHTML = Array.from({ length: 10 }, (_, i) => `<span>${i}</span>`).join('');
    strip.style.transform = `translateY(-${from * 10}%)`;
    col.appendChild(strip);
    requestAnimationFrame(() => requestAnimationFrame(() => { strip.style.transform = `translateY(-${to * 10}%)`; }));
    return col;
}

/**
 * Sayıyı yeni metne getirir. Önceki metin yoksa ya da aynıysa düz yazar. Döndürür: değer değişti mi.
 */
export function roll(el, text, animate = true) {
    text = String(text).trim();
    const before = el.dataset.rollText ?? el.textContent.trim();
    el.dataset.rollText = text;
    el.setAttribute('aria-label', text);
    clearTimeout(el._rollTimer);

    if (!animate || before === text || matchMedia('(prefers-reduced-motion: reduce)').matches) {
        el.textContent = text;
        return before !== text;
    }

    // Haneleri sağdan hizala (1.999 → 2.000 gibi uzunluk değişince birler basamağı birler basamağıyla döner)
    const oldDigits = before.replace(/\D/g, '');
    const newDigits = text.replace(/\D/g, '');
    let d = 0;
    el.textContent = '';
    for (const ch of text) {
        if (/\d/.test(ch)) {
            const fromIndex = oldDigits.length - (newDigits.length - d);
            const from = fromIndex >= 0 ? Number(oldDigits[fromIndex]) : 0;
            el.appendChild(column(from, Number(ch)));
            d++;
        } else {
            el.appendChild(document.createTextNode(ch));
        }
    }
    el._rollTimer = setTimeout(() => { el.textContent = text; }, DURATION + 100);
    return true;
}

/** Kutuyu kısa bir an parlat (değer değişti) */
export function pulse(box) {
    if (!box) return;
    box.classList.remove('roll-pulse');
    box.offsetWidth;
    box.classList.add('roll-pulse');
}

/** Sayfadaki [data-roll]'ların şu anki değerini hatırla (sayfa açılışında) */
export function initRolls(root = document) {
    root.querySelectorAll('[data-roll]').forEach((el) => { el.dataset.rollText = el.textContent.trim(); });
}

/**
 * Kutunun içeriğini yenisiyle değiştir; içindeki [data-roll] sayılar eski değerden yeni değere döner.
 * İçerik aynıysa dokunmaz. Döndürür: içerik değişti mi.
 */
export function swapRolling(target, html, { pulseSelector = null } = {}) {
    if (target.dataset.lastHtml === html) return false;
    const old = new Map([...target.querySelectorAll('[data-roll]')].map((el) => [el.dataset.roll, el.dataset.rollText ?? el.textContent.trim()]));
    target.dataset.lastHtml = html;
    target.innerHTML = html;
    target.querySelectorAll('[data-roll]').forEach((el) => {
        const next = el.textContent.trim();
        const before = old.get(el.dataset.roll);
        if (before === undefined || before === next) {
            el.dataset.rollText = next;
            return;
        }
        el.dataset.rollText = before;
        roll(el, next, true);
        pulse(pulseSelector ? el.closest(pulseSelector) : el);
    });
    return true;
}

window.TsRoll = { roll, pulse, initRolls, swapRolling };
