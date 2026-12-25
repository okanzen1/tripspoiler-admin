// Partner formu: "Ne satıyor?" seçilince o türün alanları açılır; Stay22'nin otel adresi boşsa hazır gelir.
document.querySelectorAll('[data-partner-types]').forEach((box) => {
    const form = box.closest('form');
    const boxes = [...box.querySelectorAll('input[type=checkbox]')];
    const url = form.elements.hotel_url;

    const isStay22 = () => {
        const name = form.elements.name.value.toLowerCase().replace(/[^a-z0-9]/g, '');
        return name === 'stay22' || /^(https?:\/\/)?([\w-]+\.)*stay22\.com([/:?#]|$)/i.test(form.elements.website.value.trim());
    };
    const refresh = () => {
        boxes[0].setCustomValidity(boxes.some((el) => el.checked) ? '' : box.dataset.required);
        form.querySelectorAll('[data-partner-type]').forEach((section) => {
            const on = boxes.some((el) => el.checked && el.value === section.dataset.partnerType);
            section.classList.toggle('hidden', !on);
            section.querySelectorAll('[data-type-required]').forEach((el) => (el.required = on));
            if (on && section.dataset.partnerType === 'hotel' && !url.value.trim() && isStay22()) url.value = box.dataset.stay22Url;
        });
    };
    box.addEventListener('change', refresh);
    form.elements.name.addEventListener('change', refresh);
    form.elements.website.addEventListener('change', refresh);
    refresh();
});
