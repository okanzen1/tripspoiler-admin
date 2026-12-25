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
    if (removing && !(await ask({ title: t('Resim kaldırılsın mı?'), message: holder.dataset.card !== undefined ? t('Kart resimsiz görünür.') : t('Otelin kendi fotoğrafı görünür.'), confirm: t('Kaldır'), tone: 'danger' }))) return;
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
        if (removing) loadDetail(holder.closest('[data-hotel-detail]'));
        if (removing) window.liveRefresh?.(); // "Resim eksik" uyarısı ve sayılar geri gelsin
    } catch {
        button.disabled = false;
        toast(t('Kaydedilemedi, tekrar dene.'), true);
    }
});

// Oteller listesi: şehre tıklanınca satırın altında açılır (tekrar tıklayınca kapanır); aynı anda tek şehir açık
async function loadDetail(cell) {
    if (!cell) return;
    const response = await fetch(cell.dataset.hotelDetail, { headers: { Accept: 'text/html' }, cache: 'no-store' });
    if (!response.ok || response.redirected) throw new Error(response.statusText);
    cell.innerHTML = await response.text();
}

document.addEventListener('click', async (event) => {
    const row = event.target.closest('[data-hotel-open]');
    if (!row || event.metaKey || event.ctrlKey || event.shiftKey) return;
    const link = event.target.closest('a');
    if (link && link.dataset.hotelToggle === undefined) return; // "Stay22" ve "Sitede gör" kendi sayfasını açar
    event.preventDefault();
    const wasOpen = row.getAttribute('aria-expanded') === 'true';
    document.querySelectorAll('[data-hotel-open][aria-expanded="true"]').forEach((open) => {
        open.setAttribute('aria-expanded', 'false');
        open.nextElementSibling?.querySelector('[data-hotel-detail]')?.closest('tr').remove();
    });
    if (wasOpen) return;
    row.setAttribute('aria-expanded', 'true');
    const holder = document.createElement('tr');
    const cell = holder.insertCell();
    cell.colSpan = row.cells.length;
    cell.dataset.hotelDetail = row.dataset.hotelOpen;
    cell.innerHTML = `<p class="bg-slate-50 px-6 py-5 text-sm text-slate-500">${t('Yükleniyor…')}</p>`;
    row.after(holder);
    try {
        await loadDetail(cell);
    } catch {
        holder.remove();
        row.setAttribute('aria-expanded', 'false');
        toast(t('Açılamadı, tekrar dene.'), true);
    }
});
