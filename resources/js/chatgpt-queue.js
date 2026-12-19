// ChatGPT resim sırası: resimler tek tek yapılır (aynı anda birden çok açınca ChatGPT hata veriyor), sonrakiler sıraya girer.
// Sıra tarayıcının kalıcı hafızasında (localStorage) durur: sayfa değişse / yenilense de sürer, her panel sayfası
// sırayı yürütür. Biri bitince (resim panele gelince ya da 6 dk dolunca) sıradaki kendiliğinden açılır.
// Birden çok panel sekmesi açıksa yalnızca biri (lider) ChatGPT açar, diğerleri sadece düğmeleri gösterir.
import { t } from './i18n';
import { toast } from './toast';

const MAX_RUNNING = 1; // sırayla: biri bitmeden diğeri açılmaz (yoksa ChatGPT hata veriyor)
const SLOT_MS = 6 * 60 * 1000;
const LIMIT = /sınır|limit|too many|çok fazla/i; // günlük sınır yazısını tanımak için
const DAILY = /günlük|daily|saat sonra|hours?\b|yenilenecek|resets?\b/i; // günlük sınır: saatlerce açılmaz, sıra durur
const STORE = 'ts-chatgpt-queue';
const LEADER = 'ts-chatgpt-leader';
const me = Math.random().toString(36).slice(2);
const rows = new Map(); // durum adresi → satırın düğme işlevleri { busy, queued(n), idle, failed(msg), saved(url) }

const load = () => {
    try {
        const queue = JSON.parse(localStorage.getItem(STORE));
        if (queue?.running && queue?.waiting) return { pausedUntil: 0, tried: {}, ...queue, failed: {} }; // kırmızı (hata) durumu artık yok
    } catch {
        // bozuksa sıfırla
    }
    return { running: [], waiting: [], failed: {}, pausedUntil: 0, tried: {} };
};

// "6 saat 35 dakika sonra" → bekleme süresi (+2 dk pay); okunamazsa 1 saat
function waitFrom(text) {
    const hours = /(\d+)\s*(saat|hours?|hrs?)\b/i.exec(text);
    const minutes = /(\d+)\s*(dakika|dk|minutes?|mins?)\b/i.exec(text);
    const ms = ((hours ? +hours[1] : 0) * 60 + (minutes ? +minutes[1] : 0)) * 60 * 1000;
    return ms > 0 ? ms + 2 * 60 * 1000 : 60 * 60 * 1000;
}

const clock = (ms) => new Date(ms).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
const paused = (queue) => queue.pausedUntil > Date.now();

const paint = (queue = load()) => rows.forEach((row, key) => {
    const index = queue.waiting.findIndex((entry) => entry.key === key);
    if (queue.running.some((entry) => entry.key === key)) row.busy();
    else if (index !== -1) row.queued(index + 1, paused(queue) ? clock(queue.pausedUntil) : null);
    else if (queue.failed[key]) row.failed(queue.failed[key]);
    else row.idle();
});

const save = (queue) => {
    localStorage.setItem(STORE, JSON.stringify(queue));
    paint(queue);
};

// ChatGPT'yi aç: Tampermonkey betiği (3.5+) kuruluysa arka sekmede (panel önde kalır), değilse yeni sekmede
export function openChatGpt(url) {
    if (document.documentElement.dataset.tsHelper) {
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
                    delete queue.failed[entry.key];
                    delete queue.tried[entry.key]; // başarılı: resim sonradan silinirse toplu üretim yeniden alabilsin
                    rows.get(entry.key)?.saved(status.url);
                    window.dispatchEvent(new CustomEvent('ts-cover-saved', { detail: entry.key }));
                    toast(t('ChatGPT\'deki resim kaydedildi.'));
                } else {
                    // Olmadı: kırmızı yok, yeniden deneme yok; satır "üretilmemiş" hâline döner (istersen yeniden basarsın)
                    if (failed && LIMIT.test(status.error || '') && DAILY.test(status.error || '')) {
                        // ChatGPT günlük sınırı: sıradakiler boşuna açılmasın, ChatGPT'nin söylediği saate kadar beklesin
                        const wasPaused = paused(queue);
                        queue.pausedUntil = Math.max(queue.pausedUntil || 0, Date.now() + waitFrom(status.error));
                        if (!wasPaused) toast(t('ChatGPT\'nin günlük resim sınırı doldu. Bu resim yapılamadı; sıradakiler saat :time\'de kendiliğinden başlar.', { time: clock(queue.pausedUntil) }), true);
                    } else if (gone) {
                        toast(t('ChatGPT sekmesi kapandı, sıradakine geçiliyor.'));
                    } else {
                        toast(t('ChatGPT bu resmi yapamadı, sıradakine geçiliyor.'));
                    }
                }
            }
        }
        // boş yer kadar sıradakini aç (bekleme süresi dolmamış olanlar atlanır)
        let next;
        while (!paused(queue) && queue.running.length < MAX_RUNNING && (next = queue.waiting.findIndex((entry) => !entry.notBefore || entry.notBefore <= Date.now())) !== -1) {
            const [entry] = queue.waiting.splice(next, 1);
            const baseline = await statusOf(entry.statusUrl);
            queue.running.push({ key: entry.key, url: entry.url, statusUrl: entry.statusUrl, retries: entry.retries || 0, baseline: baseline?.url ?? '', baselineError: baseline?.errorAt ?? null, startedAt: Date.now() });
            queue.tried[entry.key] = Date.now(); // "Eksik resimleri üret" bunu bir daha almasın
            save(queue); // önce kaydet: başka sekme aynısını açmasın
            openChatGpt(entry.url);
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
        return toast(t('İptal edildi. (ChatGPT sekmesi açıksa kapatabilirsin.)'));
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
    if (paused(queue)) {
        toast(t('Sıraya alındı. ChatGPT\'nin günlük resim sınırı dolu; saat :time\'de kendiliğinden başlar.', { time: clock(queue.pausedUntil) }));
    } else if (queue.running.length >= MAX_RUNNING) {
        toast(t('Sıraya alındı (:n. sırada). Resimler tek tek yapılır; öncekiler bitince bu kendiliğinden açılır.', { n: queue.waiting.length }));
    } else {
        toast(document.documentElement.dataset.tsHelper
            ? t('ChatGPT arka sekmede açıldı. Resim bitince buraya kendiliğinden gelir.')
            : t('ChatGPT açıldı. Resim bitince buraya kendiliğinden gelir (betik güncelse); gelmezse kopyalayıp "Kopyaladığın resmi kaydet"e bas.'));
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
        ? t(':n resim sıraya alındı. ChatGPT\'nin günlük sınırı dolu; saat :time\'de kendiliğinden başlar.', { n: fresh.length, time: clock(queue.pausedUntil) })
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
    toast(had ? t('İptal edildi. (ChatGPT sekmesi açıksa kapatabilirsin.)') : t('Sıradan çıkarıldı.'));
}

/** "Durdur": sıradakiler ve üretilenler bırakılır, yeni ChatGPT açılmaz */
export function stopAll() {
    const queue = load();
    queue.running = [];
    queue.waiting = [];
    save(queue);
    toast(t('Durduruldu. Açık kalan ChatGPT sekmesini kapatabilirsin.'));
}

/** Satırı tanıt: düğmesi sıradaki durumuna göre boyansın */
export function register(key, row) {
    rows.set(key, row);
    paint();
}

window.addEventListener('storage', (event) => { if (event.key === STORE) paint(); });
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
