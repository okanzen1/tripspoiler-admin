// ==UserScript==
// @name         TripSpoiler - ChatGPT otomatik gönder
// @description  Paneldeki "ChatGPT ile resim üret" düğmesinin açtığı tarifi ChatGPT'de kendiliğinden gönderir; resim bitince panele kendisi kaydeder (sadece panelin açtığı sekmelerde).
// @version      4.5
// @match        https://chatgpt.com/*
// @match        https://admin.tripspoiler.com/*
// @match        http://127.0.0.1:8003/*
// @match        http://localhost:8003/*
// @run-at       document-start
// @grant        GM_xmlhttpRequest
// @grant        GM_openInTab
// @grant        GM_getValue
// @grant        GM_setValue
// @grant        window.close
// @connect      admin.tripspoiler.com
// @connect      127.0.0.1
// @connect      localhost
// @connect      chatgpt.com
// @connect      oaiusercontent.com
// @updateURL    https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// @downloadURL  https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// ==/UserScript==

(function () {
    // ---------- 0) Panelde: "ChatGPT ile resim üret" ChatGPT'yi arka sekmede açsın (panel önde kalır) ----------
    if (location.hostname !== 'chatgpt.com') {
        document.documentElement.dataset.tsHelper = GM_info.script.version; // panel betiğin kurulu olduğunu görsün
        document.addEventListener('tripspoiler-open', (event) => {
            if (typeof event.detail === 'string' && event.detail.startsWith('https://chatgpt.com/')) GM_openInTab(event.detail, { active: false, insert: true });
        });
        return;
    }

    const params = new URLSearchParams(location.search);

    // ---------- 1) Tarifi gönder (tsauto=1) ----------
    // ChatGPT adresten ?q= kısmını sonradan siler, o yüzden sayfa açılır açılmaz bakılır.
    // Sayfa tam hazır olmadan basılan "Gönder" yok sayılıyor: tarif gidene kadar tekrar bas.
    // Arka sekmede ChatGPT geç yüklenebiliyor (tarayıcı arka sekmeyi yavaşlatıyor): 5 dk boyunca dener,
    // sekmeye geçince de hemen bakar.
    if (params.has('tsauto')) {
        const started = Date.now();
        let lastClick = 0;
        let done = false;
        const trySend = () => {
            if (done) return;
            if (Date.now() - started > 5 * 60 * 1000) return stop(); // 5 dk içinde olmazsa vazgeç
            if (location.pathname.startsWith('/c/')) return stop(); // gönderildi
            const box = document.querySelector('#prompt-textarea, .ProseMirror[contenteditable="true"]');
            if (!box) return;
            if (!box.textContent.trim()) {
                if (lastClick) stop(); // bastıktan sonra kutu boşaldı: gönderildi
                return;
            }
            const send = document.querySelector('button[data-testid="send-button"], #composer-submit-button')
                || box.closest('form')?.querySelector('button[type="submit"]');
            if (!send || send.disabled || Date.now() - lastClick < 1500) return;
            if (Date.now() - started < 1500) return; // ilk 1,5 sn sayfanın oturmasını bekle
            lastClick = Date.now();
            send.click();
        };
        const timer = setInterval(trySend, 300);
        const onShow = () => { if (!document.hidden) setTimeout(trySend, 300); };
        document.addEventListener('visibilitychange', onShow);
        function stop() {
            done = true;
            clearInterval(timer);
            document.removeEventListener('visibilitychange', onShow);
        }
    }

    // ---------- 2) Üretilen resmi panele gönder (tsup=…) ----------
    // İş bu sekmeye özel saklanır (sessionStorage): sohbet adresi değişse de sürer.
    const KEY = 'tripspoiler-job';
    if (params.has('tsup')) {
        try {
            const json = new TextDecoder().decode(Uint8Array.from(atob(params.get('tsup')), (c) => c.charCodeAt(0)));
            sessionStorage.setItem(KEY, JSON.stringify({ ...JSON.parse(json), at: Date.now(), chat: null, sent: [] }));
        } catch {
            // bozuk iş: yok say
        }
    }
    let job;
    try {
        job = JSON.parse(sessionStorage.getItem(KEY) || 'null');
    } catch {
        job = null;
    }
    if (!job?.u || Date.now() - job.at > 6 * 3600 * 1000) return;

    const saveJob = () => sessionStorage.setItem(KEY, JSON.stringify(job));

    // "Buradayım": sekme açık olduğu sürece panele 10 sn'de bir haber ver; kapanırken "kapandı" de.
    // Böylece sekme kapatılırsa panel 6 dk beklemeden sıradakine geçer.
    const ping = (state) => {
        if (!sessionStorage.getItem(KEY)) return; // iş bitti
        const body = new FormData();
        body.append('alive', state);
        GM_xmlhttpRequest({ method: 'POST', url: job.u, data: body, headers: { Accept: 'application/json' } });
    };
    ping('1');
    setInterval(() => ping('1'), 10000);
    window.addEventListener('pagehide', () => ping('closed'));

    // Sağ altta küçük bilgi kutusu
    let note;
    const say = (text, tone = 'info') => {
        if (!document.body) return;
        if (!note) {
            note = document.createElement('div');
            note.style.cssText = 'position:fixed;right:20px;bottom:90px;z-index:2147483647;max-width:340px;padding:12px 16px;border-radius:14px;font:600 14px/1.4 system-ui,sans-serif;color:#fff;box-shadow:0 10px 30px rgba(0,0,0,.35)';
            document.body.append(note);
        }
        note.style.background = tone === 'ok' ? '#059669' : tone === 'error' ? '#dc2626' : '#1e3a8a';
        note.textContent = text + ' (betik ' + (typeof GM_info !== 'undefined' ? GM_info.script.version : '?') + ')';
    };

    const busy = () => document.querySelector('button[data-testid="stop-button"], button[aria-label*="Stop" i], button[aria-label*="Durdur" i]')
        || /Görsel oluşturuluyor|Görüntü oluşturuluyor|Creating image|Generating image/i.test(document.querySelector('main')?.innerText || '');

    // Üretilen resim: alt "Oluşturulan görsel 1" / "Generated image 1", adresi sayfaya gömülü (blob:)
    // Sadece bu sohbette, son isteğimizden SONRA gelen cevaplardaki resimler (sayfadaki eski/önerilen resimler değil).
    // Tarif gönderilmeden önce sayfada duran resimler de hiç sayılmaz (before).
    const before = new Set();
    const candidates = () => {
        const turns = [...document.querySelectorAll('main article, main [data-testid^="conversation-turn"]')];
        let scope = [];
        if (turns.length) {
            const lastUser = turns.map((turn) => !!turn.querySelector('[data-message-author-role="user"]')).lastIndexOf(true);
            if (lastUser < 0) return [];
            scope = turns.slice(lastUser + 1).flatMap((turn) => [...turn.querySelectorAll('img')]);
        } else {
            scope = [...document.querySelectorAll('main img')];
        }
        return scope.filter((img) => img.complete && img.naturalWidth >= 700
            && (/oluşturulan görsel|generated image|görsel|image/i.test(img.alt) || /^blob:|estuary|oaiusercontent/i.test(img.currentSrc || img.src)));
    };
    const images = () => candidates().filter((img) => !before.has(img.currentSrc || img.src));

    // Bütün sekmeler ortak: son 6 saatte panele giden resimlerin parmak izi. Aynı resim başka bir konuya bir daha gitmez.
    const SENT = 'tripspoiler-sent-prints';
    const recentPrints = () => {
        try {
            return (GM_getValue(SENT, []) || []).filter((entry) => Date.now() - entry.at < 6 * 3600 * 1000);
        } catch {
            return [];
        }
    };
    const rememberPrint = (print) => {
        try {
            GM_setValue(SENT, [...recentPrints(), { print, u: job.u.split('?')[0], at: Date.now() }].slice(-300));
        } catch {
            // saklanamadı: sadece bu sekmedeki kontrol kalır
        }
    };
    const sameAsOther = (print) => {
        const mine = job.u.split('?')[0];
        return recentPrints().some((entry) => entry.u !== mine && similar(entry.print, print));
    };
    // 8×8 parmak izleri neredeyse aynıysa (sıkıştırma farkı) aynı resim say
    const similar = (a, b) => {
        if (a.length !== b.length) return false;
        let diff = 0;
        for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) diff++;
        return diff <= a.length * 0.08;
    };

    const request = (options) => new Promise((resolve, reject) => GM_xmlhttpRequest({ ...options, onload: resolve, onerror: reject, ontimeout: reject }));

    // Resmin kendisi (ekrandaki çizim değil): arkadaki sekmede Chrome resmi çizmediği için ekrandan alınca siyah çıkıyordu
    async function bitmapOf(img) {
        try {
            const blob = await (await fetch(img.currentSrc || img.src)).blob();
            return await createImageBitmap(blob);
        } catch {
            await img.decode().catch(() => {});
            return await createImageBitmap(img);
        }
    }

    // 8×8 küçük kopya: parmak izi (aynı resim iki kez gitmesin) ve parlaklık (siyah/boş resim gitmesin)
    function probe(bitmap) {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 8;
        const context = canvas.getContext('2d');
        context.drawImage(bitmap, 0, 0, 8, 8);
        const data = [...context.getImageData(0, 0, 8, 8).data];
        let light = 0;
        for (let i = 0; i < data.length; i += 4) light += (data[i] + data[i + 1] + data[i + 2]) / 3 * (data[i + 3] / 255);
        return { print: data.map((v) => v >> 4).join(''), light: light / 64 };
    }

    // Resmi panelin istediği boyuta getir: oranı tutmayan kenarlar ortadan kırpılır
    async function fit(image) {
        const scale = Math.max(job.w / image.width, job.h / image.height);
        const canvas = document.createElement('canvas');
        canvas.width = job.w;
        canvas.height = job.h;
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, (job.w - image.width * scale) / 2, (job.h - image.height * scale) / 2, image.width * scale, image.height * scale);
        return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
    }

    // Kaydettikten sonra: ChatGPT sohbetini sil (geçmiş kalabalık olmasın) ve sekmeyi kapat.
    // ChatGPT'nin kendi "Sil" düğmesinin yaptığı gibi sohbet gizlenir (is_visible: false).
    // Hata durumunda sohbet henüz kaydedilmemiş olabiliyor ("Bu konuşmaya erişimin yok"): birkaç kez dener,
    // olmazsa da sekmeyi kapatır (hata sekmesi açık kalmasın).
    async function hide(id) {
        const session = await (await fetch('https://chatgpt.com/api/auth/session', { credentials: 'include' })).json();
        const response = await fetch('https://chatgpt.com/backend-api/conversation/' + id, {
            method: 'PATCH',
            credentials: 'include',
            headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + session.accessToken },
            body: JSON.stringify({ is_visible: false }),
        });
        if (!response.ok) throw new Error('ChatGPT ' + response.status);
    }
    async function cleanUp(failText = '✓ Resim panele kaydedildi, ama sohbet silinemedi', closeAnyway = false) {
        let lastError = null;
        for (let attempt = 0; attempt < 5; attempt++) {
            const id = location.pathname.match(/^\/c\/([\w-]+)/)?.[1];
            try {
                if (!id) throw new Error('sohbet bulunamadı');
                await hide(id);
                sessionStorage.removeItem(KEY);
                window.close();
                return;
            } catch (error) {
                lastError = error;
                await new Promise((resolve) => setTimeout(resolve, 3000));
            }
        }
        if (closeAnyway) {
            sessionStorage.removeItem(KEY);
            window.close();
        }
        say(failText + ' (' + (lastError?.message || 'hata') + '). Sekmeyi kendin kapatabilirsin.', 'error');
    }

    // ChatGPT resim yerine hata yazdı (ör. "rate limit", "couldn't generate"): panele bildir, sohbeti sil, sekmeyi kapat.
    // Panel düğmesi kırmızı olur; tekrar basınca yeniden dener.
    const ERROR_TEXT = /rate limit|limit has been reached|couldn.t generate|could not generate|can.t generate|cannot generate|unable to generate|wasn.t able to generate|was not able to generate|try again later|please wait|something went wrong|content polic|polic(y|ies)|violate|içerik politika|politikalarımız|ihlal edebilir|ihlal ediyor|oluşturamadım|üretemedim|sınır(ına)? (ulaş|doldu)|daha sonra tekrar dene|bir hata oluştu/i;
    let failing = false;
    async function fail(reason) {
        if (failing) return;
        failing = true;
        say('ChatGPT hata verdi: ' + reason + '. Panele bildiriliyor, sohbet siliniyor…', 'error');
        try {
            const body = new FormData();
            body.append('error', reason);
            await request({ method: 'POST', url: job.u, data: body, headers: { Accept: 'application/json' } });
        } catch {
            // panel 6 dk sonra kendisi vazgeçer
        }
        setTimeout(() => cleanUp('ChatGPT hata verdi, panele bildirildi ama sohbet silinemedi', true), 1500);
    }
    // Açılışta birkaç saniye görünüp kaybolan kırmızı uyarı ("limitine ulaştın" vb.): görünür görünmez yakala
    const LIMIT_TEXT = /limit(ine|e)? ulaşt|sınır(ına|a) ulaşt|reached (your|the|our)?.{0,40}limit|rate limit|too many requests|çok fazla istek/i;
    new MutationObserver((records) => {
        if (failing) return;
        for (const record of records) {
            for (const node of record.addedNodes) {
                const element = node.nodeType === 1 ? node : node.parentElement;
                if (!element || element.closest('[data-message-author-role="user"], #prompt-textarea, .ProseMirror')) continue;
                const text = (element.textContent || '').trim();
                if (text && text.length < 400 && LIMIT_TEXT.test(text)) {
                    document.querySelector('button[data-testid="stop-button"]')?.click();
                    return fail('ChatGPT sınırı: ' + text.slice(0, 140));
                }
            }
        }
    }).observe(document.documentElement, { childList: true, subtree: true, characterData: true });

    const lastAnswer = () => [...document.querySelectorAll('[data-message-author-role="assistant"]')].pop();

    let uploading = false;
    const tries = new Map(); // resim adresi → deneme sayısı (henüz hazır değilse)
    async function upload(img, src) {
        uploading = true;
        try {
            const bitmap = await bitmapOf(img);
            const { print, light } = probe(bitmap);
            if (job.sent.includes(print)) return tries.set(src, 99); // bu resim zaten gitti
            if (sameAsOther(print)) { // başka bir konuya giden resmin aynısı: gönderme, hata say
                tries.set(src, 99);
                return fail('Sayfada eski bir resim bulundu (başka konuya giden resmin aynısı), gönderilmedi');
            }
            if (light < 12) { // siyah / boş: resim daha hazır değil, biraz sonra yeniden bak
                const n = (tries.get(src) || 0) + 1;
                tries.set(src, n);
                if (n >= 6) say('Resim boş (siyah) göründü, gönderilmedi. Bu sekmeye tıklayıp birkaç saniye bekle ya da resmi kopyalayıp panelde "Kopyaladığın resmi kaydet"e bas.', 'error');
                return;
            }
            say('Resim panele gönderiliyor…');
            const file = await fit(bitmap);
            if (!file) throw new Error('Resim okunamadı');
            const body = new FormData();
            body.append('image', new File([file], 'chatgpt.jpg', { type: 'image/jpeg' }));
            const response = await request({ method: 'POST', url: job.u, data: body, headers: { Accept: 'application/json' } });
            if (response.status === 403) throw new Error('Bağlantının süresi dolmuş; panelden düğmeye yeniden bas');
            if (response.status < 200 || response.status >= 300) throw new Error('Panel kaydetmedi (' + response.status + ')');
            job.sent.push(print);
            rememberPrint(print);
            tries.set(src, 99);
            saveJob();
            say('✓ Resim panele kaydedildi' + (job.t ? ': ' + job.t : '') + '. Sohbet siliniyor, sekme kapanacak…', 'ok');
            setTimeout(cleanUp, 2500);
        } catch (error) {
            tries.set(src, 99); // aynı resmi tekrar tekrar deneme
            say('Resim gönderilemedi: ' + (error?.message || 'bilinmeyen hata') + '. Resmi kopyalayıp panelde "Kopyaladığın resmi kaydet"e bas.', 'error');
        } finally {
            uploading = false;
        }
    }

    // Bu sekmede çizim başlayıp bittikten sonraki yeni resim: aynı resim ≈6 sn değişmeden durunca gönder.
    // (Sohbet adresine bakılmaz: ChatGPT çizim sırasında adresi değiştirebiliyor.)
    let seenBusy = false;
    let busySince = 0;
    let last = '';
    let stable = 0;
    let missing = 0;
    setInterval(() => {
        if (Date.now() - job.at > 6 * 3600 * 1000 || uploading || failing) return;
        if (!seenBusy) candidates().forEach((img) => before.add(img.currentSrc || img.src)); // tarif çizilmeye başlamadan önce duranlar
        if (!location.pathname.startsWith('/c/')) return;
        if (busy()) {
            busySince = busySince || Date.now();
            // ChatGPT takıldı (4 dk'dır düşünüyor, resim yok): hata say, sohbeti sil, sekmeyi kapat
            if (Date.now() - busySince > 4 * 60 * 1000 && !images().length) {
                document.querySelector('button[data-testid="stop-button"]')?.click();
                return fail('ChatGPT takıldı, 4 dakikada resim üretmedi');
            }
            seenBusy = true;
            stable = 0;
            missing = 0;
            say('Resim bitince panele kendiliğinden kaydedilecek.');
            return;
        }
        const newest = images().pop();
        const answer = lastAnswer();
        // Resim yok, ChatGPT yazıyla cevap verdi: hata yazısıysa hemen, değilse ≈30 sn sonra hata say
        if (!newest && answer && !answer.querySelector('img')) {
            const text = (answer.innerText || '').trim();
            missing++;
            // tüm cevap gider (ör. "Limit 6 saat 35 dakika sonra yenilenecek"): panel ne kadar bekleyeceğini buradan okur
            if (text && ERROR_TEXT.test(text) && missing >= 2) return fail(text.replace(/\s+/g, ' ').slice(0, 300));
            if (text && missing >= 20) return fail('Resim üretmedi: ' + text.split('\n')[0].slice(0, 120));
            return;
        }
        if (!seenBusy) return;
        if (!newest) {
            // ChatGPT reddetti (ör. "içerik politikalarımızı ihlal edebilir"): cevapta küçük bir resim kalıntısı olsa da hata say
            const refusal = (answer?.innerText || '').trim();
            if (refusal && ERROR_TEXT.test(refusal) && missing >= 1) return fail(refusal.replace(/\s+/g, ' ').slice(0, 300));
            if (++missing === 10) say('Resim bulunamadı. Resmi kopyalayıp panelde "Kopyaladığın resmi kaydet"e bas.', 'error');
            return;
        }
        const src = newest.currentSrc || newest.src;
        if ((tries.get(src) || 0) >= 6) return; // gitti ya da vazgeçildi
        stable = src === last ? stable + 1 : 0;
        last = src;
        if (stable >= 4) upload(newest, src); // ≈6 sn değişmeden durunca (ara hâller gitmesin)
    }, 1500);
})();
