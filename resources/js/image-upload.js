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

    // Dik resim (16:9'dan uzun, sadece geniş alan): sol-sağ yerine üst-alt odak; sunucu kaydederken o noktadan keser
    const focusY = box.querySelector('[data-image-focus-y]');
    const isTall = () => !!focusY && !preview.classList.contains('hidden') && preview.naturalWidth > 0
        && preview.naturalHeight / preview.naturalWidth > (9 / 16) * 1.02;

    const zoom = box.querySelector('[data-image-zoom]');
    const previewBg = box.querySelector('[data-preview-bg]');
    const tallStyle = ['left', 'top', 'width', 'height', 'transform', 'inset'];

    const applyFocus = () => {
        const tall = isTall();
        if (focusY) {
            box.querySelector('[data-focus-y]').classList.toggle('hidden', !tall);
            focusY.disabled = !tall;
            if (zoom) zoom.disabled = !tall;
        }
        previewBg?.classList.toggle('hidden', !tall);
        tallStyle.forEach((p) => preview.style.removeProperty(p));
        if (tall) {
            // ImageUploader::cropWide ile aynı hesap: genişlik "tamamı" ile "doldur" arası, konum Sol-Sağ ve Üst-Alt odağına göre
            const ratio = preview.naturalHeight / preview.naturalWidth;
            const fitW = 100 * (9 / 16) / ratio;
            const w = fitW + (100 - fitW) * (zoom ? zoom.value / 100 : 1);
            const h = w * (16 / 9) * ratio;
            Object.assign(preview.style, {
                inset: 'auto', left: ((100 - w) * (focusInput ? focusInput.value : 50) / 100) + '%', top: ((100 - h) * focusY.value / 100) + '%',
                width: w + '%', height: h + '%', objectPosition: 'center',
            });
            if (previewBg && previewBg.src !== preview.src) previewBg.src = preview.src;
        } else if (focusInput) preview.style.objectPosition = focusInput.value + '% center';
    };
    if (zoom) zoom.addEventListener('input', applyFocus);
    if (focusInput) focusInput.addEventListener('input', applyFocus);
    if (focusY) focusY.addEventListener('input', applyFocus);
    preview.addEventListener('load', applyFocus);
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
