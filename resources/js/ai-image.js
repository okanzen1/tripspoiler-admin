// Resim alanlarına "ChatGPT ile üret" düğmesi + panoya kopyalanan resmi Ctrl+V / Cmd+V ile yapıştırma.
// Düğme ChatGPT'yi (kullanıcının kendi üyeliği, ücretsiz) hazır tarifle yeni sekmede açar; tarif sayfadaki
// başlıktan ve şehirden yazılır, kullanıcının sabit kuralları (ağaç yok, yazı yok, plaka/marka yok…) eklidir.
// ChatGPT'de resmi kopyalayıp panelde Ctrl+V yapınca resim, son kullanılan resim alanına yerleşir.
import { t } from './i18n';
import { toast } from './toast';
import { cancelMany, generate, generateMany, lane, openChatGpt, queueSize, register, stopAll, unpause, untried } from './chatgpt-queue';
import { engineName, engineSwitch, engines, modeName, onModeChange, setMode } from './image-engine';

const RULES = [
    'This is a brand-new, independent request: ignore all earlier conversations, saved memories and previously created images. Never reuse, copy or imitate an earlier image; start completely from scratch.',
    'The main subject of the image must be exactly the topic of the title above; make it clearly recognizable and the focus of the picture.',
    'If a city or place is named above, the image must unmistakably show THAT city or place (its own real landmarks, streets, architecture, landscape and character), never another city or a different location.',
    'Absolutely NO trees anywhere: no trees, no palm trees, no forests, no bushes, no hedges.',
    'Do not fall back on a generic scenic landscape or the same skyline view; show the actual subject (the specific place, building, activity, food, object or situation) from a fresh, interesting viewpoint. Vary the composition, angle, light and time of day.',
    'NO text of any kind in the image: no words, letters, numbers, titles, captions, signs, logos or watermarks.',
    'If any vehicle appears (car, bus, boat, train, tram, plane): no license plates, no advertising, no brand names or logos on it. No brand names or logos anywhere in the image.',
    'No advertising of any kind: no billboards, posters, ad screens, shop or brand signs, branded clothing, bags or products.',
    'Never show a tour guide, a guide talking to a group, or a group posing for the camera.',
    'If any person appears, they must be entirely fictional: never a real, famous or identifiable person. Give each person a different, natural face; do not repeat the same face or person.',
    'If you combine several scenes into one image, blend them smoothly and aesthetically with soft, natural fades between them. Never use dashed lines, borders, frames, dividing lines, split panels or a grid collage.',
    'Photorealistic, like a professional travel photograph: natural colors, sharp details, no illustration or cartoon style.',
    'Do not ask me any questions; create the image directly.',
];

const clean = (text) => (text || '').replace(/\s+/g, ' ').trim();

// Tarifin konusu: formdaki başlık/ad alanı; yoksa sayfa başlığı
function subjectFor(input) {
    if (input.dataset.aiTitle) return { title: clean(input.dataset.aiTitle), context: clean(input.dataset.aiContext) }; // liste satırı
    const form = input.closest('form') ?? document;
    const field = form.querySelector('input[name="title"], input[name="name"], input[name="name[en]"]');
    const pageTitle = clean(document.title.replace(/·\s*TripSpoiler Admin$/, ''));
    const title = clean(field?.value) || pageTitle;
    const cities = [...document.querySelectorAll('[data-city-chips] > *')].map((chip) => clean(chip.textContent)).filter(Boolean);
    const context = [pageTitle !== title ? pageTitle : '', cities.length ? 'City: ' + cities.join(', ') : ''].filter(Boolean).join(' | ');
    return { title, context };
}

// Sayfada yazan önerilen boyut ("önerilen 1600 × 900 piksel" gibi); bulunamazsa yöne göre varsayılan
function sizeFor(input) {
    const fixed = input.dataset.aiSize?.match(/^(\d+)x(\d+)$/); // alanın kendi boyutu (data-ai-size="2400x1000")
    if (fixed) return [Number(fixed[1]), Number(fixed[2])];
    const portrait = /mobile/i.test(input.name);
    for (let node = input.parentElement, depth = 0; node && depth < 8; node = node.parentElement, depth++) {
        const sizes = [...node.textContent.matchAll(/(\d{3,4})\s*[×x]\s*(\d{3,4})/g)].map((m) => [Number(m[1]), Number(m[2])]);
        const size = sizes.find(([w, h]) => (portrait ? h > w : w >= h));
        if (size) return size;
    }
    return portrait ? [1200, 1500] : [1600, 900];
}

const gcd = (a, b) => (b ? gcd(b, a % b) : a);

// Aktivite galerisi: 1. resim kapak (blog kapağıyla aynı tarif), 2.–6. resimler aynı konunun farklı yüzleri
const GALLERY = {
    2: 'a different stop, place or highlight of this experience than the cover shows (another building, room, viewpoint or moment from the title or highlights)',
    3: 'two or three travelers quietly enjoying this experience on their own (no guide, no tour group), with natural expressions; faces may be visible, each person different and fictional; the place itself still fills most of the picture',
    4: 'a close-up detail typical of this experience: architecture, interior decoration, craftsmanship, food or texture',
    5: 'the main subject at a different time of day or season than a usual daytime photo: golden hour, blue hour, evening lights or snow',
    6: 'the wider setting of this experience: the streets, waterfront, square or scenery around it, seen from an unusual angle',
};

// Aktivite resimleri birbirine benzemesin: her resme (ürün + sıra) kendi bakış açısı, ışığı ve kadrajı düşer.
// Seçim adresteki ürün/sıra numarasından hesaplanır: aynı resim her seferinde aynı tarifi alır, farklı resimler farklı.
const VIEWS = [
    'eye-level view from a few steps away',
    'low angle looking up, making the subject feel grand',
    'high vantage point looking down over the scene',
    'aerial drone view from above',
    'view framed through an archway, window or doorway',
    'diagonal side view along a street, path or wall',
    'wide establishing shot with plenty of surroundings',
    'medium shot with a natural foreground element',
];
const LIGHTS = [
    'soft early-morning light with long shadows',
    'bright midday sun under a clear blue sky',
    'warm golden-hour light',
    'blue hour just after sunset with lights coming on',
    'soft overcast light with rich, even colours',
    'after a light rain, with reflections on the ground',
];
const LENSES = ['35 mm lens look', '24 mm wide-angle lens look', '50 mm natural lens look', '85 mm lens look with a softly blurred background'];

function hash(text) {
    let h = 2166136261;
    for (const char of text) h = Math.imul(h ^ char.charCodeAt(0), 16777619);
    return h >>> 0;
}

function styleFor(input, variant) {
    const seed = hash((input.dataset.autoUrl || '').split('?')[0] + '|' + (input.dataset.aiTitle || '') + '|' + variant);
    const pick = (list, salt) => list[(seed + salt * 7919) % list.length];
    const light = variant === 5 ? null : pick(LIGHTS, 2); // 5. resim zaten farklı saat/mevsim
    return [`Camera: ${pick(VIEWS, 1)}, ${pick(LENSES, 3)}.`, light ? `Light: ${light}.` : '', 'Make this photo clearly different from the other photos of this activity: different composition, angle and framing.']
        .filter(Boolean).join(' ');
}

function promptFor(input) {
    const { title, context } = subjectFor(input);
    const [width, height] = sizeFor(input);
    const d = gcd(width, height);
    const ratio = `${width / d}:${height / d}`;
    const shape = width > height ? 'wide horizontal (landscape)' : width < height ? 'vertical (portrait)' : 'square';
    const variant = Number(input.dataset.aiVariant || 1);
    if (variant > 1) {
        const focus = GALLERY[variant] ?? GALLERY[2 + ((variant - 2) % 5)];
        return [
            `Create a ${shape} photo for the image gallery of a travel activity page, exactly ${width} × ${height} pixels (aspect ratio ${ratio}).`,
            `Activity: "${title}"` + (context ? ` (${context})` : ''),
            `This is gallery photo ${variant}. The cover photo already shows the classic main view, so this photo must show: ${focus}.`,
            styleFor(input, variant),
            variant === 3 ? '' : 'People: none. Show the place, object or scene itself, empty or nearly empty; at most tiny, distant, unrecognizable figures in the background.',
            '',
            'Rules:',
            `- Size: ${width} × ${height} px, ${ratio} ${shape}. Keep the main subject in the center so it still looks good when the edges are cropped.`,
            ...RULES.map((rule) => '- ' + rule),
        ].join('\n');
    }
    return [
        `Create a ${shape} cover image for a travel website, exactly ${width} × ${height} pixels (aspect ratio ${ratio}).`,
        `Title / topic of the image: "${title}"` + (context ? ` (${context})` : ''),
        ...(input.dataset.aiVariant ? [styleFor(input, 1)] : []), // aktivite kapağı: aynı şehirdeki ürünlerin kapakları da birbirine benzemesin
        'People: none. This is a cover image: show the place, food, object or scene itself with no people in it (at most tiny, distant, unrecognizable figures far in the background). No tour guides, no groups, no posing travelers.',
        '',
        'Rules:',
        `- Size: ${width} × ${height} px, ${ratio} ${shape}. Keep the main subject in the center so it still looks good when the edges are cropped.`,
        ...RULES.map((rule) => '- ' + rule),
    ].join('\n');
}

// Paneldeki tek resimlik alanlar (çoklu galeri, logo/avatar ve SVG ikon alanları hariç)
// data-ai-tiles satırındaki kart düğme görünümü (Blade'deki "Resim seç" kartıyla aynı)
const TILE = 'flex flex-col items-center justify-center gap-2 rounded-2xl bg-white px-2 py-3 text-center text-xs font-semibold leading-tight text-slate-700 ring-1 ring-slate-200 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md hover:ring-slate-300';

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

const imageName = (type) => 'ai-image.' + ((type.split('/')[1] || 'png').replace('jpeg', 'jpg'));

// Yapıştırılan resmi alanın boyutuna getir: oranı tutmayan kenarlar ortadan kırpılır, küçükse büyütülür
// (ChatGPT ör. 1536 × 1024 verir; sayfa üst resimleri en az 1600 px genişlik ister)
async function fitToSize(blob, [width, height]) {
    try {
        const image = await createImageBitmap(blob);
        const scale = Math.max(width / image.width, height / image.height);
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        const w = image.width * scale;
        const h = image.height * scale;
        context.drawImage(image, (width - w) / 2, (height - h) / 2, w, h);
        const out = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
        if (out) return new File([out], 'ai-image.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    } catch {
        // okunamadıysa olduğu gibi gönder
    }
    return new File([blob], imageName(blob.type), { type: blob.type, lastModified: Date.now() });
}

const place = (blob) => {
    if (!active) {
        toast(t('Önce resmin gideceği alanın üstüne gel ya da tıkla, sonra tekrar yapıştır.'), true);
        return;
    }
    const input = active;
    fitToSize(blob, sizeFor(input)).then((file) => putFile(input, file));
    active.closest('[data-image-upload], [data-cover]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (input.dataset.aiQuick === undefined) toast(t('Resim yapıştırıldı. Kaydetmeyi unutma.'));
};

// Panoyu doğrudan oku (Safari'de ve yazı kutusu dışında "paste" olayı hiç gelmeyebiliyor)
async function readClipboard(silent = false) {
    try {
        for (const item of await navigator.clipboard.read()) {
            const type = item.types.find((type) => type.startsWith('image/'));
            if (type) return place(await item.getType(type));
        }
        if (!silent) toast(t('Panoda resim yok. ChatGPT\'de resme sağ tıklayıp "Resmi kopyala" de.'), true);
    } catch {
        if (!silent) toast(t('Tarayıcı panoyu okumaya izin vermedi. Çıkan soruda "İzin ver" de ya da resmi kutuya sürükle.'), true);
    }
}

const quickRows = [];

// Liste satırındaki hızlı alan: küçük düğmeler; yapıştırılan resim hemen sunucuya kaydedilir
function quickRow(input) {
    const slot = input.closest('[data-ai-row-slot]');
    const row = input.closest('li, tr') ?? slot;
    const small = 'grid size-9 shrink-0 place-items-center rounded-lg shadow-sm transition';
    const svg = (paths) => `<svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    const ICON_OPEN = svg('<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>');
    const ICON_PASTE = svg('<rect x="8" y="3" width="8" height="4" rx="1"/><path d="M16 5h2a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>');
    const ICON_BUSY = svg('<path d="M21 12a9 9 0 1 1-6.2-8.6"/>').replace('class="size-[18px]"', 'class="size-[18px] animate-spin"');
    const ICON_WAIT = svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>');
    const ICON_FAIL = svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/>');
    const pasteIdle = () => { paste.innerHTML = ICON_PASTE; paste.dataset.tip = t('Kopyaladığın resmi kaydet'); };
    const open = document.createElement('button');
    open.type = 'button';
    // Resmi yoksa parlak (yeşil + turuncu), resmi varsa soluk: hangi satırın eksik olduğu bir bakışta görünsün
    // Tıklanınca renk değişir: sırada = gri, üretiliyor = mavi; bitince eski rengine döner
    let state = 'idle';
    let hasImageNow = false;
    const paint = (hasImage = hasImageNow) => {
        hasImageNow = hasImage;
        open.className = small + (state === 'failed' ? ' bg-red-600 text-white ring-2 ring-red-200 hover:bg-red-700'
            : state === 'busy' ? ' bg-sky-600 text-white ring-2 ring-sky-200 hover:bg-sky-700'
            : state === 'queued' ? ' bg-slate-500 text-white ring-2 ring-slate-200 hover:bg-slate-600'
            : hasImage ? ' bg-white text-violet-500 ring-1 ring-slate-200 hover:bg-violet-50 hover:text-violet-700' : ' bg-violet-600 text-white hover:bg-violet-700');
        paste.className = small + (hasImage ? ' bg-white text-amber-500 ring-1 ring-slate-200 hover:bg-amber-50 hover:text-amber-700' : ' bg-amber-500 text-white hover:bg-amber-600') + ' disabled:opacity-70';
    };
    const openTip = () => t(':engine ile resim üret', { engine: modeName() });
    open.innerHTML = ICON_OPEN;
    open.dataset.tip = openTip();
    open.setAttribute('aria-label', t('Resim üret'));
    const paste = document.createElement('button');
    paste.type = 'button';
    paste.setAttribute('aria-label', t('Kopyaladığın resmi kaydet'));
    pasteIdle();
    paint(input.dataset.aiHasImage !== undefined);
    slot.append(open, paste, engineSwitch('small')); // 3. düğme: ChatGPT / Gemini / ikisi birden

    ['pointerenter', 'click'].forEach((type) => row.addEventListener(type, () => (active = input)));
    const setOpen = (icon, tip, next) => { open.innerHTML = icon; open.dataset.tip = tip; state = next; paint(); };
    // Aktivite: bir düğme birden çok resim (galeri) üretir; her resim sırada ayrı iş, düğme hepsinin ortak durumunu gösterir
    let rowJobs = null;
    try {
        rowJobs = input.dataset.aiJobs ? JSON.parse(input.dataset.aiJobs) : null;
    } catch {
        rowJobs = null;
    }
    if (rowJobs?.length) {
        const states = new Map();
        const show = () => {
            const list = [...states.values()];
            const busy = list.filter((entry) => entry.state === 'busy').length;
            const queued = list.filter((entry) => entry.state === 'queued');
            const left = busy + queued.length;
            if (busy) setOpen(ICON_BUSY, t('Üretiliyor · kalan :n resim · basınca iptal edilir', { n: left }), 'busy');
            else if (queued.length) {
                const first = Math.min(...queued.map((entry) => entry.n));
                const resumeAt = queued.find((entry) => entry.resumeAt)?.resumeAt;
                setOpen(ICON_WAIT, resumeAt
                    ? t('Sırada (:n resim) · günlük sınır dolu, saat :time\'de kendiliğinden başlar · basınca sıradan çıkar', { n: left, time: resumeAt })
                    : t('Sırada (:n resim, ilki :first.) · basınca sıradan çıkar', { n: left, first }), 'queued');
            } else setOpen(ICON_OPEN, input.dataset.aiTip || openTip(), 'idle');
        };
        rowJobs.forEach((entry) => {
            states.set(entry.key, { state: 'idle' });
            register(entry.key, {
                busy() { states.set(entry.key, { state: 'busy' }); show(); },
                queued(n, resumeAt) { states.set(entry.key, { state: 'queued', n, resumeAt }); show(); },
                idle() { states.set(entry.key, { state: 'idle' }); show(); },
                failed() { states.set(entry.key, { state: 'idle' }); show(); },
                saved(url) {
                    states.set(entry.key, { state: 'idle' });
                    // liste resmi kapak kalsın: sadece kapak (1.) gelince ya da hiç resim yokken değişir
                    if (Number(entry.variant) === 1 || !row.querySelector('img[data-image-thumb]')) showSaved({ url });
                    else window.liveRefresh?.();
                    show();
                },
            });
        });
        const asJob = (entry) => {
            const fake = { dataset: { aiTitle: entry.title, aiContext: entry.context, aiSize: input.dataset.aiSize, autoUrl: entry.auto, aiVariant: entry.variant } };
            return { key: entry.key, statusUrl: entry.key, url: 'https://chatgpt.com/?q=' + encodeURIComponent(promptFor(fake)) + '&tsauto=1' + jobFor(fake) };
        };
        open.addEventListener('click', () => {
            active = input;
            if (state === 'busy' || state === 'queued') return cancelMany(rowJobs.map((entry) => entry.key));
            generateMany(rowJobs.map(asJob), true);
        });
        paste.addEventListener('click', () => {
            active = input;
            readClipboard();
        });
        input.addEventListener('change', () => upload());
        show();
        return;
    }
    // Sıra (chatgpt-queue.js): sayfa değişse de sürer; düğme sıradaki durumu gösterir
    const key = input.dataset.statusUrl;
    if (key) {
        register(key, {
            busy() { setOpen(ICON_BUSY, t('Üretiliyor… · basınca iptal edilir'), 'busy'); },
            queued(n, resumeAt) {
                setOpen(ICON_WAIT, resumeAt
                    ? t('Sırada (:n.) · günlük sınır dolu, saat :time\'de kendiliğinden başlar · tekrar basınca sıradan çıkar', { n, time: resumeAt })
                    : t('Sırada (:n.) · tekrar basınca sıradan çıkar', { n }), 'queued');
            },
            idle() { setOpen(ICON_OPEN, openTip(), 'idle'); },
            failed(message) { setOpen(ICON_FAIL, t('Hata verdi: :m · tekrar basınca yeniden dener', { m: message }), 'failed'); },
            saved(url) { showSaved({ url }); },
        });
    }
    onModeChange(() => { if (state === 'idle') open.dataset.tip = openTip(); });
    const job = () => ({ key, url: 'https://chatgpt.com/?q=' + encodeURIComponent(promptFor(input)) + '&tsauto=1' + jobFor(input), statusUrl: key });
    // "Tümünü yap" düğmesi resmi olmayan satırları buradan toplar
    if (key) quickRows.push({ key, missing: () => !hasImageNow, job });
    open.addEventListener('click', () => {
        active = input;
        if (!key) return openChatGpt(job().url);
        generate(job());
    });
    paste.addEventListener('click', () => {
        active = input;
        readClipboard();
    });

    // küçültme (image-compress.js) bitince gelen olay: kaydet
    input.addEventListener('change', () => upload());

    async function upload() {
        const file = input.files?.[0];
        if (!file) return;
        paste.disabled = open.disabled = true;
        paste.innerHTML = ICON_BUSY;
        paste.dataset.tip = t('Kaydediliyor…');
        const body = new FormData();
        body.append('image', file);
        try {
            const response = await fetch(input.dataset.uploadUrl, {
                method: 'POST',
                body,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.errors?.image?.[0] ?? data.message ?? '');
            showSaved(data);
            toast(data.message || t('Kapak resmi kaydedildi.'));
        } catch (error) {
            paste.disabled = open.disabled = false;
            pasteIdle();
            toast(error.message || t('Resim kaydedilemedi, tekrar dene.'), true);
        }
    }

    // Kaydedilen resmi satırda göster (elle yapıştırma ya da ChatGPT betiğinin kendiliğinden gönderdiği)
    function showSaved(data) {
            row.querySelectorAll('[data-image-gone]').forEach((element) => element.remove());
            const thumb = row.querySelector('[data-image-thumb]');
            if (data.url) data.url += (data.url.includes('?') ? '&' : '?') + 'v=' + Date.now(); // aynı adla değiştiyse eskisi görünmesin
            if (thumb instanceof HTMLImageElement && data.url) {
                thumb.src = data.url;
            } else if (thumb && data.url) {
                const image = document.createElement('img');
                image.src = data.url;
                image.alt = '';
                image.dataset.imageThumb = '';
                image.dataset.zoom = ''; // tıklayınca büyüsün (image-zoom.js)
                image.className = thumb.dataset.thumbClass || 'h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-slate-200';
                thumb.replaceWith(image);
            }
            const badge = row.querySelector('[data-image-badge]');
            if (badge) {
                badge.className = 'rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200';
                badge.textContent = t('Kapak resmi var');
            }
            // düğmeler yerinde kalır: istersen yeniden üretip tekrar kaydedebilirsin
            paste.disabled = open.disabled = false;
            pasteIdle();
            input.value = '';
            paint(true);
            window.liveRefresh?.(); // menüdeki "resmi eksik" sayıları hemen düşsün
    }

}

// ChatGPT betiğine iş: resmi nereye gönderecek, hangi boyutta (adres içinde base64)
function jobFor(input) {
    if (!input.dataset.autoUrl) return '';
    const [w, h] = sizeFor(input);
    const json = JSON.stringify({ u: input.dataset.autoUrl, w, h, t: subjectFor(input).title });
    return '&tsup=' + encodeURIComponent(btoa(String.fromCharCode(...new TextEncoder().encode(json))));
}

// Liste başındaki toplu üretim: "Eksik resimleri ChatGPT'de üret" (sıraya al) + üretim sürerken "Durdur".
// Üretim sürerken de eklenecek yeni eksik varsa "Kalanları da sıraya ekle" görünür (iki düğme yan yana).
function allButton(holder) {
    const svg = (paths, size) => `<svg class="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    const SPARK = '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>';
    const PLUS = '<path d="M12 5v14M5 12h14"/>';
    const STOP = '<rect x="6" y="6" width="12" height="12" rx="2" fill="currentColor" stroke="none"/>';
    const tile = holder.dataset.aiAll === 'tile'; // blog, yerler: toplu iş kartı; şehir rehberi: başlık düğmesi
    holder.className = 'contents';

    // Sunucu bütün sayfalardaki resimsizleri verdiyse (blog, yerler) onlar; yoksa bu sayfadaki satırlar
    let serverJobs = null;
    try {
        serverJobs = holder.dataset.aiJobs ? JSON.parse(holder.dataset.aiJobs) : null;
    } catch {
        serverJobs = null;
    }
    const saved = new Set(); // bu arada resmi gelenler
    window.addEventListener('ts-cover-saved', (event) => saved.add(event.detail));
    const asInput = (job) => ({ dataset: { aiTitle: job.title, aiContext: job.context, aiSize: holder.dataset.aiSize || '1600x900', autoUrl: job.auto, aiVariant: job.variant } });
    const allMissing = () => serverJobs
        ? serverJobs.filter((job) => !saved.has(job.key)).map((job) => ({ key: job.key, statusUrl: job.key, url: () => 'https://chatgpt.com/?q=' + encodeURIComponent(promptFor(asInput(job))) + '&tsauto=1' + jobFor(asInput(job)) }))
        : quickRows.filter((row) => row.missing()).map((row) => ({ key: row.key, statusUrl: row.key, url: () => row.job().url }));
    // sıraya alınabilecekler: sırada olmayan ve 12 saatte denenmemiş eksikler (tekrar basınca aynıları alınmaz)
    const addable = () => {
        const list = allMissing();
        const keys = new Set(untried(list.map((job) => job.key), !serverJobs)); // tek sayfanın düğmesi (ör. bir şehrin alanları): daha önce denenenler de alınır
        return list.filter((job) => keys.has(job.key));
    };

    const make = () => {
        const button = document.createElement('button');
        button.type = 'button';
        holder.append(button);
        return button;
    };
    const add = make();
    const stop = make();
    // Araç kartları: kart görünümünde "ChatGPT sırası" + "Gemini sırası" (basınca açılır/kapanır); başlıkta tek seçme düğmesi
    const lanes = tile ? ['chatgpt', 'gemini'].map((engine) => ({ engine, button: make() })) : [];
    if (!tile) holder.append(engineSwitch('header'));
    const toggle = (engine) => {
        const on = new Set(engines());
        if (on.has(engine) && on.size === 1) return toast(t('En az bir araç açık kalmalı. Önce diğerini aç.'), true);
        on.has(engine) ? on.delete(engine) : on.add(engine);
        setMode(on.size === 2 ? 'both' : [...on][0]);
    };
    lanes.forEach(({ engine, button }) => button.addEventListener('click', () => {
        const info = lane(engine);
        if (info.on && info.pausedUntil && !info.running) return unpause(engine) || toast(t(':engine sınır beklemesi kaldırıldı, hemen dener.', { engine: engineName(engine) }));
        toggle(engine);
    }));

    const scope = holder.dataset.aiScope || (serverJobs ? t('Bütün sayfalardakiler, sırayla tek tek') : t('Bu sayfadakiler, sırayla tek tek'));

    // kart / başlık düğmesi çizimi; renk: mor (üret), kırmızı (durdur)
    const draw = (button, { tone, icon, title, sub, count, disabled, tip }) => {
        const key = [tone, title, sub, count, disabled].join('|');
        button.hidden = false;
        if (button.dataset.key === key) return;
        button.dataset.key = key;
        button.disabled = disabled;
        button.dataset.tip = tip;
        const red = tone === 'red';
        if (tile) {
            button.className = 'group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 transition hover:-translate-y-0.5 hover:shadow-md disabled:pointer-events-none disabled:opacity-60 '
                + (red ? 'ring-rose-200 hover:ring-rose-300' : 'ring-slate-200/70 hover:ring-violet-200');
            button.innerHTML = `<span class="grid size-11 shrink-0 place-items-center rounded-xl text-white shadow-sm ${red ? 'bg-gradient-to-br from-rose-500 to-red-600' : 'bg-gradient-to-br from-violet-500 to-fuchsia-500'}">${svg(icon, 'size-5')}</span>`
                + '<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900"></span><span class="block text-xs text-slate-500"></span></span>'
                + `<b class="text-2xl font-bold tabular-nums ${red ? 'text-rose-600' : 'text-violet-600'}"></b>`;
            const [titleEl, subEl] = button.querySelectorAll('.flex-1 > span');
            titleEl.textContent = title;
            subEl.textContent = sub;
        } else {
            button.className = 'inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold ring-1 transition disabled:cursor-default disabled:text-slate-400 disabled:ring-slate-200 disabled:hover:bg-transparent '
                + (red ? 'text-rose-700 ring-rose-200 hover:bg-rose-50' : 'text-violet-700 ring-violet-200 hover:bg-violet-50');
            button.innerHTML = `${svg(icon, 'size-4')}<span></span><b class="rounded-full px-1.5 text-xs font-semibold tabular-nums ${red ? 'bg-rose-50' : 'bg-violet-50'}"></b>`;
            button.querySelector('span').textContent = title;
        }
        const badge = button.querySelector('b');
        badge.textContent = count || '';
        badge.hidden = !count;
    };

    const drawLane = ({ engine, button }) => {
        const info = lane(engine);
        const name = engineName(engine);
        const green = engine === 'chatgpt';
        const sub = !info.on ? t('Kapalı · açmak için bas')
            : info.running ? t('Üretiyor: :title', { title: info.running })
            : info.pausedUntil ? t('Günlük sınır dolu · saat :time\'de devam eder', { time: info.pausedUntil })
            : info.waiting ? t('Sıradakini alıyor…') : t('Açık · sıra boş');
        const key = [info.on, sub, info.done].join('|');
        if (button.dataset.key === key) return;
        button.dataset.key = key;
        button.dataset.tip = info.on ? t(':engine açık: sıradaki resimleri tek tek yapar. Kapatmak için bas (üretmekte olduğu resim biter).', { engine: name }) : t(':engine kapalı. Açınca sıradaki resimleri o da yapar (ikisi aynı anda çalışır).', { engine: name });
        const tone = !info.on ? 'bg-slate-300' : info.pausedUntil && !info.running ? 'bg-gradient-to-br from-amber-400 to-orange-500' : green ? 'bg-gradient-to-br from-emerald-500 to-emerald-700' : 'bg-gradient-to-br from-blue-500 to-indigo-600';
        button.className = 'group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 transition hover:-translate-y-0.5 hover:shadow-md '
            + (info.on ? (green ? 'ring-emerald-200 hover:ring-emerald-300' : 'ring-blue-200 hover:ring-blue-300') : 'ring-slate-200/70 opacity-70 hover:opacity-100');
        const logo = green ? '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/>' : '<path d="M12 2c.6 5.4 4.6 9.4 10 10-5.4.6-9.4 4.6-10 10-.6-5.4-4.6-9.4-10-10 5.4-.6 9.4-4.6 10-10z"/>';
        const icon = info.running ? '<path d="M21 12a9 9 0 1 1-6.2-8.6"/>' : logo;
        button.innerHTML = `<span class="grid size-11 shrink-0 place-items-center rounded-xl text-white shadow-sm ${tone}">${svg(icon, 'size-5' + (info.running ? ' animate-spin' : ''))}</span>`
            + '<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900"></span><span class="block truncate text-xs text-slate-500"></span></span>'
            + `<span class="text-right"><b class="block text-2xl font-bold tabular-nums ${info.on ? (green ? 'text-emerald-600' : 'text-blue-600') : 'text-slate-400'}"></b><span class="block text-[10px] text-slate-400"></span></span>`;
        const [titleEl, subEl] = button.querySelectorAll('.flex-1 > span');
        titleEl.textContent = t(':engine sırası', { engine: name }) + (info.on ? '' : ' · ' + t('kapalı'));
        subEl.textContent = sub;
        button.querySelector('b').textContent = info.done;
        button.querySelector('b + span').textContent = t('bugün');
    };

    const render = () => {
        lanes.forEach(drawLane);
        const left = queueSize(); // sırada + üretilen (bütün panel)
        const more = addable().length;
        if (left) {
            draw(stop, { tone: 'red', icon: STOP, title: t('Üretim sürüyor · durdur'), sub: t('Kalan :n resim. Basınca hepsi durur', { n: left }), count: left, disabled: false, tip: t('Sıradaki ve üretilen bütün resimleri durdurur') });
            if (more) draw(add, { tone: 'violet', icon: PLUS, title: t('Kalanları da sıraya ekle'), sub: t(':n eksik daha var, sıranın sonuna eklenir', { n: more }), count: more, disabled: false, tip: t('Henüz sırada olmayan eksik resimleri de sıraya ekler') });
            else add.hidden = true;
        } else {
            stop.hidden = true;
            draw(add, more
                ? { tone: 'violet', icon: SPARK, title: t('Eksik resimleri :engine ile üret', { engine: modeName() }), sub: scope, count: more, disabled: false, tip: t('Resmi olmayanların hepsi tek tek üretilir, bitince kendiliğinden kaydedilir') }
                : { tone: 'violet', icon: SPARK, title: t('Eksik resim yok'), sub: allMissing().length ? t('Kalanlar az önce denendi; tek tek satırdan deneyebilirsin') : t('Hepsinin resmi var'), count: 0, disabled: true, tip: '' });
        }
    };
    add.addEventListener('click', () => {
        const jobs = addable().map((job) => ({ key: job.key, statusUrl: job.statusUrl, url: job.url() }));
        if (jobs.length) generateMany(jobs, !serverJobs);
        render();
    });
    stop.addEventListener('click', () => {
        stopAll();
        render();
    });
    render();
    setInterval(render, 1000); // sıra ve resimler değiştikçe
}

inputs.forEach((input) => {
    if (input.dataset.aiQuick !== undefined) return quickRow(input);
    const slot = input.closest('[data-image-upload]')?.querySelector('[data-ai-slot]');
    const label = input.closest('label');
    const row = slot ? null : label?.parentElement; // "Resim seç" düğmesinin satırı

    // Düğmeler "Resim seç" ile aynı boyda, aynı satırda; geniş kapak alanında sağ sütunda alt alta
    const size = slot ? 'w-full justify-center' : '';
    const buttons = document.createElement('template');
    buttons.innerHTML = `
        <button type="button" data-ai-open class="${size} inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z" /><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z" /></svg>
            <span></span>
        </button>
        <button type="button" data-ai-paste class="${size} inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-600">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="3" width="8" height="4" rx="1" /><path d="M16 5h2a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2" /></svg>
            <span></span>
        </button>`;
    const open = buttons.content.querySelector('[data-ai-open]');
    const paste = buttons.content.querySelector('[data-ai-paste]');
    const openLabel = () => (tiles ? t(':engine ile üret', { engine: engineName(engines()[0]) }) : t(':engine ile resim üret', { engine: engineName(engines()[0]) }));
    paste.querySelector('span').textContent = t('Kopyaladığın resmi yapıştır');
    paste.title = t('ChatGPT\'de / Gemini\'de resmi kopyala, burada Ctrl+V (Mac: Cmd+V) yap.');

    const hint = document.createElement('p');
    hint.className = 'text-xs text-slate-500';
    hint.textContent = t('ChatGPT\'de / Gemini\'de resmi kopyala, burada Ctrl+V (Mac: Cmd+V) yap.');

    // Kart düğmeler (data-ai-tiles satırı, ör. şehir banner penceresi): üçü aynı boyda, ikon üstte, kısa yazı
    const tiles = row?.dataset.aiTiles !== undefined;
    if (!tiles) open.querySelector('span').textContent = openLabel();
    // Tek alan: "İkisi birden" anlamsız, ilk açık araçla açılır; yazı seçime göre değişir
    onModeChange(() => { (open.querySelector('span:last-child') ?? open.querySelector('span')).textContent = openLabel(); });
    const choose = engineSwitch(tiles ? 'button' : 'button');
    if (tiles) {
        const tile = (button, tone, label) => {
            const icon = button.querySelector('svg');
            icon.setAttribute('class', 'size-4');
            button.className = TILE;
            button.innerHTML = `<i class="grid size-9 place-items-center rounded-xl text-white shadow-sm ${tone}"></i><span></span>`;
            button.querySelector('i').append(icon);
            button.querySelector('span').textContent = label;
        };
        tile(open, 'bg-gradient-to-br from-emerald-500 to-emerald-700', openLabel());
        tile(paste, 'bg-gradient-to-br from-amber-400 to-orange-500', t('Yapıştır'));
        hint.className = 'mt-2 text-[11px] text-slate-400';
    }

    if (tiles) choose.className = TILE;
    if (slot) {
        slot.className = 'grid gap-2';
        choose.classList.add('w-full', 'justify-center');
        slot.append(open, choose, paste, hint);
    } else if (tiles) {
        label.after(open, choose, paste);
        row.after(hint);
    } else if (row && row.classList.contains('flex')) {
        label.after(open, choose, paste); // Resim seç · ChatGPT ile üret · Araç · Yapıştır (Kaldır en sonda kalır)
        row.after(hint);
    } else {
        const wrap = document.createElement('div');
        wrap.className = 'flex flex-wrap items-center gap-2';
        wrap.append(open, choose, paste);
        (label ?? input).after(wrap);
        wrap.after(hint);
    }
    const block = open.parentElement;

    // Hangi alana yapıştırılacak: en son düğmesine basılan / üstüne gelinen / tıklanan alan
    const area = input.closest('[data-image-upload], [data-cover]') ?? block.parentElement?.parentElement;
    ['pointerenter', 'click'].forEach((type) => area?.addEventListener(type, () => (active = input)));

    open.addEventListener('click', () => {
        active = input;
        const prompt = promptFor(input);
        navigator.clipboard?.writeText(prompt).catch(() => {}); // açılmazsa elle yapıştırılabilsin
        openChatGpt('https://chatgpt.com/?q=' + encodeURIComponent(prompt) + '&tsauto=1', engines()[0]);
        toast(t(':engine açıldı. Beğendiğin resmi kopyala, bu sayfaya dönüp Ctrl+V yap.', { engine: engineName(engines()[0]) }));
    });

    paste.addEventListener('click', () => {
        active = input;
        readClipboard();
    });
});

const inEditor = (element) => element?.closest?.('[contenteditable="true"], [data-rich-editor]');
const typing = (element) => inEditor(element) || element?.matches?.('input:not([type="file"]):not([type="checkbox"]):not([type="radio"]):not([type="range"]), textarea, select');

if (inputs.length) {
    let handled = false;

    document.addEventListener('paste', (event) => {
        const data = event.clipboardData;
        const file = [...(data?.files ?? [])].find((f) => f.type.startsWith('image/'))
            ?? [...(data?.items ?? [])].find((item) => item.kind === 'file' && item.type.startsWith('image/'))?.getAsFile();
        if (!file || inEditor(event.target)) return; // yazı editörüne yapıştırılan resim kendi işini yapsın
        handled = true;
        event.preventDefault();
        place(file);
    });

    // Cmd/Ctrl+V: "paste" olayı gelmezse (Safari, odakta yazı kutusu yokken) panoyu kendimiz okuruz
    document.addEventListener('keydown', (event) => {
        if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'v' || event.shiftKey || event.altKey) return;
        if (typing(document.activeElement)) return;
        handled = false;
        setTimeout(() => { if (!handled) readClipboard(true); }, 120);
    });
}

document.querySelectorAll('[data-ai-all]').forEach(allButton);
