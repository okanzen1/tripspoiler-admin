// Resim alanlarına "ChatGPT ile üret" düğmesi + panoya kopyalanan resmi Ctrl+V / Cmd+V ile yapıştırma.
// Düğme ChatGPT'yi (kullanıcının kendi üyeliği, ücretsiz) hazır tarifle yeni sekmede açar; tarif sayfadaki
// başlıktan ve şehirden yazılır, kullanıcının sabit kuralları (ağaç yok, yazı yok, plaka/marka yok…) eklidir.
// ChatGPT'de resmi kopyalayıp panelde Ctrl+V yapınca resim, son kullanılan resim alanına yerleşir.
import { t } from './i18n';
import { toast } from './toast';

const RULES = [
    'The main subject of the image must be exactly the topic of the title above; make it clearly recognizable and the focus of the picture.',
    'Absolutely NO trees anywhere: no trees, no palm trees, no forests, no bushes, no hedges.',
    'Do not fall back on a generic scenic landscape or the same skyline view; show the actual subject (the specific place, building, activity, food, object or situation) from a fresh, interesting viewpoint. Vary the composition, angle, light and time of day.',
    'NO text of any kind in the image: no words, letters, numbers, titles, captions, signs, logos or watermarks.',
    'If any vehicle appears (car, bus, boat, train, tram, plane): no license plates, no advertising, no brand names or logos on it. No brand names or logos anywhere in the image.',
    'If you combine several scenes into one image, blend them smoothly and aesthetically with soft, natural fades between them. Never use dashed lines, borders, frames, dividing lines, split panels or a grid collage.',
    'Photorealistic, like a professional travel photograph: natural colors, sharp details, no illustration or cartoon style.',
    'Do not ask me any questions; create the image directly.',
];

const clean = (text) => (text || '').replace(/\s+/g, ' ').trim();

// Tarifin konusu: formdaki başlık/ad alanı; yoksa sayfa başlığı
function subjectFor(input) {
    const form = input.closest('form') ?? document;
    const field = form.querySelector('input[name="title"], input[name="name"], input[name="name[en]"]');
    const pageTitle = clean(document.title.replace(/·\s*TripSpoiler Admin$/, ''));
    const title = clean(field?.value) || pageTitle;
    const cities = [...document.querySelectorAll('[data-city-chips] > *')].map((chip) => clean(chip.textContent)).filter(Boolean);
    const context = [pageTitle !== title ? pageTitle : '', cities.length ? 'City: ' + cities.join(', ') : ''].filter(Boolean).join(' | ');
    return { title, context };
}

function promptFor(input) {
    const { title, context } = subjectFor(input);
    const portrait = /mobile/i.test(input.name);
    return [
        `Create a ${portrait ? 'vertical (portrait, 9:16)' : 'wide horizontal (landscape, 16:9)'} cover image for a travel website.`,
        `Title / topic of the image: "${title}"` + (context ? ` (${context})` : ''),
        '',
        'Rules:',
        ...RULES.map((rule) => '- ' + rule),
    ].join('\n');
}

// Paneldeki tek resimlik alanlar (çoklu galeri, logo/avatar ve SVG ikon alanları hariç)
const inputs = [...document.querySelectorAll('input[type="file"][accept*="image"]:not([multiple]):not([data-no-compress])')]
    .filter((input) => {
        const box = input.closest('[data-image-upload]');
        return !box || box.querySelector('[data-ai-slot]'); // x-admin.image-upload: sadece geniş (kapak) alanlar
    });

let active = inputs.length === 1 ? inputs[0] : null;

const putFile = (input, file) => {
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true })); // küçültme (image-compress.js) + önizleme
};

inputs.forEach((input) => {
    const block = document.createElement('div');
    block.className = 'flex flex-wrap items-center gap-x-3 gap-y-1';
    block.innerHTML = `
        <button type="button" data-ai-open class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z" /><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z" /></svg>
            <span></span>
        </button>
        <span class="text-xs text-slate-500"></span>`;
    block.querySelector('[data-ai-open] span').textContent = t('ChatGPT ile üret');
    block.querySelector('span.text-xs').textContent = t('ChatGPT\'de resmi kopyala, burada Ctrl+V (Mac: Cmd+V) yap.');

    const slot = input.closest('[data-image-upload]')?.querySelector('[data-ai-slot]');
    if (slot) slot.append(block);
    else (input.closest('label') ?? input).insertAdjacentElement('afterend', block);

    // Hangi alana yapıştırılacak: en son düğmesine basılan / üstüne gelinen / tıklanan alan
    const area = input.closest('[data-image-upload], [data-cover]') ?? block.parentElement?.parentElement;
    ['pointerenter', 'click'].forEach((type) => area?.addEventListener(type, () => (active = input)));

    block.querySelector('[data-ai-open]').addEventListener('click', () => {
        active = input;
        const prompt = promptFor(input);
        navigator.clipboard?.writeText(prompt).catch(() => {}); // açılmazsa elle yapıştırılabilsin
        window.open('https://chatgpt.com/?q=' + encodeURIComponent(prompt), '_blank', 'noopener');
        toast(t('ChatGPT açıldı. Beğendiğin resmi kopyala, bu sayfaya dönüp Ctrl+V yap.'));
    });
});

if (inputs.length) {
    document.addEventListener('paste', (event) => {
        const file = [...(event.clipboardData?.items ?? [])].find((item) => item.kind === 'file' && item.type.startsWith('image/'))?.getAsFile();
        if (!file) return;
        // Yazı editörlerine (blog içeriği vb.) yapıştırılan resimler kendi işini yapsın
        if (event.target.closest?.('[contenteditable="true"], [data-rich-editor]')) return;
        if (!active) {
            toast(t('Önce resmin gideceği alanın üstüne gel ya da tıkla, sonra tekrar yapıştır.'), true);
            return;
        }
        event.preventDefault();
        const extension = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
        putFile(active, new File([file], 'ai-image.' + extension, { type: file.type, lastModified: Date.now() }));
        toast(t('Resim yapıştırıldı. Kaydetmeyi unutma.'));
    });
}
