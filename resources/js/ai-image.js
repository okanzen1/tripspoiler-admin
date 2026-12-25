// Resim alanlarına "ChatGPT ile üret" düğmesi + panoya kopyalanan resmi Ctrl+V / Cmd+V ile yapıştırma.
// Düğme ChatGPT'yi (kullanıcının kendi üyeliği, ücretsiz) hazır tarifle yeni sekmede açar; tarif sayfadaki
// başlıktan ve şehirden yazılır, kullanıcının sabit kuralları (ağaç yok, yazı yok, plaka/marka yok…) eklidir.
// ChatGPT'de resmi kopyalayıp panelde Ctrl+V yapınca resim, son kullanılan resim alanına yerleşir.
import { t } from './i18n';
import { logoSvg } from './engine-logos';
import { toast } from './toast';
import { cancelMany, countType, generate, generateMany, lane, moveType, openChatGpt, queueSize, register, setPacker, stopAll, typeOf, setBuilder, unpause, untried } from './chatgpt-queue';
import { engineName } from './image-engine';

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

// Sırada tarifin bu kısmı kısaltılarak saklanır (chatgpt-queue.js pack/unpack): adreste aynen geçtiği hâli
setPacker(encodeURIComponent(RULES.map((rule) => '- ' + rule).join('\n')));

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

// Resim üretimi sadece site sahibinin hesabında (layout'ta <meta name="ts-images">): editörde düğmeler hiç çıkmaz
const owner = !!document.querySelector('meta[name="ts-images"]');
const lazy = owner && !!document.querySelector('[data-hotel-photo], [data-hotel-open]'); // resim düğmeleri sonradan gelen satırlar (hotel-photo.js)
const inputs = !owner ? [] : [...document.querySelectorAll('input[type="file"][accept*="image"]:not([multiple]):not([data-no-compress])')]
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

/** Sayfa açıldıktan sonra gelen hızlı alan (hotel-photo.js) */
export const bindQuickRow = (input) => { if (owner) quickRow(input); };

// Liste satırındaki hızlı alan: küçük düğmeler; yapıştırılan resim hemen sunucuya kaydedilir
function quickRow(input) {
    const slot = input.closest('[data-ai-row-slot]');
    const row = input.closest('li, tr') ?? slot;
    const small = 'grid size-9 shrink-0 place-items-center rounded-lg shadow-sm transition';
    const svg = (paths) => `<svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    // araçların kendi logoları (engine-logos.js)
    const ICON_OPEN = logoSvg('chatgpt', 'size-[18px]');
    const ICON_GEMINI = logoSvg('gemini', 'size-[18px]');
    const ICON_FLOW = logoSvg('flow', 'size-[18px]');
    const ICON_AIMODE = logoSvg('aimode', 'size-[18px]');
    const ICON_PASTE = svg('<rect x="8" y="3" width="8" height="4" rx="1"/><path d="M16 5h2a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>');
    const ICON_BUSY = svg('<path d="M21 12a9 9 0 1 1-6.2-8.6"/>').replace('class="size-[18px]"', 'class="size-[18px] animate-spin"');
    const ICON_WAIT = svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>');
    const ICON_FAIL = svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/>');
    const pasteIdle = () => { paste.innerHTML = ICON_PASTE; paste.dataset.tip = t('Kopyaladığın resmi kaydet'); };
    // İki üret düğmesi: yeşil = ChatGPT ile üret, mavi = Gemini ile üret (basılan aracın sırasına girer) + yapıştır.
    // Resmi yoksa parlak, resmi varsa soluk: hangi satırın eksik olduğu bir bakışta görünsün.
    // Sıraya girince o aracın düğmesi değişir: sırada = gri saat, üretiliyor = dönen; bitince eski hâline döner.
    const open = document.createElement('button');
    open.type = 'button';
    const gem = document.createElement('button');
    gem.type = 'button';
    const flw = document.createElement('button'); // mor = Flow ile üret (Flow'da Enter'a sen basarsın)
    flw.type = 'button';
    const aim = document.createElement('button'); // turkuaz = Google AI Mode ile üret
    aim.type = 'button';
    const buttons = { chatgpt: open, gemini: gem, flow: flw, aimode: aim };
    const IDLE_ICON = { chatgpt: ICON_OPEN, gemini: ICON_GEMINI, flow: ICON_FLOW, aimode: ICON_AIMODE };
    // renkler: ChatGPT yeşil, Gemini mavi, Flow mor
    const HUE = {
        chatgpt: { busy: ' bg-emerald-700 text-white ring-2 ring-emerald-200', soft: ' bg-white text-emerald-600 ring-1 ring-slate-200 hover:bg-emerald-50', full: ' bg-emerald-600 text-white hover:bg-emerald-700' },
        gemini: { busy: ' bg-blue-700 text-white ring-2 ring-blue-200', soft: ' bg-white text-blue-600 ring-1 ring-slate-200 hover:bg-blue-50', full: ' bg-blue-600 text-white hover:bg-blue-700' },
        flow: { busy: ' bg-violet-700 text-white ring-2 ring-violet-200', soft: ' bg-white text-violet-600 ring-1 ring-slate-200 hover:bg-violet-50', full: ' bg-violet-600 text-white hover:bg-violet-700' },
        aimode: { busy: ' bg-cyan-700 text-white ring-2 ring-cyan-200', soft: ' bg-white text-cyan-600 ring-1 ring-slate-200 hover:bg-cyan-50', full: ' bg-cyan-600 text-white hover:bg-cyan-700' },
    };
    const idleTip = (engine) => t(':engine ile resim üret', { engine: engineName(engine) });
    let state = 'idle';
    let stateEngine = 'chatgpt'; // sırada / üretilen iş hangi araçta
    let stateIcon = ICON_OPEN;
    let stateTip = '';
    let hasImageNow = false;
    const paint = (hasImage = hasImageNow) => {
        hasImageNow = hasImage;
        Object.entries(buttons).forEach(([engine, button]) => {
            const mine = state !== 'idle' && engine === stateEngine;
            const hue = HUE[engine];
            button.className = small + (mine
                ? (state === 'failed' ? ' bg-red-600 text-white ring-2 ring-red-200 hover:bg-red-700'
                    : state === 'busy' ? hue.busy
                    : ' bg-slate-500 text-white ring-2 ring-slate-200 hover:bg-slate-600')
                : hasImage ? hue.soft : hue.full);
            button.innerHTML = mine ? stateIcon : IDLE_ICON[engine];
            button.dataset.tip = mine ? stateTip : (state !== 'idle' ? t('Önce öbür sıradakini bitir ya da iptal et') : (input.dataset.aiTip && engine === 'chatgpt' ? input.dataset.aiTip : idleTip(engine)));
            button.setAttribute('aria-label', idleTip(engine));
        });
        paste.className = small + (hasImage ? ' bg-white text-amber-500 ring-1 ring-slate-200 hover:bg-amber-50 hover:text-amber-700' : ' bg-amber-500 text-white hover:bg-amber-600') + ' disabled:opacity-70';
    };
    const paste = document.createElement('button');
    paste.type = 'button';
    paste.setAttribute('aria-label', t('Kopyaladığın resmi kaydet'));
    pasteIdle();
    paint(input.dataset.aiHasImage !== undefined);
    slot.append(open, gem, flw, aim, paste);

    ['pointerenter', 'click'].forEach((type) => row.addEventListener(type, () => (active = input)));
    const setOpen = (icon, tip, next, engine = stateEngine) => { stateIcon = icon; stateTip = tip; state = next; stateEngine = HUE[engine] ? engine : 'chatgpt'; paint(); };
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
            const engine = list.find((entry) => entry.state !== 'idle')?.engine;
            if (busy) setOpen(ICON_BUSY, t(':engine üretiyor · kalan :n resim · basınca iptal edilir', { engine: engineName(engine), n: left }), 'busy', engine);
            else if (queued.length) {
                const first = Math.min(...queued.map((entry) => entry.n));
                const resumeAt = queued.find((entry) => entry.resumeAt)?.resumeAt;
                setOpen(ICON_WAIT, resumeAt
                    ? t(':engine sırasında (:n resim) · günlük sınır dolu, saat :time\'de kendiliğinden başlar · basınca sıradan çıkar', { engine: engineName(queued[0].engine), n: left, time: resumeAt })
                    : t(':engine sırasında (:n resim, ilki :first.) · basınca sıradan çıkar', { engine: engineName(queued[0].engine), n: left, first }), 'queued', engine);
            } else setOpen(ICON_OPEN, '', 'idle');
        };
        rowJobs.forEach((entry) => {
            states.set(entry.key, { state: 'idle' });
            register(entry.key, {
                busy(engine) { states.set(entry.key, { state: 'busy', engine }); show(); },
                queued(n, resumeAt, engine) { states.set(entry.key, { state: 'queued', n, resumeAt, engine }); show(); },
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
            return { key: entry.key, spec: specOf(fake) };
        };
        Object.entries(buttons).forEach(([engine, button]) => button.addEventListener('click', () => {
            active = input;
            if (state === 'busy' || state === 'queued') return cancelMany(rowJobs.map((entry) => entry.key));
            generateMany(rowJobs.map(asJob), true, engine);
        }));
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
            busy(engine) { setOpen(ICON_BUSY, t(':engine üretiyor… · basınca iptal edilir', { engine: engineName(engine) }), 'busy', engine); },
            queued(n, resumeAt, engine) {
                const name = engineName(engine);
                setOpen(ICON_WAIT, resumeAt
                    ? t(':engine sırasında :n. · günlük sınır dolu, saat :time\'de kendiliğinden başlar · tekrar basınca sıradan çıkar', { engine: name, n, time: resumeAt })
                    : t(':engine sırasında :n. · tekrar basınca sıradan çıkar', { engine: name, n }), 'queued', engine);
            },
            idle() { setOpen(ICON_OPEN, '', 'idle'); },
            failed(message) { setOpen(ICON_FAIL, t('Hata verdi: :m · tekrar basınca yeniden dener', { m: message }), 'failed'); },
            saved(url) { showSaved({ url }); },
        });
    }
    const job = () => ({ key, spec: specOf(input) });
    // "Tümünü yap" düğmesi resmi olmayan satırları buradan toplar
    if (key) quickRows.push({ key, missing: () => !hasImageNow, job });
    Object.entries(buttons).forEach(([engine, button]) => button.addEventListener('click', () => {
        active = input;
        if (!key) return openChatGpt('https://chatgpt.com/?q=' + encodeURIComponent(promptFor(input)) + '&tsauto=1' + jobFor(input), engine);
        generate(job(), engine);
    }));
    paste.addEventListener('click', () => {
        active = input;
        readClipboard();
    });

    // küçültme (image-compress.js) bitince gelen olay: kaydet
    input.addEventListener('change', () => upload());

    async function upload() {
        const file = input.files?.[0];
        if (!file) return;
        paste.disabled = open.disabled = gem.disabled = flw.disabled = aim.disabled = true;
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
            paste.disabled = open.disabled = gem.disabled = flw.disabled = aim.disabled = false;
            pasteIdle();
            toast(error.message || t('Resim kaydedilemedi, tekrar dene.'), true);
        }
    }

    // Kaydedilen resmi satırda göster (elle yapıştırma ya da ChatGPT betiğinin kendiliğinden gönderdiği)
    function showSaved(data) {
            row.querySelectorAll('[data-image-gone]').forEach((element) => element.remove());
            row.querySelectorAll('[data-image-remove]').forEach((element) => { element.hidden = false; });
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
            paste.disabled = open.disabled = gem.disabled = flw.disabled = aim.disabled = false;
            pasteIdle();
            input.value = '';
            paint(true);
            window.liveRefresh?.(); // menüdeki "resmi eksik" sayıları hemen düşsün
    }

}

// Sıradaki iş için kısa tarif bilgisi (sıra tarayıcı hafızasında az yer tutsun); adres açılırken kurulur (setBuilder)
function specOf(input) {
    const { title, context } = subjectFor(input);
    const [w, h] = sizeFor(input);
    return { t: title || 'Travel', ...(context ? { c: context } : {}), s: `${w}x${h}`, ...(input.dataset.aiVariant ? { v: Number(input.dataset.aiVariant) } : {}) };
}
setBuilder((spec, auto) => {
    const fake = { dataset: { aiTitle: spec.t, aiContext: spec.c || '', aiSize: spec.s, autoUrl: auto, ...(spec.v ? { aiVariant: String(spec.v) } : {}) } };
    return 'https://chatgpt.com/?q=' + encodeURIComponent(promptFor(fake)) + '&tsauto=1' + jobFor(fake);
});

// ChatGPT betiğine iş: resmi nereye gönderecek, hangi boyutta (adres içinde base64)
function jobFor(input) {
    if (!input.dataset.autoUrl) return '';
    const [w, h] = sizeFor(input);
    const json = JSON.stringify({ u: input.dataset.autoUrl, w, h, t: subjectFor(input).title });
    return '&tsup=' + encodeURIComponent(btoa(String.fromCharCode(...new TextEncoder().encode(json))));
}

// Sıkıştırılmış toplu liste (aktiviteler): { p: '…/chatgpt-resim/activity/', j: [[id, başlık, tarif bilgisi, [sıralar]]] } → tek tek işler
function unpackJobs(pack) {
    return pack.j.flatMap(([id, title, context, slots]) => (slots?.length ? slots : [null]).map((slot) => ({
        key: pack.p + id + '/durum' + (slot ? '?slot=' + slot : ''),
        title,
        context,
        ...(slot ? { variant: slot } : {}),
    })));
}

// Liste başındaki toplu üretim: iki ayrı sıra. "ChatGPT sırasına ekle" / "Gemini sırasına ekle" (eksik resimleri o sıraya alır)
// ve her sıranın kendi "durdur" düğmesi (sadece o sıra durur).
function allButton(holder) {
    const svg = (paths, size) => `<svg class="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    const PLUS = '<path d="M12 5v14M5 12h14"/>';
    const STOP = '<rect x="6" y="6" width="12" height="12" rx="2" fill="currentColor" stroke="none"/>';
    const tile = holder.dataset.aiAll === 'tile'; // blog, yerler: toplu iş kartı; şehir rehberi: başlık düğmesi
    holder.className = 'contents';

    // Sunucu bütün sayfalardaki resimsizleri verdiyse (blog, yerler) onlar; yoksa bu sayfadaki satırlar
    let serverJobs = null;
    try {
        serverJobs = holder.dataset.aiJobs ? JSON.parse(holder.dataset.aiJobs) : holder.dataset.aiPack ? unpackJobs(JSON.parse(holder.dataset.aiPack)) : null;
    } catch {
        serverJobs = null;
    }
    const saved = new Set(); // bu arada resmi gelenler
    window.addEventListener('ts-cover-saved', (event) => saved.add(event.detail));
    const asInput = (job) => ({ dataset: { aiTitle: job.title, aiContext: job.context, aiSize: holder.dataset.aiSize || '1600x900', autoUrl: job.auto, aiVariant: job.variant } });
    const allMissing = () => serverJobs
        ? serverJobs.filter((job) => !saved.has(job.key)).map((job) => ({ key: job.key, make: () => ({ key: job.key, spec: specOf(asInput(job)) }) }))
        : quickRows.filter((row) => row.missing()).map((row) => ({ key: row.key, make: row.job }));
    // sıraya alınabilecekler: sırada olmayan ve 12 saatte denenmemiş eksikler (tekrar basınca aynıları alınmaz)
    const addable = () => {
        const list = allMissing();
        const keys = new Set(untried(list.map((job) => job.key), !serverJobs)); // tek sayfanın düğmesi (ör. bir şehrin alanları): daha önce denenenler de alınır
        return list.filter((job) => keys.has(job.key));
    };
    // 12 saatte denenmiş (resmi gelmemiş) eksikler: kendiliğinden alınmaz, kartta "yine de ekle" ile alınır
    const retryable = () => {
        const list = allMissing();
        const free = new Set(untried(list.map((job) => job.key), true));
        const fresh = new Set(addable().map((job) => job.key));
        return list.filter((job) => free.has(job.key) && !fresh.has(job.key));
    };

    // İki ayrı sıra, her biri kendi kartında: başlık + durum + kalan sayısı, altta "eksikleri ekle" ve "durdur" düğmeleri.
    // ChatGPT yeşil, Gemini mavi. Bir sıraya eklenen resmi sadece o araç yapar.
    const ENGINE_LIST = ['chatgpt', 'gemini', 'flow', 'aimode'];
    const CHUNK = 100; // kartlarda büyük düğme 100'er ekler: 4 araç (ve 2 profil) aynı anda farklı resimleri yapsın
    const SPIN = '<path d="M21 12a9 9 0 1 1-6.2-8.6"/>';
    const TONE = {
        chatgpt: { icon: 'from-emerald-500 to-emerald-700', ring: 'ring-emerald-200', num: 'text-emerald-600', add: 'bg-emerald-600 hover:bg-emerald-700', soft: 'text-emerald-700 ring-emerald-200 hover:bg-emerald-50' },
        gemini: { icon: 'from-blue-500 to-indigo-600', ring: 'ring-blue-200', num: 'text-blue-600', add: 'bg-blue-600 hover:bg-blue-700', soft: 'text-blue-700 ring-blue-200 hover:bg-blue-50' },
        flow: { icon: 'from-violet-500 to-purple-700', ring: 'ring-violet-200', num: 'text-violet-600', add: 'bg-violet-600 hover:bg-violet-700', soft: 'text-violet-700 ring-violet-200 hover:bg-violet-50' },
        aimode: { icon: 'from-cyan-500 to-cyan-700', ring: 'ring-cyan-200', num: 'text-cyan-600', add: 'bg-cyan-600 hover:bg-cyan-700', soft: 'text-cyan-700 ring-cyan-200 hover:bg-cyan-50' },
    };
    // Bu sayfanın türü (blog, rehber alanı, yer…): düğme yazıları "850 blog resmini ekle" gibi açık olsun
    const TYPE_NAMES = { blog: t('blog'), section: t('rehber'), attraction: t('yer'), activity: t('aktivite'), partner_link: t('partner linki') };
    const pageType = typeOf(serverJobs?.[0]?.key ?? quickRows[0]?.key);
    const typeName = TYPE_NAMES[pageType] ?? t('eksik');

    // bu türden en çok resmi bekleyen öbür sıra (kartta "100'ünü buraya al" ondan alır)
    const biggest = (engine) => ENGINE_LIST.filter((other) => other !== engine)
        .map((other) => [other, countType(other, pageType)]).sort((a, b) => b[1] - a[1])[0]?.[0];
    const cards = Object.fromEntries(ENGINE_LIST.map((engine) => {
        const card = document.createElement('div');
        holder.append(card);
        card.addEventListener('click', (event) => {
            const button = event.target.closest('[data-do]');
            if (!button || button.disabled) return;
            if (button.dataset.do === 'add' || button.dataset.do === 'add-all') {
                // "100 ekle": eksiklerden 100'lük bir blok. Sırada olanlar tekrar alınmaz (öbür araca basınca başka 100 gelir);
                // blok rastgele yerden başlar ki öbür Chrome profili (kendi sırası ayrı) aynı 100'e denk gelmesin
                let list = addable();
                if (button.dataset.do === 'add' && tile && list.length > CHUNK) {
                    const start = Math.floor(Math.random() * Math.ceil(list.length / CHUNK)) * CHUNK;
                    list = list.slice(start, start + CHUNK);
                }
                const jobs = list.map((job) => job.make());
                if (jobs.length) generateMany(jobs, !serverJobs, engine);
            } else if (button.dataset.do === 'again') {
                const jobs = retryable().map((job) => job.make());
                if (jobs.length) generateMany(jobs, true, engine);
            } else if (button.dataset.do === 'retry') {
                unpause(engine);
                toast(t(':engine şimdi deneniyor. Sınır gerçekten doluysa 1 saat sonra yeniden dener.', { engine: engineName(engine) }));
            } else if (button.dataset.do === 'take') {
                // kartta 100'er ve sadece en kalabalık sıradan: her araca ayrı 100 düşer, birbirinden geri almazlar
                const moved = tile ? moveType(pageType, engine, CHUNK, biggest(engine)) : moveType(pageType, engine);
                toast(t(':n :type resmi :engine sırasına alındı.', { n: moved, type: typeName, engine: engineName(engine) }));
            } else stopAll(engine);
            render();
        });
        return [engine, card];
    }));

    const esc = (text) => String(text ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

    const drawCard = (engine, more, again = 0) => {
        const card = cards[engine];
        const c = TONE[engine];
        const name = engineName(engine);
        const left = queueSize(engine);
        const info = lane(engine);
        const status = info.stale && !info.running ? t('Betik güncellendi: bu sayfayı yenile (F5), sonra başlar')
            : info.running ? t('Şimdi: :title', { title: info.running })
            : info.pausedUntil ? t('Sınır dedi · saat :time\'de tekrar dener', { time: info.pausedUntil })
            : left ? t('Sıradakini açıyor…') : t('Boş · eksikleri ekleyince başlar');
        const chunk = tile ? Math.min(more, CHUNK) : more;
        const addLabel = more ? t(':n :type resmini ekle', { n: chunk, type: typeName }) : t('Eklenecek :type resmi yok', { type: typeName });
        const allBtn = tile && more > CHUNK ? `<button type="button" data-do="add-all" data-tip="${esc(t('Resmi olmayan :n :type resminin hepsi :engine sırasına eklenir.', { n: more, type: typeName, engine: name }))}" class="inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold ring-1 transition ${c.soft}"><span>${esc(t('Hepsi (:n)', { n: more.toLocaleString('tr-TR') }))}</span></button>` : '';
        const addTip = more ? t('Resmi olmayan :n :type, :engine sırasına eklenir. Onları sadece :engine yapar; öbür sıralara dokunulmaz.', { n: chunk, type: typeName, engine: name }) + (tile && more > CHUNK ? ' ' + t('Öbür araçların kartından da 100 eklersen onlar sonraki 100\'ü yapar, aynı resim iki kez yapılmaz.') : '') + (engine === 'flow' ? ' ' + t('Flow\'da her resim için Enter\'a sen basarsın.') : '') : t('Resmi olmayan :type kalmadı ya da hepsi zaten bir sırada.', { type: typeName });
        // bu türden kaçı bu sırada, kaçı öbür sıralarda (ör. blog sayfasında: "Öbür sıralardaki 300 blogu buraya al")
        const others = ENGINE_LIST.filter((other) => other !== engine);
        const mineOfType = pageType ? countType(engine, pageType) : 0;
        const otherOfType = pageType ? others.reduce((sum, other) => sum + countType(other, pageType), 0) : 0;
        const typeLine = pageType && left ? t('Sıradaki :all resmin :n tanesi :type', { all: left, n: mineOfType, type: typeName }) : '';
        const source = tile && pageType ? biggest(engine) : null;
        const takeLabel = tile
            ? t(':other sırasındaki :n :type resmini buraya al', { other: engineName(source), n: Math.min(countType(source, pageType), CHUNK), type: typeName })
            : t(':other sırasındaki :n :type resmini buraya al', { other: others.filter((other) => countType(other, pageType)).map(engineName).join(' + '), n: otherOfType, type: typeName });
        const againBtn = again ? `<button type="button" data-do="again" data-tip="${esc(t('Bunlar son 12 saatte denendi ama resim gelmedi; tekrar denemesin diye kendiliğinden alınmıyor. Basarsan :engine sırasına yine eklenir.', { engine: name }))}" class="inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold ring-1 transition ${c.soft}">${svg('<path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5"/>', 'size-3.5')}<span>${esc(t('Denenmiş :n :type resmini yine de ekle', { n: again, type: typeName }))}</span></button>` : '';
        const key = [left, status, more, again, info.running ? 1 : 0, info.pausedUntil, mineOfType, otherOfType, takeLabel].join('|');
        if (card.dataset.key === key) return;
        card.dataset.key = key;
        const busy = !!info.running;
        if (tile) {
            card.className = `flex h-full flex-col justify-between gap-3 rounded-2xl bg-white p-3 shadow-sm ring-1 ${left ? c.ring : 'ring-slate-200/70'}`;
            card.innerHTML = '<div class="flex items-center gap-3">'
                + `<span class="grid size-11 shrink-0 place-items-center rounded-xl bg-gradient-to-br text-white shadow-sm ${c.icon}">${busy ? svg(SPIN, 'size-5 animate-spin') : logoSvg(engine, 'size-5')}</span>`
                + `<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900">${esc(t(':engine sırası', { engine: name }))}</span><span class="block truncate text-xs ${info.pausedUntil ? 'text-orange-700' : 'text-slate-500'}" title="${esc(status)}">${esc(status)}</span></span>`
                + `<span class="shrink-0 text-right"><b class="block text-2xl font-bold leading-none tabular-nums ${left ? c.num : 'text-slate-300'}">${left}</b><span class="text-[10px] text-slate-400">${esc(t('sırada'))}</span></span>`
                + '</div>'
                + (typeLine ? `<p class="-mt-1 text-[11px] text-slate-500">${esc(typeLine)}</p>` : '')
                + '<div class="flex gap-2">'
                + `<button type="button" data-do="add" ${more ? '' : 'disabled'} data-tip="${esc(addTip)}" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-white shadow-sm transition disabled:cursor-default disabled:bg-slate-100 disabled:text-slate-400 disabled:shadow-none ${c.add}">${svg(PLUS, 'size-3.5')}<span>${esc(addLabel)}</span></button>`
                + allBtn
                + (info.pausedUntil ? `<button type="button" data-do="retry" data-tip="${esc(info.pauseText ? t(':engine şunu demişti: :text', { engine: name, text: info.pauseText }) : t('Beklemeden hemen dene'))}" class="inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-orange-800 ring-1 ring-orange-200 transition hover:bg-orange-50"><span>${esc(t('Şimdi dene'))}</span></button>` : '')
                + (left ? `<button type="button" data-do="stop" data-tip="${esc(t('Sadece :engine sırası durur; öbür sıra devam eder', { engine: name }))}" class="inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-rose-700 ring-1 ring-rose-200 transition hover:bg-rose-50">${svg(STOP, 'size-3')}<span>${esc(t('Durdur'))}</span></button>` : '')
                + '</div>'
                + againBtn
                + (otherOfType ? `<button type="button" data-do="take" data-tip="${esc((tile ? t('Öbür sıranın sonundaki 100 :type resmi bu sıraya geçer; o sıra baştan devam eder. Her araçta basarsan her biri ayrı 100 alır.', { type: typeName }) : t('Öbür sırada bekleyen :type resimleri bu sıraya geçer (o an üretilen biter)', { type: typeName })))}" class="inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold ring-1 transition ${c.soft}">${svg('<path d="M7 7h11l-3-3M17 17H6l3 3"/>', 'size-3.5')}<span>${esc(takeLabel)}</span></button>` : '');
        } else {
            // başlık (şehir rehberi): yan yana küçük grup — "ChatGPT sırası [12] · + ekle · ■ durdur"
            card.className = `inline-flex items-center gap-1 rounded-xl bg-white p-1 pl-3 ring-1 ${left ? c.ring : 'ring-slate-200'}`;
            card.innerHTML = `<span class="inline-flex items-center gap-1.5 text-sm font-semibold ${c.num}">${busy ? svg(SPIN, 'size-4 animate-spin') : logoSvg(engine, 'size-4')}${esc(name)}</span>`
                + (left ? `<span class="ml-1 rounded-full bg-slate-100 px-1.5 text-xs font-semibold tabular-nums text-slate-600" data-tip="${esc(status)}">${esc(t(':n sırada', { n: left }))}</span>` : '')
                + `<button type="button" data-do="add" ${more ? '' : 'disabled'} data-tip="${esc(addTip)}" class="ml-1 inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-white transition disabled:cursor-default disabled:bg-slate-100 disabled:text-slate-400 ${c.add}">${svg(PLUS, 'size-3.5')}${esc(more ? t(':n eksiği ekle', { n: more }) : t('Eksik yok'))}</button>`
                + (again ? `<button type="button" data-do="again" class="ml-1 inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold ring-1 transition ${c.soft}">${esc(t('Denenmiş :n tanesini yine de ekle', { n: again }))}</button>` : '')
                + (otherOfType ? `<button type="button" data-do="take" data-tip="${esc(takeLabel)}" class="ml-1 inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold ring-1 transition ${c.soft}">${svg('<path d="M7 7h11l-3-3M17 17H6l3 3"/>', 'size-3.5')}${esc(t(':n tanesini buraya al', { n: otherOfType }))}</button>` : '')
                + (left ? `<button type="button" data-do="stop" data-tip="${esc(t('Sadece :engine sırası durur', { engine: name }))}" class="grid size-8 place-items-center rounded-lg text-rose-600 transition hover:bg-rose-50">${svg(STOP, 'size-3')}</button>` : '');
        }
    };

    const render = () => {
        const more = addable().length;
        const again = retryable().length;
        ENGINE_LIST.forEach((engine) => drawCard(engine, more, again));
    };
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
            ${logoSvg('chatgpt', 'size-4')}
            <span></span>
        </button>
        <button type="button" data-ai-gemini class="${size} inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">
            ${logoSvg('gemini', 'size-4')}
            <span></span>
        </button>
        <button type="button" data-ai-flow class="${size} inline-flex items-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700">
            ${logoSvg('flow', 'size-4')}
            <span></span>
        </button>
        <button type="button" data-ai-aimode class="${size} inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-cyan-700">
            ${logoSvg('aimode', 'size-4')}
            <span></span>
        </button>
        <button type="button" data-ai-paste class="${size} inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-600">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="3" width="8" height="4" rx="1" /><path d="M16 5h2a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2" /></svg>
            <span></span>
        </button>`;
    const open = buttons.content.querySelector('[data-ai-open]');
    const paste = buttons.content.querySelector('[data-ai-paste]');
    const gem = buttons.content.querySelector('[data-ai-gemini]');
    const flw = buttons.content.querySelector('[data-ai-flow]');
    const aim = buttons.content.querySelector('[data-ai-aimode]');
    paste.querySelector('span').textContent = t('Kopyaladığın resmi yapıştır');
    paste.title = t('ChatGPT\'de / Gemini\'de resmi kopyala, burada Ctrl+V (Mac: Cmd+V) yap.');

    const hint = document.createElement('p');
    hint.className = 'text-xs text-slate-500';
    hint.textContent = t('ChatGPT\'de / Gemini\'de resmi kopyala, burada Ctrl+V (Mac: Cmd+V) yap.');

    // Kart düğmeler (data-ai-tiles satırı, ör. şehir banner penceresi): üçü aynı boyda, ikon üstte, kısa yazı
    const tiles = row?.dataset.aiTiles !== undefined;
    const label2 = (engine) => (tiles ? t(':engine ile üret', { engine: engineName(engine) }) : t(':engine ile resim üret', { engine: engineName(engine) }));
    if (!tiles) {
        open.querySelector('span').textContent = label2('chatgpt');
        gem.querySelector('span').textContent = label2('gemini');
        flw.querySelector('span').textContent = label2('flow');
        aim.querySelector('span').textContent = label2('aimode');
    }
    if (tiles) {
        const tile = (button, tone, label) => {
            const icon = button.querySelector('svg');
            icon.setAttribute('class', 'size-4');
            button.className = TILE;
            button.innerHTML = `<i class="grid size-9 place-items-center rounded-xl text-white shadow-sm ${tone}"></i><span></span>`;
            button.querySelector('i').append(icon);
            button.querySelector('span').textContent = label;
        };
        tile(open, 'bg-gradient-to-br from-emerald-500 to-emerald-700', label2('chatgpt'));
        tile(gem, 'bg-gradient-to-br from-blue-500 to-indigo-600', label2('gemini'));
        tile(flw, 'bg-gradient-to-br from-violet-500 to-purple-700', label2('flow'));
        tile(aim, 'bg-gradient-to-br from-cyan-500 to-cyan-700', label2('aimode'));
        tile(paste, 'bg-gradient-to-br from-amber-400 to-orange-500', t('Yapıştır'));
        hint.className = 'mt-2 text-[11px] text-slate-400';
    }

    if (slot) {
        slot.className = 'grid gap-2';
        slot.append(open, gem, flw, aim, paste, hint);
    } else if (tiles) {
        label.after(open, gem, flw, aim, paste);
        row.after(hint);
    } else if (row && row.classList.contains('flex')) {
        label.after(open, gem, flw, aim, paste); // Resim seç · ChatGPT · Gemini · Flow · AI Mode ile üret · Yapıştır (Kaldır en sonda kalır)
        row.after(hint);
    } else {
        const wrap = document.createElement('div');
        wrap.className = 'flex flex-wrap items-center gap-2';
        wrap.append(open, gem, flw, aim, paste);
        (label ?? input).after(wrap);
        wrap.after(hint);
    }
    const block = open.parentElement;

    // Hangi alana yapıştırılacak: en son düğmesine basılan / üstüne gelinen / tıklanan alan
    const area = input.closest('[data-image-upload], [data-cover], [data-banner-box]') ?? block.parentElement?.parentElement;
    ['pointerenter', 'click'].forEach((type) => area?.addEventListener(type, () => (active = input)));

    [['chatgpt', open], ['gemini', gem], ['flow', flw], ['aimode', aim]].forEach(([engine, button]) => button.addEventListener('click', () => {
        active = input;
        const prompt = promptFor(input);
        navigator.clipboard?.writeText(prompt).catch(() => {}); // açılmazsa elle yapıştırılabilsin
        openChatGpt('https://chatgpt.com/?q=' + encodeURIComponent(prompt) + '&tsauto=1', engine);
        toast(t(':engine açıldı. Beğendiğin resmi kopyala, bu sayfaya dönüp Ctrl+V yap.', { engine: engineName(engine) }));
    }));

    paste.addEventListener('click', () => {
        active = input;
        readClipboard();
    });
});

const inEditor = (element) => element?.closest?.('[contenteditable="true"], [data-rich-editor]');
const typing = (element) => inEditor(element) || element?.matches?.('input:not([type="file"]):not([type="checkbox"]):not([type="radio"]):not([type="range"]), textarea, select');

if (inputs.length || lazy) {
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

if (owner) document.querySelectorAll('[data-ai-all]').forEach(allButton);
else document.querySelectorAll('[data-ai-all]').forEach((holder) => holder.remove());
