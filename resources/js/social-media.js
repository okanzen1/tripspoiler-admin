// Yönetim › Social Media: paylaşım görsellerini büyük gösterir; adresi açılmayan görselde hata göstergesi açar.
// Görseller kayıttaki adreslerinden doğrudan (tembel) yüklenir; burada indirilmez ya da kopyalanmaz.

const markBroken = (img) => {
    img.hidden = true;
    img.closest('[data-social-image]')?.querySelector('[data-social-error]')?.removeAttribute('hidden');
};

// JS yüklenmeden önce hata vermiş görseller
document.querySelectorAll('img[data-social-img]').forEach((img) => {
    if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) {
        markBroken(img);
    }
});
// sonradan (tembel yüklenirken) hata verenler: "error" olayı kabarmaz, yakalama aşamasında dinlenir
document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement && event.target.matches('img[data-social-img]')) {
        markBroken(event.target);
    }
}, true);

const dialog = document.querySelector('[data-social-lightbox]');
if (dialog) {
    const big = dialog.querySelector('[data-social-lightbox-img]');
    const error = dialog.querySelector('[data-social-lightbox-error]');
    const title = dialog.querySelector('[data-social-lightbox-title]');
    const link = dialog.querySelector('[data-social-lightbox-link]');

    big.addEventListener('load', () => { big.hidden = false; error.hidden = true; });
    big.addEventListener('error', () => { big.hidden = true; error.hidden = false; });

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-social-image]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        const url = trigger.dataset.socialImage;
        big.hidden = false;
        error.hidden = true;
        big.alt = trigger.dataset.socialTitle || '';
        big.src = url;
        title.textContent = trigger.dataset.socialTitle || '';
        link.href = url;
        dialog.showModal();
    });

    dialog.querySelector('[data-social-lightbox-close]').addEventListener('click', () => dialog.close());
    // pencerenin dışına (karartılmış alana) tıklanınca kapanır
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => big.removeAttribute('src'));
}
