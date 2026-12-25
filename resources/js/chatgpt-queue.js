// Resim sırası: üç ayrı sıra var, ChatGPT sırası, Gemini sırası ve Flow sırası (Flow'da Enter'a kullanıcı basar). Her resim hangi sıraya eklendiyse orada yapılır.
// Her sıra kendi içinde tek tek (aynı araçta birden çok açınca hata veriyor); iki sıra aynı anda çalışır.
// Sıra tarayıcının kalıcı hafızasında (localStorage) durur: sayfa değişse / yenilense de sürer, her panel sayfası
// sırayı yürütür. Biri bitince (resim panele gelince ya da 6 dk dolunca) o sıranın sıradakisi kendiliğinden açılır.
// Birden çok panel sekmesi açıksa yalnızca biri (lider) ChatGPT / Gemini açar, diğerleri sadece düğmeleri gösterir.
import { t } from './i18n';
import { toast } from './toast';
import { current, engineName, urlFor } from './image-engine';

export const ENGINES = ['chatgpt', 'gemini', 'flow', 'aimode'];
const SLOT_MS = 6 * 60 * 1000;
// Flow kullanıcının Enter'ını bekler (betik 12 dk bekler): sıra 20 dk'dan önce vazgeçmez
const slotFor = (engine) => (engine === 'flow' ? 20 * 60 * 1000 : SLOT_MS);
// Flow'da Enter'a basılmadı (başında kimse yok): iş başa döner, Flow sırası kullanıcı "Şimdi dene" diyene kadar bekler
const NO_ENTER = /Enter'a basılmadı/;
const LIMIT = /sınır|limit|too many|çok fazla/i;
// Geçici yoğunluk (AI Mode: "normalden daha fazla talep nedeniyle geçici olarak kullanılamıyor"): iş kaybolmaz, sıranın
// başına döner; o sıra 30 dk bekleyip yeniden dener
const BUSY = /geçici olarak kullanılamıyor|temporarily unavailable|higher than usual demand|daha fazla talep/i; // günlük sınır yazısını tanımak için
const DAILY = /günlük|daily|saat sonra|hours?\b|yenilenecek|resets?\b|bugün|today|yarın|tomorrow/i; // günlük sınır: saatlerce açılmaz, sıra durur
// 2026-12-20: sıra yeni anahtara taşındı (adresler kısaltılmış saklanır); eski anahtar bir kez taşınıp silinir.
// Yeni lider anahtarı: yenilenmemiş eski panel sekmeleri yeni sırayı yürütmesin.
const STORE = 'ts-image-queue';
const OLD_STORE = 'ts-chatgpt-queue';
const LEADER = 'ts-image-leader';

// Tarifin her resimde aynı olan uzun kurallar kısmı sırada saklanmaz (tarayıcı hafızası ~5 MB; 1500 resimde doluyordu):
// yerine ~R~ yazılır, ChatGPT / Gemini açılırken geri konur. Kurallar ai-image.js'den gelir (setPacker).
let packed = '';
export const setPacker = (encodedRules) => { packed = encodedRules; };
const pack = (url) => (packed && url?.includes(packed) ? url.split(packed).join('~R~') : url);
const unpack = (url) => (packed ? url.split('~R~').join(packed) : url);

// Yeni işler adres değil sadece tarif bilgisi saklar: { t: başlık, c: şehir vb., s: '1600x900', v: galeri sırası }.
// Adres (tarif + imzalı kayıt adresi) açılacağı an kurulur: ai-image.js setBuilder ile verir, imzalı adres durumdan gelir.
let builder = null;
export const setBuilder = (fn) => { builder = fn; };
const me = Math.random().toString(36).slice(2);
const rows = new Map(); // durum adresi → satırın düğme işlevleri { busy, queued(n), idle, failed(msg), saved(url) }

const engineOf = (entry) => (ENGINES.includes(entry.engine) ? entry.engine : 'chatgpt'); // eski işler (araç yazmayan) ChatGPT'nin

const load = () => {
    try {
        if (!localStorage.getItem(STORE) && localStorage.getItem(OLD_STORE)) {
            const old = localStorage.getItem(OLD_STORE);
            localStorage.removeItem(OLD_STORE); // önce sil: yer açılsın
            try {
                const queue = JSON.parse(old);
                ['running', 'waiting'].forEach((list) => queue[list]?.forEach((entry) => { if (entry.url) entry.url = pack(entry.url); }));
                localStorage.setItem(STORE, JSON.stringify(queue));
            } catch {
                localStorage.setItem(OLD_STORE, old); // taşınamadı: eskisi kalsın
            }
        }
        // yenilenmemiş eski bir panel sekmesi eski kaydı yeniden yazdıysa sil: eski sekme boş sıra görüp durur
        if (localStorage.getItem(STORE) && localStorage.getItem(OLD_STORE)) localStorage.removeItem(OLD_STORE);
        const queue = JSON.parse(localStorage.getItem(STORE));
        if (queue?.running && queue?.waiting) {
            const out = { tried: {}, paused: {}, done: {}, ...queue, failed: {} }; // kırmızı (hata) durumu artık yok
            if (out.pausedUntil) out.paused.chatgpt = Math.max(out.paused.chatgpt || 0, out.pausedUntil); // eski tek sınır: ChatGPT'nindi
            delete out.pausedUntil;
            const today = new Date().toDateString();
            if (out.done.day !== today) out.done = { day: today }; // "bugün kaydedilen" sayıları her gün sıfırlanır
            return out;
        }
    } catch {
        // bozuksa sıfırla
    }
    return { running: [], waiting: [], failed: {}, paused: {}, done: { day: new Date().toDateString() }, tried: {} };
};

// Salt okunur kopya: kartlar / zil / satırlar saniyede onlarca kez sorar; sıra büyükse (1000+ iş) her seferinde
// baştan okumak paneli kilitliyordu. Sıra değişince (kaydedince ya da başka sekme değiştirince) yeniden okunur.
// Dikkat: peek()'in verdiği nesne DEĞİŞTİRİLMEZ; değiştirip kaydedecek olan load() kullanır.
let cached = null;
const peek = () => (cached ??= load());
window.addEventListener('storage', (event) => { if (event.key === STORE || event.key === null) cached = null; });

// "6 saat 35 dakika sonra" → bekleme süresi (+2 dk pay); okunamazsa 1 saat
function waitFrom(text) {
    const hours = /(\d+)\s*(saat|hours?|hrs?)\b/i.exec(text);
    const minutes = /(\d+)\s*(dakika|dk|minutes?|mins?)\b/i.exec(text);
    const ms = ((hours ? +hours[1] : 0) * 60 + (minutes ? +minutes[1] : 0)) * 60 * 1000;
    return ms > 0 ? ms + 2 * 60 * 1000 : 60 * 60 * 1000;
}

const clock = (ms) => new Date(ms).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
const pausedFor = (queue, engine) => (queue.paused[engine] || 0) > Date.now();

const paint = (queue = peek()) => rows.forEach((row, key) => {
    const entry = queue.waiting.find((other) => other.key === key);
    const running = queue.running.find((other) => other.key === key);
    if (running) row.busy(engineOf(running));
    else if (entry) {
        const engine = engineOf(entry);
        const n = queue.waiting.filter((other) => engineOf(other) === engine).findIndex((other) => other.key === key) + 1;
        row.queued(n, pausedFor(queue, engine) ? clock(queue.paused[engine]) : null, engine);
    } else if (queue.failed[key]) row.failed(queue.failed[key]);
    else row.idle();
});

// Kaydedilemezse (hafıza doldu) false döner ve uyarı çıkar; sessizce kaybolmaz
const save = (queue) => {
    ['running', 'waiting'].forEach((list) => queue[list].forEach((entry) => {
        if (entry.url) entry.url = pack(entry.url);
        if (entry.statusUrl === entry.key) delete entry.statusUrl; // aynısı: iki kez saklanmasın
    }));
    try {
        const raw = JSON.stringify(queue);
        // değişmediyse yazma: her yazış öbür panel sekmelerini de baştan okumaya zorlar (sıra 4 sn'de bir dönüyor)
        if (raw === localStorage.getItem(STORE)) return true;
        localStorage.setItem(STORE, raw);
        cached = null;
    } catch {
        toast(t('Sıra tarayıcı hafızasına sığmadı, eklenemedi. Önce bir kısmının bitmesini bekle ya da daha azını ekle.'), true);
        return false;
    }
    paint(queue);
    return true;
};

// Bu sekmedeki betik bu aracı açabilir mi (Gemini 5.0'dan, Flow 6.0'dan beri). Betik yoksa ChatGPT/Gemini yeni sekmede açılır;
// Flow betiksiz işe yaramaz (Enter sonrası resmi panele betik gönderir).
export const MIN_HELPER = { chatgpt: 0, gemini: 5, flow: 6, aimode: 7 };
export function helperKnows(engine) {
    const helper = document.documentElement.dataset.tsHelper;
    if (!helper) return engine !== 'flow' && engine !== 'aimode'; // ikisi de resmi betik olmadan panele gönderemez
    return parseFloat(helper) >= (MIN_HELPER[engine] ?? 0);
}

// ChatGPT'yi / Gemini'yi aç: Tampermonkey betiği kuruluysa arka sekmede (panel önde kalır), değilse yeni sekmede.
// Gemini'yi arka sekmede açmayı betik 5.0'dan beri bilir.
export function openChatGpt(url, engine = current()) {
    url = urlFor(unpack(url), engine);
    const helper = document.documentElement.dataset.tsHelper;
    if (helper && helperKnows(engine)) {
        document.dispatchEvent(new CustomEvent('tripspoiler-open', { detail: url }));
        return;
    }
    window.open(url, '_blank', 'noopener');
}

// Satırın durumu: { url, errorAt, error } (betik hatayı bildirince errorAt değişir)
// Bu Chrome profilinin kalıcı kimliği (profilin bütün sekmeleri aynı): sunucuda "bu resmi kim aldı" kaydı için
const PROFILE = (() => {
    try {
        let id = localStorage.getItem('ts-image-profile');
        if (!id) localStorage.setItem('ts-image-profile', (id = Math.random().toString(36).slice(2, 12)));
        return id;
    } catch {
        return me;
    }
})();

async function statusOf(url, claim = false) {
    try {
        if (claim) url += (url.includes('?') ? '&' : '?') + 'claim=' + PROFILE;
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) return null;
        const data = await response.json();
        const aliveAt = data.alive_ago == null ? null : Date.now() - data.alive_ago * 1000;
        return { url: data.url ?? '', errorAt: data.error_at ?? null, error: data.error ?? '', aliveAt, closed: !!data.closed, claimed: data.claimed !== false, auto: data.auto ?? '' };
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
    // Sırayı yürüten sekme eski (betik güncellenmeden / panel güncellenmeden önce açılmış): yeni sekme yönetimi alır.
    // Eski sekme liderlik kaydında sürüm yazmaz; kendi kaydı silinince yürütmeyi bırakır.
    const mine = parseFloat(document.documentElement.dataset.tsHelper || '0');
    const stale = leader && leader.id !== me && (leader.v === undefined || leader.v < mine);
    // 2026-12-25: sıra 10 sn'de bir yürür; lider 25 sn sessiz kalırsa başka sekme devralır
    if (!leader || leader.id === me || stale || Date.now() - leader.at > 25000) {
        localStorage.setItem(LEADER, JSON.stringify({ id: me, at: Date.now(), v: mine }));
        return true;
    }
    return false;
}

let pumping = false;
async function pump() {
    if (pumping || !document.querySelector('meta[name="ts-images"]') || !isLeader()) return;
    pumping = true;
    try {
        const queue = load();
        // biten ya da takılanlar: yer boşalsın
        for (const entry of [...queue.running]) {
            const status = await statusOf(entry.statusUrl || entry.key);
            const done = status !== null && entry.baseline !== undefined && status.url !== entry.baseline && status.url !== '';
            const failed = !done && status?.errorAt && status.errorAt !== entry.baselineError;
            const late = Date.now() - entry.startedAt > slotFor(engineOf(entry));
            // Sekme kapandı: betik kapanırken haber verir; veremezse "buradayım" sesi 60 sn kesilince anlaşılır
            // (betik 7.3+ 20 sn'de bir, eskisi 10 sn'de bir haber verir).
            // Hiç ses gelmediyse (sekme açılmadı / betik eski) 90 sn sonra vazgeçilir.
            const heard = status?.aliveAt && status.aliveAt > entry.startedAt - 3000;
            const gone = !done && !failed && status !== null && (heard
                ? status.closed || Date.now() - status.aliveAt > 60 * 1000
                : Date.now() - entry.startedAt > 90 * 1000);
            if (done || failed || late || gone) {
                const engineKey = engineOf(entry);
                const engine = engineName(engineKey);
                queue.running = queue.running.filter((other) => other.key !== entry.key);
                if (done) {
                    queue.done[engineKey] = (queue.done[engineKey] || 0) + 1;
                    delete queue.failed[entry.key];
                    delete queue.tried[entry.key]; // başarılı: resim sonradan silinirse toplu üretim yeniden alabilsin
                    rows.get(entry.key)?.saved(status.url);
                    window.dispatchEvent(new CustomEvent('ts-cover-saved', { detail: entry.key }));
                    toast(t(':engine\'deki resim kaydedildi.', { engine }));
                } else if (failed && NO_ENTER.test(status.error || '')) {
                    // Flow sekmesinde Enter'a basılmadı: resim kaybolmasın, sıranın başına döner; Flow sırası bekler
                    queue.waiting.unshift({ key: entry.key, spec: entry.spec, url: entry.url, engine: engineKey });
                    delete queue.tried[entry.key];
                    queue.paused[engineKey] = Date.now() + 24 * 3600 * 1000;
                    queue.pauseText = { ...(queue.pauseText || {}), [engineKey]: t('Flow sekmesinde Enter\'a basılmadı. Başına geçince "Şimdi dene"ye bas.') };
                    toast(t('Flow sekmesinde Enter\'a basılmadı. Flow sırası bekliyor; başına geçince "Şimdi dene"ye bas.'), true);
                } else if (failed && BUSY.test(status.error || '')) {
                    queue.waiting.unshift({ key: entry.key, spec: entry.spec, url: entry.url, engine: engineKey });
                    delete queue.tried[entry.key];
                    const wasPaused = pausedFor(queue, engineKey);
                    queue.paused[engineKey] = Date.now() + 30 * 60 * 1000;
                    queue.pauseText = { ...(queue.pauseText || {}), [engineKey]: String(status.error || '').slice(0, 300) };
                    if (!wasPaused) toast(t(':engine şu an yoğun, resim yapmıyor. Resim sırada kaldı; :engine sırası saat :time\'de yeniden dener.', { engine, time: clock(queue.paused[engineKey]) }), true);
                } else if (failed && LIMIT.test(status.error || '') && DAILY.test(status.error || '')) {
                    // Günlük sınır: bu sıra söylenen saate kadar bekler (diğer sıra devam eder)
                    const wasPaused = pausedFor(queue, engineKey);
                    // En fazla 1 saat beklenir, sonra 1 resim denenir (söylenen süre yanlış / erken açılmış olabilir; denemek bedava).
                    // ChatGPT'nin kendi yazısı saklanır: kartta "neden bekliyor" diye görünür.
                    queue.paused[engineKey] = Math.max(queue.paused[engineKey] || 0, Date.now() + Math.min(waitFrom(status.error), 60 * 60 * 1000));
                    queue.pauseText = { ...(queue.pauseText || {}), [engineKey]: String(status.error || '').slice(0, 300) };
                    if (!wasPaused) toast(t(':engine resim sınırına ulaştığını söyledi. :engine sırası saat :time\'de bir kez daha dener; istersen kartta "Şimdi dene"ye bas.', { engine, time: clock(queue.paused[engineKey]) }), true);
                } else if (gone) {
                    toast(t(':engine sekmesi kapandı, sıradakine geçiliyor.', { engine }));
                } else {
                    toast(t(':engine bu resmi yapamadı, sıradakine geçiliyor.', { engine }));
                }
            }
        }
        // her sıra kendi sıradakini açar (sınırda olan sıra bekler; bekleme süresi dolmamış işler atlanır)
        engines: for (const engine of ENGINES) {
            // hop: başka profilin yaptığı / yapmakta olduğu işler atlanınca aynı turda sıradakine geçilir (en fazla 25)
            for (let hop = 0; hop < 25; hop++) {
                if (pausedFor(queue, engine) || queue.running.some((entry) => engineOf(entry) === engine)) continue engines;
                // Bu sekmedeki betik bu aracı açmayı bilmiyor (sekme betik güncellenmeden önce açılmış): iş yanmasın, sırada beklesin.
                // Sayfa yenilenince betiğin yeni sürümü gelir ve açılır.
                if (!helperKnows(engine)) continue engines;
                const next = queue.waiting.findIndex((entry) => engineOf(entry) === engine && (!entry.notBefore || entry.notBefore <= Date.now()));
                if (next === -1) continue engines;
                const [entry] = queue.waiting.splice(next, 1);
                const baseline = await statusOf(entry.statusUrl || entry.key, true);
                if (!baseline || (entry.spec && (!builder || !baseline.auto))) {
                    // panele ulaşılamadı (ya da sayfa henüz hazır değil): iş sırada kalsın, az sonra yeniden denensin
                    queue.waiting.splice(next, 0, entry);
                    continue engines;
                }
                // Birden çok Chrome profili (her birinin kendi sırası var) aynı siteye resim üretebilir:
                // 1) Toplu (eksik resim) işi: bu arada resmi gelmişse (başka profil yaptı) hiç üretme.
                //    Aktivitede durum resim yerine (slot) göredir: o yere resim geldiyse atlanır; aynı aktivitenin öbür resimleri etkilenmez.
                if (!entry.manual && baseline.url) {
                    delete queue.failed[entry.key];
                    continue;
                }
                // 2) Bu resmi başka profil aldı (sunucu ilk sorana verir, 25 dk) ya da başka bir sekme ŞU AN üretiyor
                //    (betik son 60 sn'de haber verdi): aynısını açma, 10 dk sonra bak.
                if (!baseline.claimed || (baseline.aliveAt && !baseline.closed && Date.now() - baseline.aliveAt < 60 * 1000)) {
                    queue.waiting.push({ ...entry, notBefore: Date.now() + 10 * 60 * 1000 });
                    continue;
                }
                const url = entry.spec ? builder(entry.spec, baseline.auto) : entry.url;
                queue.running.push({ key: entry.key, spec: entry.spec, url: entry.spec ? undefined : entry.url, engine, retries: entry.retries || 0, baseline: baseline.url ?? '', baselineError: baseline.errorAt ?? null, startedAt: Date.now() });
                queue.tried[entry.key] = Date.now(); // "Eksik resimleri üret" bunu bir daha almasın
                save(queue); // önce kaydet: başka sekme aynısını açmasın
                openChatGpt(url, engine);
                continue engines;
            }
        }
        save(queue);
    } finally {
        pumping = false;
    }
}

/** Satır düğmesine basıldı: seçili aracın sırasına ekle; sıradaysa çıkar; üretiliyorsa iptal et */
export function generate(entry, engine = current()) {
    const queue = load();
    // Üretiliyor (mavi): basınca iptal edilir, yeniden açılmaz; satır üretilmemiş hâline döner
    if (queue.running.some((other) => other.key === entry.key)) {
        queue.running = queue.running.filter((other) => other.key !== entry.key);
        save(queue);
        pump(); // sıradaki açılsın
        return toast(t('İptal edildi. (Açık kalan ChatGPT / Gemini / Flow sekmesini kapatabilirsin.)'));
    }
    const index = queue.waiting.findIndex((other) => other.key === entry.key);
    if (index !== -1) {
        queue.waiting.splice(index, 1);
        save(queue);
        return toast(t('Sıradan çıkarıldı.'));
    }
    delete queue.failed[entry.key]; // kırmızıydı: yeniden dene
    // manual: elle basıldı → resmi olsa da yeniden üretilir (toplu işler resmi gelmişse atlanır, bkz. pump)
    queue.waiting.push({ ...entry, engine, manual: 1 });
    if (!save(queue)) return;
    const name = engineName(engine);
    const ahead = queue.waiting.filter((other) => engineOf(other) === engine).length;
    if (pausedFor(queue, engine)) {
        toast(t(':engine sırasına alındı. :engine günlük sınırı dolu; saat :time\'de kendiliğinden başlar.', { engine: name, time: clock(queue.paused[engine]) }));
    } else if (queue.running.some((other) => engineOf(other) === engine) || ahead > 1) {
        toast(t(':engine sırasına alındı (:n. sırada). Öncekiler bitince bu kendiliğinden açılır.', { engine: name, n: ahead }));
    } else {
        toast(document.documentElement.dataset.tsHelper
            ? t(':engine arka sekmede açıldı. Resim bitince buraya kendiliğinden gelir.', { engine: name })
            : t(':engine açıldı. Resim bitince buraya kendiliğinden gelir (betik güncelse); gelmezse kopyalayıp "Kopyaladığın resmi kaydet"e bas.', { engine: name }));
    }
    pump();
}

/** Toplu ekleme: verilenlerin hepsini o aracın sırasının sonuna ekle (zaten sırada/üretilmekte olanlar atlanır).
 *  force: satırdan elle basıldı (aktivite galerisi), yakında denenmiş olsa da alınır */
export function generateMany(entries, force = false, engine = current()) {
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
    queue.waiting.push(...fresh.map((entry) => ({ ...entry, engine, ...(force ? { manual: 1 } : {}) })));
    if (!save(queue)) return;
    const name = engineName(engine);
    const note = skipped ? ' ' + t('(:n tanesi daha önce denendiği için alınmadı.)', { n: skipped }) : '';
    toast((pausedFor(queue, engine)
        ? t(':n resim :engine sırasına alındı. :engine günlük sınırı dolu; saat :time\'de kendiliğinden başlar.', { n: fresh.length, engine: name, time: clock(queue.paused[engine]) })
        : t(':n resim :engine sırasına alındı, tek tek yapılacak. Panelin bir sekmesi açık kalsın.', { n: fresh.length, engine: name })) + note);
    pump();
}

/** Toplu üretimde alınabilecekler: sırada olmayan ve 12 saatte denenmemiş olanlar */
export function untried(keys, force = false) {
    const queue = peek();
    const taken = new Set([...queue.running, ...queue.waiting].map((entry) => entry.key));
    return keys.filter((key) => !taken.has(key) && (force || !(queue.tried[key] && Date.now() - queue.tried[key] < 12 * 3600 * 1000)));
}

/** Sırada ve üretilmekte olan resim sayısı; engine verilirse sadece o sıranın */
export const queueSize = (engine = null) => {
    const queue = peek();
    return [...queue.running, ...queue.waiting].filter((entry) => !engine || engineOf(entry) === engine).length;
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
    toast(had ? t('İptal edildi. (Açık kalan ChatGPT / Gemini / Flow sekmesini kapatabilirsin.)') : t('Sıradan çıkarıldı.'));
}

/** "Durdur": o sıranın (engine verilmezse ikisinin) sıradakileri ve üretileni bırakılır */
export function stopAll(engine = null) {
    const queue = load();
    const keep = (entry) => engine && engineOf(entry) !== engine;
    queue.running = queue.running.filter(keep);
    queue.waiting = queue.waiting.filter(keep);
    save(queue);
    toast(engine
        ? t(':engine sırası durduruldu. Açık kalan :engine sekmesini kapatabilirsin.', { engine: engineName(engine) })
        : t('Durduruldu. Açık kalan ChatGPT / Gemini / Flow sekmesini kapatabilirsin.'));
}

/** Bir sıradaki bekleyenlerin bir kısmını öbür sıraya aktar (ör. ChatGPT sırasının yarısı Gemini'ye): sondan alınır */
export function moveHalf(from, to) {
    const queue = load();
    const mine = queue.waiting.filter((entry) => engineOf(entry) === from);
    const count = Math.floor(mine.length / 2);
    if (!count) return toast(t(':engine sırasında aktarılacak resim yok.', { engine: engineName(from) }), true);
    const moving = new Set(mine.slice(-count).map((entry) => entry.key));
    queue.waiting = queue.waiting.map((entry) => (moving.has(entry.key) ? { ...entry, engine: to } : entry));
    save(queue);
    toast(t(':n resim :from sırasından :to sırasına aktarıldı.', { n: count, from: engineName(from), to: engineName(to) }));
    pump();
}

/** Tek resmi başka sıraya geçir (to verilmezse sıradaki araca: ChatGPT → Gemini → Flow → ChatGPT) */
export function switchEngine(key, to = null) {
    const queue = load();
    const next = (engine) => (ENGINES.includes(to) ? to : ENGINES[(ENGINES.indexOf(engine) + 1) % ENGINES.length]);
    queue.waiting = queue.waiting.map((entry) => (entry.key === key ? { ...entry, engine: next(engineOf(entry)) } : entry));
    save(queue);
    pump();
}

// İşin başlığı (betiğe giden tsup içinde)
function titleOf(entry) {
    if (entry.spec?.t) return entry.spec.t;
    try {
        const tsup = new URL(entry.url).searchParams.get('tsup');
        return JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(tsup), (c) => c.charCodeAt(0)))).t || '';
    } catch {
        return '';
    }
}

/** Bir sıranın durumu (ChatGPT sırası / Gemini sırası kartı): şu an ne yapıyor, sınırda mı, kaç bekliyor, bugün kaç kaydetti */
export function lane(engine) {
    const queue = peek();
    const running = queue.running.find((entry) => engineOf(entry) === engine);
    return {
        running: running ? (titleOf(running) || t('bir resim')) : null,
        startedAt: running?.startedAt ?? null,
        pausedUntil: pausedFor(queue, engine) ? clock(queue.paused[engine]) : null,
        pauseText: pausedFor(queue, engine) ? (queue.pauseText?.[engine] || '') : '',
        done: queue.done[engine] || 0,
        waiting: queue.waiting.filter((entry) => engineOf(entry) === engine).length,
        stale: !helperKnows(engine), // bu sekmede betik eski: sayfa yenilenmeli
    };
}

/** Bir sıranın sınır beklemesini kaldır (kullanıcı "hemen dene" derse) */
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

/** Resim üretim merkezi: üretilenler ve sıradakiler (başlıkları ve sıralarıyla) */
export function snapshot() {
    const queue = peek();
    return {
        running: queue.running.map((entry) => ({ key: entry.key, engine: engineOf(entry), title: titleOf(entry), startedAt: entry.startedAt })),
        waiting: queue.waiting.map((entry) => ({ key: entry.key, engine: engineOf(entry), title: titleOf(entry) })),
        paused: Object.fromEntries(ENGINES.map((engine) => [engine, pausedFor(queue, engine) ? clock(queue.paused[engine]) : null])),
    };
}

/** Sıradaki bir resmi kendi sırasının en önüne al */
export function moveToFront(key) {
    const queue = load();
    const index = queue.waiting.findIndex((entry) => entry.key === key);
    if (index <= 0) return;
    const [entry] = queue.waiting.splice(index, 1);
    queue.waiting.unshift(entry);
    save(queue);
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
// Sırayı sadece site sahibinin hesabı yürütür (layout'ta <meta name="ts-images">); editörün tarayıcısı hiçbir şey açmaz
if (document.querySelector('meta[name="ts-images"]')) {
    // 2026-12-25: 4 sn → 10 sn (her turda üretilen her resim için panele bir istek gidiyordu; 3-4 Chrome profiliyle
    // panelin işlemcisini dolduran isteklerin büyük kısmı buydu). Resim geldiğini en geç ~10 sn sonra görür.
    setInterval(pump, 10000);
    if (peek().running.length || peek().waiting.length) pump();
}

/** İşin türü (blog, section, attraction, activity, partner_link, hotel): durum adresinden (/chatgpt-resim/{tür}/{id}/durum) */
export const typeOf = (key) => /\/chatgpt-resim\/([a-z_]+)\//.exec(key || '')?.[1] ?? null;

/** Bir sırada bu türden kaç iş var (üretilen + bekleyen) */
export function countType(engine, type) {
    const queue = peek();
    return [...queue.running, ...queue.waiting].filter((entry) => engineOf(entry) === engine && typeOf(entry.key) === type).length;
}

/** Bu türden başka sıralarda bekleyenleri bu sıraya geçir (ör. ChatGPT ve Flow sırasındaki bloglar → Gemini).
 *  limit verilirse en fazla o kadarı geçer (kartlarda 100): sıranın SONUNDAN alınır, öbür aracın sıradakileri ona kalır.
 *  from verilirse sadece o sıradan alınır (kartta: en kalabalık sıra; az önce başka araca geçen 100'ler geri alınmasın) */
export function moveType(type, to, limit = Infinity, from = null) {
    const queue = load();
    let moved = 0;
    for (let i = queue.waiting.length - 1; i >= 0 && moved < limit; i--) {
        const entry = queue.waiting[i];
        if (typeOf(entry.key) !== type || engineOf(entry) === to || (from && engineOf(entry) !== from)) continue;
        queue.waiting[i] = { ...entry, engine: to };
        moved++;
    }
    save(queue);
    pump();
    return moved;
}
