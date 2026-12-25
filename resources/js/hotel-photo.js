// Oteller › şehir: "Fotoğrafı değiştir" düğmesi. Basılınca satıra resim düğmeleri gelir (bilgisayardan seç, ChatGPT / Gemini /
// Flow / AI Mode ile üret, yapıştır; ai-image.js) ve seçim kaydı o an açılır. "Kaldır" otelin kendi fotoğrafına döner.
import { t } from './i18n';
import { toast } from './toast';
import { ask } from './confirm-dialog';
import { bindQuickRow } from './ai-image';

const send = async (url, method) => {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
    });
    if (!response.ok) throw new Error(response.statusText);
    return response.json();
};

const put = (holder, html) => {
    holder.innerHTML = html;
    bindQuickRow(holder.querySelector('input[data-ai-quick]'));
};

// Listede olmayan gizli otel: "Göster" satırı kaldırır (sayfa yenilenmez)
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('[data-hotel-show]')) return;
    event.preventDefault();
    const button = form.querySelector('button');
    if (button.disabled) return;
    button.disabled = true;
    try {
        toast((await send(form.action, 'PATCH')).message);
        form.closest('li').remove();
    } catch {
        button.disabled = false;
        toast(t('Kaydedilemedi, tekrar dene.'), true);
    }
}, true);

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-hotel-photo], [data-hotel-photo-remove]');
    if (!button) return;
    const holder = button.closest('[data-hotel-photo-holder]');
    const removing = button.dataset.hotelPhotoRemove !== undefined;
    if (removing && !(await ask({ title: t('Resim kaldırılsın mı?'), message: holder.dataset.card === 'general' ? t('Genel otel resmi görünür.') : holder.dataset.card !== undefined ? t('Kart resimsiz görünür.') : t('Otelin kendi fotoğrafı görünür.'), confirm: t('Kaldır'), tone: 'danger' }))) return;
    button.disabled = true;
    try {
        const data = await send(holder.dataset.url, removing ? 'DELETE' : 'POST');
        if (removing) {
            const row = holder.closest('tr, li');
            const thumb = row.querySelector('img[data-image-thumb]');
            thumb.src = thumb.dataset.liveSrc;
            const badge = row.querySelector('[data-image-badge]');
            if (badge) badge.className = 'hidden';
            toast(data.message);
        }
        put(holder, data.html);
        if (removing) window.liveRefresh?.(); // "Resim eksik" uyarısı ve sayılar geri gelsin
    } catch {
        button.disabled = false;
        toast(t('Kaydedilemedi, tekrar dene.'), true);
    }
});
