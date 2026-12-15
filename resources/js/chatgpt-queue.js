// ChatGPT resim sırası: aynı anda en fazla 5 üretim (fazlası ChatGPT'nin sınırına takılıyor), fazlası sıraya girer.
// Sıra tarayıcının kalıcı hafızasında (localStorage) durur: sayfa değişse / yenilense de sürer, her panel sayfası
// sırayı yürütür. Biri bitince (resim panele gelince ya da 6 dk dolunca) sıradaki kendiliğinden açılır.
// Birden çok panel sekmesi açıksa yalnızca biri (lider) ChatGPT açar, diğerleri sadece düğmeleri gösterir.
import { t } from './i18n';
import { toast } from './toast';

const MAX_RUNNING = 5;
const SLOT_MS = 6 * 60 * 1000;
const LIMIT = /sınır|limit|too many|çok fazla/i; // bu hatalarda 1 dk sonra kendiliğinden yeniden denenir
const STORE = 'ts-chatgpt-queue';
const LEADER = 'ts-chatgpt-leader';
const me = Math.random().toString(36).slice(2);
const rows = new Map(); // durum adresi → satırın düğme işlevleri { busy, queued(n), idle, failed(msg), saved(url) }

const load = () => {
    try {
        const queue = JSON.parse(localStorage.getItem(STORE));
        if (queue?.running && queue?.waiting) return { failed: {}, ...queue };
    } catch {
        // bozuksa sıfırla
    }
    return { running: [], waiting: [], failed: {} };
};

const paint = (queue = load()) => rows.forEach((row, key) => {
    const index = queue.waiting.findIndex((entry) => entry.key === key);
    if (queue.running.some((entry) => entry.key === key)) row.busy();
    else if (index !== -1) row.queued(index + 1);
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
        return { url: data.url ?? '', errorAt: data.error_at ?? null, error: data.error ?? '' };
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
            if (done || failed || late) {
                queue.running = queue.running.filter((other) => other.key !== entry.key);
                if (done) {
                    delete queue.failed[entry.key];
                    rows.get(entry.key)?.saved(status.url);
                    toast(t('ChatGPT\'deki resim kaydedildi.'));
                } else if (failed && LIMIT.test(status.error || '') && (entry.retries || 0) < 3 && entry.url) {
                    // ChatGPT sınırı: 1 dk sonra kendiliğinden yeniden dene (3 kez)
                    queue.waiting.unshift({ key: entry.key, url: entry.url, statusUrl: entry.statusUrl, retries: (entry.retries || 0) + 1, notBefore: Date.now() + 60 * 1000 });
                    toast(t('ChatGPT sınırına takıldı, 1 dakika sonra kendiliğinden yeniden denenecek.'));
                } else {
                    queue.failed[entry.key] = failed ? status.error || t('ChatGPT hata verdi') : t('Resim gelmedi');
                    toast(t('ChatGPT hata verdi, düğme kırmızı oldu. Tekrar basınca yeniden dener.'), true);
                }
            }
        }
        // boş yer kadar sıradakini aç (bekleme süresi dolmamış olanlar atlanır)
        let next;
        while (queue.running.length < MAX_RUNNING && (next = queue.waiting.findIndex((entry) => !entry.notBefore || entry.notBefore <= Date.now())) !== -1) {
            const [entry] = queue.waiting.splice(next, 1);
            const baseline = await statusOf(entry.statusUrl);
            queue.running.push({ key: entry.key, url: entry.url, statusUrl: entry.statusUrl, retries: entry.retries || 0, baseline: baseline?.url ?? '', baselineError: baseline?.errorAt ?? null, startedAt: Date.now() });
            save(queue); // önce kaydet: başka sekme aynısını açmasın
            openChatGpt(entry.url);
        }
        save(queue);
    } finally {
        pumping = false;
    }
}

/** Satır düğmesine basıldı: sıraya ekle (sıradaysa çıkar) */
export function generate(entry) {
    const queue = load();
    // Üretiliyor (mavi) ama takıldıysa: basınca bırakılır ve yeniden denenir
    const retry = queue.running.some((other) => other.key === entry.key);
    queue.running = queue.running.filter((other) => other.key !== entry.key);
    const index = queue.waiting.findIndex((other) => other.key === entry.key);
    if (index !== -1 && !retry) {
        queue.waiting.splice(index, 1);
        save(queue);
        return toast(t('Sıradan çıkarıldı.'));
    }
    delete queue.failed[entry.key]; // kırmızıydı: yeniden dene
    if (retry) queue.waiting.unshift(entry); // takılan öne geçer
    else queue.waiting.push(entry);
    save(queue);
    if (retry) {
        toast(t('Yeniden deneniyor.'));
    } else if (queue.running.length >= MAX_RUNNING) {
        toast(t('Sıraya alındı (:n. sırada). Aynı anda :max resim üretiliyor; biri bitince bu kendiliğinden açılır.', { n: queue.waiting.length, max: MAX_RUNNING }));
    } else {
        toast(document.documentElement.dataset.tsHelper
            ? t('ChatGPT arka sekmede açıldı. Resim bitince buraya kendiliğinden gelir.')
            : t('ChatGPT açıldı. Resim bitince buraya kendiliğinden gelir (betik güncelse); gelmezse kopyalayıp "Kopyaladığın resmi kaydet"e bas.'));
    }
    pump();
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
