// ChatGPT resim sırası: aynı anda en fazla 5 üretim (fazlası ChatGPT'nin sınırına takılıyor), fazlası sıraya girer.
// Sıra tarayıcının kalıcı hafızasında (localStorage) durur: sayfa değişse / yenilense de sürer, her panel sayfası
// sırayı yürütür. Biri bitince (resim panele gelince ya da 6 dk dolunca) sıradaki kendiliğinden açılır.
// Birden çok panel sekmesi açıksa yalnızca biri (lider) ChatGPT açar, diğerleri sadece düğmeleri gösterir.
import { t } from './i18n';
import { toast } from './toast';

const MAX_RUNNING = 5;
const SLOT_MS = 6 * 60 * 1000;
const STORE = 'ts-chatgpt-queue';
const LEADER = 'ts-chatgpt-leader';
const me = Math.random().toString(36).slice(2);
const rows = new Map(); // durum adresi → satırın düğme işlevleri { busy, queued(n), idle, saved(url) }

const load = () => {
    try {
        const queue = JSON.parse(localStorage.getItem(STORE));
        if (queue?.running && queue?.waiting) return queue;
    } catch {
        // bozuksa sıfırla
    }
    return { running: [], waiting: [] };
};

const paint = (queue = load()) => rows.forEach((row, key) => {
    const index = queue.waiting.findIndex((entry) => entry.key === key);
    if (queue.running.some((entry) => entry.key === key)) row.busy();
    else if (index !== -1) row.queued(index + 1);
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

async function statusOf(url) {
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        return response.ok ? (await response.json()).url ?? '' : null;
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
            const url = await statusOf(entry.statusUrl);
            const done = url !== null && entry.baseline !== undefined && url !== entry.baseline && url !== '';
            if (done || Date.now() - entry.startedAt > SLOT_MS) {
                queue.running = queue.running.filter((other) => other.key !== entry.key);
                if (done) {
                    rows.get(entry.key)?.saved(url);
                    toast(t('ChatGPT\'deki resim kaydedildi.'));
                }
            }
        }
        // boş yer kadar sıradakini aç
        while (queue.running.length < MAX_RUNNING && queue.waiting.length) {
            const entry = queue.waiting.shift();
            const baseline = await statusOf(entry.statusUrl);
            queue.running.push({ key: entry.key, statusUrl: entry.statusUrl, baseline: baseline ?? '', startedAt: Date.now() });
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
    if (queue.running.some((other) => other.key === entry.key)) return toast(t('Bu satırın resmi zaten üretiliyor.'));
    const index = queue.waiting.findIndex((other) => other.key === entry.key);
    if (index !== -1) {
        queue.waiting.splice(index, 1);
        save(queue);
        return toast(t('Sıradan çıkarıldı.'));
    }
    queue.waiting.push(entry);
    save(queue);
    if (queue.running.length >= MAX_RUNNING) {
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
