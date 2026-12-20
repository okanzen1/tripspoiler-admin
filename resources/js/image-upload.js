// Resim yükleme alanı (x-admin.image-upload): seçilen dosyayı önizler, "Kaldır" ile siler.
import { t } from './i18n';

document.querySelectorAll('[data-image-upload]').forEach((box) => {
    const input = box.querySelector('input[type="file"]');
    const preview = box.querySelector('[data-preview]');
    const placeholder = box.querySelector('[data-placeholder]');
    const remove = box.querySelector('[data-remove]');
    const flag = box.querySelector('[data-remove-flag]');
    const chooseLabel = box.querySelector('[data-choose-label]');
    const focusInput = box.querySelector('[data-image-focus]');

    // Kapağı 16:9'a yerleştirme (ImageUploader::cropWide ile aynı hesap): Tamamı-Yakın, Sol-Sağ, Üst-Alt.
    // Blog kapağında (data-compose) her resimde; diğer geniş alanlarda sadece dik resimde.
    const focusY = box.querySelector('[data-image-focus-y]');
    const zoom = box.querySelector('[data-image-zoom]');
    const previewBg = box.querySelector('[data-preview-bg]');
    const changed = box.querySelector('[data-crop-changed]');
    const always = box.dataset.compose !== undefined;
    const hasImage = () => !preview.classList.contains('hidden') && preview.naturalWidth > 0;
    const isTall = () => hasImage() && preview.naturalHeight / preview.naturalWidth > (9 / 16) * 1.02;
    const composeMode = () => !!focusY && hasImage() && (always || isTall());
    let fresh = false; // yeni seçilen resim: varsayılanlar (dik → Tamamı, yatay → Yakın)

    // resmin 16:9 kutudaki yeri (yüzde)
    const placed = () => {
        const iw = preview.naturalWidth, ih = preview.naturalHeight;
        const fit = Math.min(16 / iw, 9 / ih), fill = Math.max(16 / iw, 9 / ih);
        const s = fit + (fill - fit) * (zoom ? zoom.value / 100 : 1);
        const w = iw * s / 16 * 100, h = ih * s / 9 * 100;
        const x = focusInput ? focusInput.value : 50;
        return { w, h, left: (100 - w) * x / 100, top: (100 - h) * focusY.value / 100 };
    };

    const applyFocus = () => {
        const compose = composeMode();
        if (focusY) {
            box.querySelector('[data-focus-y]').classList.toggle('hidden', !compose);
            focusY.disabled = !compose;
            if (zoom) zoom.disabled = !compose;
        }
        previewBg?.classList.toggle('hidden', !compose);
        ['left', 'top', 'width', 'height', 'inset'].forEach((p) => preview.style.removeProperty(p));
        let filler = false;
        if (compose) {
            const p = placed();
            filler = p.w < 99.4 || p.h < 99.4;
            Object.assign(preview.style, {
                inset: 'auto', left: p.left + '%', top: p.top + '%', width: p.w + '%', height: p.h + '%', objectPosition: 'center',
            });
            if (previewBg && previewBg.src !== preview.src) previewBg.src = preview.src;
        } else if (focusInput) preview.style.objectPosition = focusInput.value + '% center';
        drawBand(compose, filler);
    };

    // Sitedeki blog üst alanı önizlemesi (x-admin.image-upload band): bulanık dolgulu kapak ortada 16:9 kutuda tamamı görünür;
    // alanı dolduran kapak şeridi doldurur (üstü/altı kesilir)
    const band = box.querySelector('[data-band]');
    function drawBand(compose, filler) {
        if (!band) return;
        const src = preview.classList.contains('hidden') ? '' : preview.src;
        band.classList.toggle('hidden', !src);
        if (!src) return;
        // ayara dokunulduysa hesaba göre, dokunulmadıysa kayıtlı işarete göre (sitede şu an nasıl görünüyorsa)
        const contain = changed?.value === '1' ? filler : box.dataset.contain !== undefined;
        const [bg, full, frame, frameBg, img] = ['bg', 'full', 'frame', 'frame-bg', 'img'].map((k) => band.querySelector('[data-band-' + k + ']'));
        [bg, full, frameBg, img].forEach((el) => { if (el.src !== src) el.src = src; });
        bg.classList.toggle('hidden', !contain);
        frame.classList.toggle('hidden', !contain);
        full.classList.toggle('hidden', contain);
        frameBg.classList.toggle('hidden', !compose);
        img.style.cssText = compose ? preview.style.cssText : '';
        if (!contain) {
            // alanı dolduran kapak: sitede şeridin ortası görünür
            if (compose) {
                // 16:9 kapak şerit genişliğinde, dikey ortası görünür (sitede object-cover); resim kapakta p kadar yer kaplar
                const p = placed();
                const k = (9 / 16) * (9 / 2); // kapak yüksekliği / şerit yüksekliği
                full.style.cssText = `inset:auto;object-fit:fill;left:${p.left}%;width:${p.w}%;top:${(1 - k) * 50 + p.top * k}%;height:${p.h * k}%;`;
            } else {
                full.style.cssText = '';
                if (focusInput) full.style.objectPosition = focusInput.value + '% center';
            }
        }
    }
    const touched = () => { if (changed) changed.value = '1'; applyFocus(); };
    if (zoom) zoom.addEventListener('input', touched);
    if (focusInput) focusInput.addEventListener('input', touched);
    if (focusY) focusY.addEventListener('input', touched);
    preview.addEventListener('load', () => {
        // yeni resmin boyutu ancak yüklenince belli: varsayılanlar burada
        if (fresh) {
            fresh = false;
            if (zoom) zoom.value = isTall() ? 0 : 100;
            if (focusY) focusY.value = 50;
            if (focusInput) focusInput.value = 50;
        }
        applyFocus();
    });
    applyFocus();

    const show = (src) => {
        preview.src = src ?? '';
        preview.classList.toggle('hidden', !src);
        placeholder.classList.toggle('hidden', !!src);
        remove.classList.toggle('hidden', !src);
        box.querySelector('[data-change-chip]')?.classList.toggle('hidden', !src);
        chooseLabel.textContent = t(src ? 'Değiştir' : 'Resim seç');
        applyFocus();
    };

    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return;
        flag.value = '0';
        delete box.dataset.contain; // yeni resim: dikse "Tamamı", yatayse "Yakın" ile başlar
        fresh = true;
        if (changed) changed.value = '1';
        show(URL.createObjectURL(file));
    });

    // Geniş alan (shape="wide"): resim üstüne sürükleyip bırakma
    const drop = box.querySelector('[data-drop]');
    if (drop) {
        ['dragenter', 'dragover'].forEach((type) => drop.addEventListener(type, (e) => {
            if (![...(e.dataTransfer?.types ?? [])].includes('Files')) return;
            e.preventDefault();
            drop.dataset.over = '';
        }));
        ['dragleave', 'drop'].forEach((type) => drop.addEventListener(type, () => delete drop.dataset.over));
        drop.addEventListener('drop', (e) => {
            const file = [...(e.dataTransfer?.files ?? [])].find((f) => f.type.startsWith('image/'));
            if (!file) return;
            e.preventDefault();
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true })); // küçültme (image-compress.js) + önizleme
        });
    }

    remove.addEventListener('click', () => {
        input.value = '';
        flag.value = '1';
        show(null);
    });
});
