// ChatGPT resim sırası: resimler tek tek yapılır (aynı anda birden çok açınca ChatGPT hata veriyor), sonrakiler sıraya girer.
// Sıra tarayıcının kalıcı hafızasında (localStorage) durur: sayfa değişse / yenilense de sürer, her panel sayfası
// sırayı yürütür. Biri bitince (resim panele gelince ya da 6 dk dolunca) sıradaki kendiliğinden açılır.
// Birden çok panel sekmesi açıksa yalnızca biri (lider) ChatGPT açar, diğerleri sadece düğmeleri gösterir.
import { t } from './i18n';
import { toast } from './toast';
import { engineName, engines, onModeChange, urlFor } from './image-engine';

// Her araç (ChatGPT, Gemini) kendi içinde sırayla: biri bitmeden o araçta diğeri açılmaz (yoksa hata veriyor).
// İkisi birden seçiliyse aynı anda 2 resim yapılır: biri ChatGPT'de, biri Gemini'de.
const SLOT_MS = 6 * 60 * 1000;
const LIMIT = /sınır|limit|too many|çok fazla/i; // günlük sınır yazısını tanımak için
const DAILY = /günlük|daily|saat sonra|hours?\b|yenilenecek|resets?\b|bugün|today|yarın|tomorrow/i; // günlük sınır: saatlerce açılmaz, sıra durur
const STORE = 'ts-chatgpt-queue';
const LEADER = 'ts-chatgpt-leader';
const me = Math.random().toString(36).slice(2);
const rows = new Map(); // durum adresi → satırın düğme işlevleri { busy, queued(n), idle, failed(msg), saved(url) }

const load = () => {
    try {
        const queue = JSON.parse(localStorage.getItem(STORE));
        if (queue?.running && queue?.waiting) {
            const out = { tried: {}, paused: {}, done: {}, ...queue, failed: {} }; // kırmızı (hata) durumu artık yok
            if (out.pausedUntil) out.paused.chatgpt = Math.max(out.paused.chatgpt || 0, out.pausedUntil); // eski tek sınır: ChatGPT'nindi
            delete out.pausedUntil;
            out.running.forEach((entry) => { entry.engine = entry.engine || 'chatgpt'; });
            const today = new Date().toDateString();
            if (out.done.day !== today) out.done = { day: today }; // "bugün kaydedilen" sayıları her gün sıfırlanır
            return out;
        }
    } catch {
        // bozuksa sıfırla
    }
    return { running: [], waiting: [], failed: {}, paused: {}, done: { day: new Date().toDateString() }, tried: {} };
};

// "6 saat 35 dakika sonra" → bekleme süresi (+2 dk pay); okunamazsa 1 saat
function waitFrom(text) {
    const hours = /(\d+)\s*(saat|hours?|hrs?)\b/i.exec(text);
    const minutes = /(\d+)\s*(dakika|dk|minutes?|mins?)\b/i.exec(text);
    const ms = ((hours ? +hours[1] : 0) * 60 + (minutes ? +minutes[1] : 0)) * 60 * 1000;
    return ms > 0 ? ms + 2 * 60 * 1000 : 60 * 60 * 1000;
}

const clock = (ms) => new Date(ms).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
const pausedFor = (queue, engine) => (queue.paused[engine] || 0) > Date.now();
// Sıra tamamen durdu mu (seçili araçların hepsi günlük sınırda): saat kaçta devam eder, değilse 0
const resumeAt = (queue) => {
    const list = engines();
    return list.every((engine) => pausedFor(queue, engine)) ? Math.min(...list.map((engine) => queue.paused[engine])) : 0;
};
const paused = (queue) => resumeAt(queue) > 0;

const paint = (queue = load()) => rows.forEach((row, key) => {
    const index = queue.waiting.findIndex((entry) => entry.key === key);
    if (queue.running.some((entry) => entry.key === key)) row.busy();
    else if (index !== -1) row.queued(index + 1, paused(queue) ? clock(resumeAt(queue)) : null);
    else if (queue.failed[key]) row.failed(queue.failed[key]);
    else row.idle();
});

const save = (queue) => {
    localStorage.setItem(STORE, JSON.stringify(queue));
    paint(queue);
};

// ChatGPT'yi / Gemini'yi aç: Tampermonkey betiği kuruluysa arka sekmede (panel önde kalır), değilse yeni sekmede.
// Gemini'yi arka sekmede açmayı betik 5.0'dan beri bilir.
export function openChatGpt(url, engine = engines()[0]) {
    url = urlFor(url, engine);
    const helper = document.documentElement.dataset.tsHelper;
    if (helper && (engine !== 'gemini' || parseFloat(helper) >= 5)) {
        document.dispatchEvent(new CustomEvent('tripspoiler-open', { detail: url }));
        return;
    }
    window.open(url, '_blank', 'noopener');
}

// Satırın durumu: { url, errorAt, error } (betik ChatGPT hatasını bildirince errorAt değişir)
async function statusOf(url) {
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) return null;
        const data = await response.json();
        const aliveAt = data.alive_ago == null ? null : Date.now() - data.alive_ago * 1000;
        return { url: data.url ?? '', errorAt: data.error_at ?? null, error: data.error ?? '', aliveAt, closed: !!data.closed };
    } catch {
        return null;
    }
}

function isLeader() {
    let leader = null;
    try {
        leader = JSON.parse(localStorage.getItem(LEADER));
    } catch {
        // yok say
    }
    if (!leader || leader.id === me || Date.now() - leader.at > 8000) {
        localStorage.setItem(LEADER, JSON.stringify({ id: me, at: Date.now() }));
        return true;
    }
    return false;
}

let pumping = false;
async function pump() {
    if (pumping || !isLeader()) return;
    pumping = true;
    try {
        const queue = load();
        // biten ya da takılanlar: yer boşalsın
        for (const entry of [...queue.running]) {
            const status = await statusOf(entry.statusUrl);
            const done = status !== null && entry.baseline !== undefined && status.url !== entry.baseline && status.url !== '';
            const failed = !done && status?.errorAt && status.errorAt !== entry.baselineError;
            const late = Date.now() - entry.startedAt > SLOT_MS;
            // ChatGPT sekmesi kapandı: betik kapanırken haber verir; veremezse "buradayım" sesi 40 sn kesilince anlaşılır.
            // Hiç ses gelmediyse (sekme açılmadı / betik eski) 90 sn sonra vazgeçilir.
            const heard = status?.aliveAt && status.aliveAt > entry.startedAt - 3000;
            const gone = !done && !failed && status !== null && (heard
                ? status.closed || Date.now() - status.aliveAt > 40 * 1000
                : Date.now() - entry.startedAt > 90 * 1000);
            if (done || failed || late || gone) {
                queue.running = queue.running.filter((other) => other.key !== entry.key);
                if (done) {
                    queue.done[entry.engine] = (queue.done[entry.engine] || 0) + 1;
                    delete queue.failed[entry.key];
                    delete queue.tried[entry.key]; // başarılı: resim sonradan silinirse toplu üretim yeniden alabilsin
                    rows.get(entry.key)?.saved(status.url);
                    window.dispatchEvent(new CustomEvent('ts-cover-saved', { detail: entry.key }));
                    toast(t(':engine\'deki resim kaydedildi.', { engine: engineName(entry.engine) }));
                } else {
                    // Olmadı: kırmızı yok, yeniden deneme yok; satır "üretilmemiş" hâline döner (istersen yeniden basarsın)
                    const engine = engineName(entry.engine);
                    if (failed && LIMIT.test(status.error || '') && DAILY.test(status.error || '')) {
                        // Günlük sınır: bu araçta sıradakiler boşuna açılmasın, söylenen saate kadar beklesin (diğer araç devam eder)
                        const wasPaused = pausedFor(queue, entry.engine);
                        queue.paused[entry.engine] = Math.max(queue.paused[entry.engine] || 0, Date.now() + waitFrom(status.error));
                        if (!wasPaused) toast(t(':engine\'nin günlük resim sınırı doldu. Bu resim yapılamadı; :engine saat :time\'de kendiliğinden devam eder.', { engine, time: clock(queue.paused[entry.engine]) }), true);
                    } else if (gone) {
                        toast(t(':engine sekmesi kapandı, sıradakine geçiliyor.', { engine }));
                    } else {
                        toast(t(':engine bu resmi yapamadı, sıradakine geçiliyor.', { engine }));
                    }
                }
            }
        }
        // boş olan her araca sıradakini ver (sınırda olan araç atlanır; bekleme süresi dolmamış işler atlanır)
        for (const engine of engines()) {
            if (pausedFor(queue, engine) || queue.running.some((entry) => entry.engine === engine)) continue;
            const next = queue.waiting.findIndex((entry) => !entry.notBefore || entry.notBefore <= Date.now());
            if (next === -1) break;
            const [entry] = queue.waiting.splice(next, 1);
            const baseline = await statusOf(entry.statusUrl);
            queue.running.push({ key: entry.key, url: entry.url, statusUrl: entry.statusUrl, engine, retries: entry.retries || 0, baseline: baseline?.url ?? '', baselineError: baseline?.errorAt ?? null, startedAt: Date.now() });
            queue.tried[entry.key] = Date.now(); // "Eksik resimleri üret" bunu bir daha almasın
            save(queue); // önce kaydet: başka sekme aynısını açmasın
            openChatGpt(entry.url, engine);
        }
        save(queue);
    } finally {
        pumping = false;
    }
}

/** Satır düğmesine basıldı: sıraya ekle; sıradaysa çıkar; üretiliyorsa iptal et */
export function generate(entry) {
    const queue = load();
    // Üretiliyor (mavi): basınca iptal edilir, ChatGPT yeniden açılmaz; satır üretilmemiş hâline döner
    if (queue.running.some((other) => other.key === entry.key)) {
        queue.running = queue.running.filter((other) => other.key !== entry.key);
        save(queue);
        pump(); // sıradaki açılsın
        return toast(t('İptal edildi. (Açık kalan ChatGPT / Gemini sekmesini kapatabilirsin.)'));
    }
    const index = queue.waiting.findIndex((other) => other.key === entry.key);
    if (index !== -1) {
        queue.waiting.splice(index, 1);
        save(queue);
        return toast(t('Sıradan çıkarıldı.'));
    }
    delete queue.failed[entry.key]; // kırmızıydı: yeniden dene
    queue.waiting.push(entry);
    save(queue);
    const free = engines().filter((engine) => !pausedFor(queue, engine) && !queue.running.some((other) => other.engine === engine));
    if (paused(queue)) {
        toast(t('Sıraya alındı. Günlük resim sınırı dolu; saat :time\'de kendiliğinden başlar.', { time: clock(resumeAt(queue)) }));
    } else if (!free.length || queue.waiting.length > free.length) {
        toast(t('Sıraya alındı (:n. sırada). Resimler tek tek yapılır; öncekiler bitince bu kendiliğinden açılır.', { n: queue.waiting.length }));
    } else {
        toast(document.documentElement.dataset.tsHelper
            ? t(':engine arka sekmede açıldı. Resim bitince buraya kendiliğinden gelir.', { engine: engineName(free[0]) })
            : t(':engine açıldı. Resim bitince buraya kendiliğinden gelir (betik güncelse); gelmezse kopyalayıp "Kopyaladığın resmi kaydet"e bas.', { engine: engineName(free[0]) }));
    }
    pump();
}

/** "Tümünü yap": verilenlerin hepsini sıranın sonuna ekle (zaten sırada/üretilmekte olanlar atlanır).
 *  force: satırdan elle basıldı (aktivite galerisi), yakında denenmiş olsa da alınır */
export function generateMany(entries, force = false) {
    const queue = load();
    // 12 saat içinde denenmiş olanlar (yapılamayanlar dahil) toplu üretimde bir daha alınmaz; tek tek satırdan basılabilir
    const DAY = 12 * 3600 * 1000;
    Object.keys(queue.tried).forEach((key) => { if (Date.now() - queue.tried[key] > DAY) delete queue.tried[key]; });
    const taken = new Set([...queue.running, ...queue.waiting].map((entry) => entry.key));
    const fresh = entries.filter((entry) => !taken.has(entry.key) && (force || !queue.tried[entry.key]));
    const skipped = entries.length - fresh.length;
    if (!fresh.length) {
        save(queue);
        return toast(t('Yeni alınacak resim yok: hepsi ya sırada ya da daha önce denendi. Tek tek denemek için satırdaki düğmeye bas.'));
    }
    queue.waiting.push(...fresh);
    save(queue);
    const note = skipped ? ' ' + t('(:n tanesi daha önce denendiği için alınmadı.)', { n: skipped }) : '';
    toast((paused(queue)
        ? t(':n resim sıraya alındı. Günlük sınır dolu; saat :time\'de kendiliğinden başlar.', { n: fresh.length, time: clock(resumeAt(queue)) })
        : t(':n resim sıraya alındı, tek tek yapılacak. Panelin bir sekmesi açık kalsın.', { n: fresh.length })) + note);
    pump();
}

/** Toplu üretimde alınabilecekler: sırada olmayan ve 12 saatte denenmemiş olanlar */
export function untried(keys, force = false) {
    const queue = load();
    const taken = new Set([...queue.running, ...queue.waiting].map((entry) => entry.key));
    return keys.filter((key) => !taken.has(key) && (force || !(queue.tried[key] && Date.now() - queue.tried[key] < 12 * 3600 * 1000)));
}

/** Sırada ve üretilmekte olan resim sayısı (bütün panel sayfaları için) */
export const queueSize = () => {
    const queue = load();
    return queue.running.length + queue.waiting.length;
};

/** Bir satırın bütün işleri (aktivite galerisi): sıradakiler çıkar, üretilen iptal olur */
export function cancelMany(keys) {
    const queue = load();
    const set = new Set(keys);
    const had = queue.running.some((entry) => set.has(entry.key));
    queue.running = queue.running.filter((entry) => !set.has(entry.key));
    queue.waiting = queue.waiting.filter((entry) => !set.has(entry.key));
    save(queue);
    pump();
    toast(had ? t('İptal edildi. (Açık kalan ChatGPT / Gemini sekmesini kapatabilirsin.)') : t('Sıradan çıkarıldı.'));
}

/** "Durdur": sıradakiler ve üretilenler bırakılır, yeni ChatGPT açılmaz */
export function stopAll() {
    const queue = load();
    queue.running = [];
    queue.waiting = [];
    save(queue);
    toast(t('Durduruldu. Açık kalan ChatGPT / Gemini sekmesini kapatabilirsin.'));
}

// İşin başlığı (betiğe giden tsup içinde)
function titleOf(entry) {
    try {
        const tsup = new URL(entry.url).searchParams.get('tsup');
        return JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(tsup), (c) => c.charCodeAt(0)))).t || '';
    } catch {
        return '';
    }
}

/** Bir aracın sırası (ChatGPT sırası / Gemini sırası kartı): şu an ne yapıyor, sınırda mı, bugün kaç resim kaydetti */
export function lane(engine) {
    const queue = load();
    const running = queue.running.find((entry) => entry.engine === engine);
    return {
        on: engines().includes(engine),
        running: running ? (titleOf(running) || t('bir resim')) : null,
        pausedUntil: pausedFor(queue, engine) ? clock(queue.paused[engine]) : null,
        done: queue.done[engine] || 0,
        waiting: queue.waiting.length,
    };
}

/** Bir aracın sınır beklemesini kaldır (kullanıcı "devam etsin" derse) */
export function unpause(engine) {
    const queue = load();
    delete queue.paused[engine];
    save(queue);
    pump();
}

/** Satırı tanıt: düğmesi sıradaki durumuna göre boyansın */
export function register(key, row) {
    rows.set(key, row);
    paint();
}

window.addEventListener('storage', (event) => { if (event.key === STORE) paint(); });
// araç değişince: kapatılan aracın üretmekte olduğu iş bitene kadar sürer, açılan araç hemen sıradakini alır
onModeChange(() => { paint(); pump(); });
window.addEventListener('focus', () => pump());
window.addEventListener('pagehide', () => {
    try {
        if (JSON.parse(localStorage.getItem(LEADER))?.id === me) localStorage.removeItem(LEADER);
    } catch {
        // yok say
    }
});
setInterval(pump, 4000);
if (load().running.length || load().waiting.length) pump();

/** Resim üretim merkezi: üretilenler ve sıradakiler (başlıklarıyla) */
export function snapshot() {
    const queue = load();
    return {
        running: queue.running.map((entry) => ({ key: entry.key, engine: entry.engine || 'chatgpt', title: titleOf(entry), startedAt: entry.startedAt })),
        waiting: queue.waiting.map((entry) => ({ key: entry.key, title: titleOf(entry) })),
        resumeAt: paused(queue) ? clock(resumeAt(queue)) : null,
    };
}

/** Sıradaki bir resmi en öne al */
export function moveToFront(key) {
    const queue = load();
    const index = queue.waiting.findIndex((entry) => entry.key === key);
    if (index <= 0) return;
    const [entry] = queue.waiting.splice(index, 1);
    queue.waiting.unshift(entry);
    save(queue);
}
