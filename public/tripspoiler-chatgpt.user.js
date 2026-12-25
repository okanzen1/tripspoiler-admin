// ==UserScript==
// @name         TripSpoiler - ChatGPT otomatik gönder
// @description  Paneldeki "resim üret" düğmesinin açtığı tarifi ChatGPT'de, Gemini'de ya da Google AI Mode'da kendiliğinden gönderir (Google Flow'da tarifi yazar, Enter'a sen basarsın); resim bitince panele kendisi kaydeder (sadece panelin açtığı sekmelerde).
// @version      7.3
// @match        https://chatgpt.com/*
// @match        https://gemini.google.com/*
// @match        https://flow.google.com/*
// @match        https://www.google.com/search*
// @match        https://admin.tripspoiler.com/*
// @match        http://127.0.0.1:8003/*
// @match        http://localhost:8003/*
// @run-at       document-start
// @grant        GM_xmlhttpRequest
// @grant        GM_openInTab
// @grant        window.close
// @grant        GM_setClipboard
// @grant        GM_notification
// @grant        window.focus
// @grant        unsafeWindow
// @connect      admin.tripspoiler.com
// @connect      127.0.0.1
// @connect      localhost
// @connect      chatgpt.com
// @connect      oaiusercontent.com
// @connect      googleusercontent.com
// @connect      gemini.google.com
// @connect      flow.google.com
// @connect      flow-content.google
// @updateURL    https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// @downloadURL  https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// ==/UserScript==

(function () {
    // 7.0: Google Arama'daki AI Mode (www.google.com/search?udm=50). Betik orada SADECE panelin açtığı sekmede çalışır;
    // kullanıcının kendi Google aramalarına hiç dokunmaz.
    if (location.hostname === 'www.google.com') {
        const own = /[?&](tsup|tsauto)=/.test(location.search) || !!sessionStorage.getItem('tripspoiler-job');
        if (!own) return;
    }
    const SITE = location.hostname === 'chatgpt.com' ? 'chatgpt' : location.hostname === 'gemini.google.com' ? 'gemini' : location.hostname === 'flow.google.com' ? 'flow' : location.hostname === 'www.google.com' ? 'aimode' : null;
    const NAME = { chatgpt: 'ChatGPT', gemini: 'Gemini', flow: 'Flow', aimode: 'AI Mode' }[SITE];

    // ---------- 0) Panelde: "resim üret" ChatGPT'yi / Gemini'yi arka sekmede açsın (panel önde kalır) ----------
    if (!SITE) {
        document.documentElement.dataset.tsHelper = GM_info.script.version; // panel betiğin kurulu olduğunu görsün
        document.addEventListener('tripspoiler-open', (event) => {
            if (typeof event.detail === 'string' && /^https:\/\/(chatgpt\.com|gemini\.google\.com|flow\.google\.com|www\.google\.com\/search)/.test(event.detail)) {
                // 6.8: HİÇBİR araç öne açılmaz (kullanıcı başka ekranda / başka sekmede yazarken çekip almasın).
                // Hepsi arka sekmede açılır; Gemini arkadayken de üretsin diye o sekmede "ekrandasın" denir (aşağıda).
                // Flow'da Enter'a kullanıcı basar: ses + bildirim gelir, bildirime tıklayınca Flow sekmesine gidilir.
                GM_openInTab(event.detail, { active: false, insert: false });
                // Flow'da Enter'a kullanıcı basacak: sesli haber ver. Ses panelden çalınır (Flow sekmesi yeni açıldığı için
                // Chrome orada sesi engelliyor; panelde daha önce tıklandığı için çalabiliyor).
                if (/^https:\/\/flow\.google\.com\//.test(event.detail)) setTimeout(() => panelDing(), 2500);
            }
        });
        function panelDing() {
            try {
                const audio = new (window.AudioContext || window.webkitAudioContext)();
                const beep = (at, freq) => {
                    const osc = audio.createOscillator();
                    const gain = audio.createGain();
                    osc.frequency.value = freq;
                    gain.gain.setValueAtTime(0.0001, audio.currentTime + at);
                    gain.gain.exponentialRampToValueAtTime(0.5, audio.currentTime + at + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + at + 0.35);
                    osc.connect(gain).connect(audio.destination);
                    osc.start(audio.currentTime + at);
                    osc.stop(audio.currentTime + at + 0.4);
                };
                audio.resume().catch(() => {});
                beep(0, 880);
                beep(0.45, 1175);
                beep(0.9, 1568);
                setTimeout(() => audio.close().catch(() => {}), 2000);
            } catch {
                // ses çalınamazsa bildirim yeter
            }
        }
        return;
    }

    // ---------- Site farkları: ChatGPT ile Gemini'nin düğmeleri, adresleri, cevap kutuları ----------
    const gemini = SITE === 'gemini';
    // Google Flow: "Oluşturmaya başla"ya ve Enter'a sadece gerçek bir insan basabiliyor (Google'ın robot kontrolü; betiğin
    // tıklamasını yok sayıyor). Betik tarifi kutuya yazar ve panoya kopyalar, Enter'a kullanıcı basar; gerisi otomatik.
    const flow = SITE === 'flow';
    // AI Mode: tarif adresle (q=) gider, Google kendisi gönderir; betik sadece resmi alır, kaydeder, sohbeti siler.
    const aimode = SITE === 'aimode';
    const S = aimode ? {
        box: 'ts-none-box',
        send: null,
        stop: null,
        user: 'ts-none-user',
        answer: 'ts-none-answer',
        input: 'textarea',
        chatId: () => 'aimode', // AI Mode adresinde sohbet numarası yok: sekme tek sohbettir
        busyText: /$^/,
    } : flow ? {
        box: '.ProseMirror[contenteditable="true"]',
        send: null, // betik basamaz
        stop: null,
        user: 'flow-none-user',
        answer: 'flow-none-answer', // Flow yazıyla cevap verse de resim bekler; 4 dk'da resim yoksa hata
        input: '.ProseMirror',
        chatId: () => location.pathname.match(/\/project\/([\w-]{8,})/)?.[1] || null,
        busyText: /$^/,
    } : gemini ? {
        box: 'rich-textarea .ql-editor[contenteditable="true"], .ql-editor[contenteditable="true"], div[contenteditable="true"][role="textbox"]',
        send: 'button.send-button:not(.stop), button[aria-label="Send message"], button[aria-label="Mesaj gönder"], button[aria-label*="Gönder" i]:not([aria-label*="Durdur" i])',
        stop: 'button.send-button.stop, button[aria-label*="Stop" i], button[aria-label*="Durdur" i]',
        user: 'user-query, .user-query-container',
        answer: 'model-response',
        input: 'rich-textarea, .ql-editor',
        chatId: () => location.pathname.match(/\/app\/([\w-]{6,})/)?.[1] || null,
        busyText: /Creating your image|Generating your image|resminiz oluşturuluyor|görseliniz oluşturuluyor|Görsel oluşturuluyor|Görüntü oluşturuluyor|Resim oluşturuluyor/i,
    } : {
        box: '#prompt-textarea, .ProseMirror[contenteditable="true"]',
        send: 'button[data-testid="send-button"], #composer-submit-button',
        stop: 'button[data-testid="stop-button"], button[aria-label*="Stop" i], button[aria-label*="Durdur" i]',
        user: '[data-message-author-role="user"]',
        answer: '[data-message-author-role="assistant"]',
        input: '#prompt-textarea, .ProseMirror',
        chatId: () => location.pathname.match(/(?:^|\/)c\/([\w-]+)/)?.[1] || null, // proje içindeki sohbet de: /g/…/c/…
        busyText: /Görsel oluşturuluyor|Görüntü oluşturuluyor|Creating image|Generating image/i,
    };
    const inChat = () => !!S.chatId();

    const params = new URLSearchParams(location.search);

    // 6.8: panelin açtığı sekme arkada dursa da sayfa kendini "ekranda" sansın (Gemini arka sekmede üretmiyordu;
    // eskiden bu yüzden öne açılıyordu ve kullanıcıyı yazdığı yerden çekip alıyordu). Sadece panelin açtığı sekmelerde.
    if (params.has('tsauto') || params.has('tsup') || sessionStorage.getItem('tripspoiler-job') || sessionStorage.getItem('tripspoiler-send')) {
        try {
            const page = typeof unsafeWindow !== 'undefined' ? unsafeWindow : window;
            const proto = page.Document.prototype;
            const realHidden = Object.getOwnPropertyDescriptor(proto, 'hidden')?.get;
            const reallyHidden = () => { try { return !!realHidden?.call(page.document); } catch { return false; } };
            // 6.9: "ekrandasın" demek yetmiyor: Chrome arka sekmede ekran çizimini (requestAnimationFrame) hiç çalıştırmıyor,
            // Gemini cevabı/resmi ekrana koymak için bunu bekleyip takılıyordu (sekmeye tıklayınca yürüyordu).
            // Sekme gerçekten arkadayken çizim sırası zamanlayıcıyla yürütülür; öndeyken Chrome'un kendisi kullanılır.
            const realRaf = page.requestAnimationFrame.bind(page);
            const realCancel = page.cancelAnimationFrame.bind(page);
            const fake = new Map();
            let fakeId = 1e9;
            page.requestAnimationFrame = function (callback) {
                if (!reallyHidden()) return realRaf(callback);
                const id = ++fakeId;
                fake.set(id, page.setTimeout(() => { fake.delete(id); callback(page.performance.now()); }, 16));
                return id;
            };
            page.cancelAnimationFrame = function (id) {
                if (fake.has(id)) { page.clearTimeout(fake.get(id)); fake.delete(id); return; }
                realCancel(id);
            };
            // Arka sekmede "tembel" (lazy) resimler hiç yüklenmiyor: hepsi hemen yüklensin
            const eager = (root) => root.querySelectorAll?.('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
            new MutationObserver((records) => {
                for (const record of records) for (const node of record.addedNodes) {
                    if (node.nodeType !== 1) continue;
                    if (node.tagName === 'IMG' && node.loading === 'lazy') node.loading = 'eager';
                    else eager(node);
                }
            }).observe(document.documentElement, { childList: true, subtree: true });
            // Chrome uzun süre arkada kalan sekmeyi donduruyor; kilit tutan sekmeyi dondurmaz
            try { navigator.locks?.request('tripspoiler-keep-awake', () => new Promise(() => {})); } catch { /* yok say */ }
            // 7.1: asıl fren: sekme birkaç dakika arkada kalınca Chrome bütün zamanlayıcıları DAKİKADA BİRE düşürüyor
            // ("intensive throttling"); betik resmi alıp kaydedemiyor, panel sekmeyi sustu sanıyordu (tıklayınca yürüyordu).
            // Chrome bu freni açık bir WebRTC veri kanalı olan sayfaya uygulamaz: sayfanın içinde kendi kendine bağlanan
            // sessiz bir kanal açılır. Dışarıya hiçbir şey gitmez (ICE sunucusu yok, kamera/mikrofon yok), sekme öne gelmez.
            try {
                const RTC = page.RTCPeerConnection || window.RTCPeerConnection;
                if (RTC) {
                    const a = new RTC({ iceServers: [] });
                    const b = new RTC({ iceServers: [] });
                    a.onicecandidate = (event) => { if (event.candidate) b.addIceCandidate(event.candidate).catch(() => {}); };
                    b.onicecandidate = (event) => { if (event.candidate) a.addIceCandidate(event.candidate).catch(() => {}); };
                    const channel = a.createDataChannel('tripspoiler-keep-awake');
                    b.ondatachannel = (event) => { event.channel.onmessage = () => {}; };
                    channel.onopen = () => setInterval(() => { try { channel.send('.'); } catch { /* kapandı */ } }, 20 * 1000);
                    (async () => {
                        await a.setLocalDescription(await a.createOffer());
                        await b.setRemoteDescription(a.localDescription);
                        await b.setLocalDescription(await b.createAnswer());
                        await a.setRemoteDescription(b.localDescription);
                    })().catch(() => {});
                    page.__tripspoilerKeepAwake = [a, b, channel]; // çöpe gitmesin
                }
            } catch { /* yok say */ }
            Object.defineProperty(proto, 'hidden', { get: () => false, configurable: true });
            Object.defineProperty(proto, 'visibilityState', { get: () => 'visible', configurable: true });
            Object.defineProperty(proto, 'webkitHidden', { get: () => false, configurable: true });
            proto.hasFocus = () => true;
            const swallow = (event) => event.stopImmediatePropagation();
            page.document.addEventListener('visibilitychange', swallow, true);
            page.document.addEventListener('webkitvisibilitychange', swallow, true);
            page.addEventListener('blur', swallow, true);
            page.addEventListener('pagehide', (event) => { if (event.persisted) swallow(event); }, true);
        } catch {
            // olmazsa da iş yürür; Gemini arkada yavaş kalabilir
        }
    }
    // Gemini adresten tarif almaz: panel tarifi tsq ile yollar. Gemini adresi değiştirebildiği için hemen saklanır.
    if ((gemini || flow) && params.has('tsauto')) {
        sessionStorage.setItem('tripspoiler-send', JSON.stringify({ q: params.get('tsq') || '', at: Date.now() }));
    }
    let send = null;
    if (gemini || flow) {
        try {
            send = JSON.parse(sessionStorage.getItem('tripspoiler-send') || 'null');
        } catch {
            send = null;
        }
        if (send && Date.now() - send.at > (flow ? 15 : 5) * 60 * 1000) send = null;
    } else if (params.has('tsauto') && !aimode) { // AI Mode tarifi adresten kendisi gönderir
        send = { q: params.get('q') || '' };
    }

    // ---------- 1) Tarifi gönder (tsauto=1) ----------
    // ChatGPT adresten ?q= kısmını sonradan siler, o yüzden sayfa açılır açılmaz bakılır.
    // Sayfa tam hazır olmadan basılan "Gönder" yok sayılıyor: tarif gidene kadar tekrar bas.
    // Arka sekmede ChatGPT geç yüklenebiliyor (tarayıcı arka sekmeyi yavaşlatıyor): 5 dk boyunca dener,
    // sekmeye geçince de hemen bakar.
    if (send) {
        const started = Date.now();
        let lastClick = 0;
        let done = false;
        // Panelin gönderdiği tarif (adresteki q=). ChatGPT kutuya bunun yerine eski bir taslağı (ör. önceki resmin tarifi)
        // koyabiliyor: göndermeden önce kutudaki yazı bununla aynı mı bakılır, değilse silinip doğrusu yazılır.
        const wanted = send.q;
        const flat = (text) => (text || '').replace(/\s+/g, '');
        let fixes = 0;
        const putWanted = (box) => {
            box.focus();
            document.execCommand('selectAll', false);
            document.execCommand('delete', false);
            document.execCommand('insertText', false, wanted);
            fixes++;
        };
        const trySend = () => {
            if (done) return;
            if (Date.now() - started > (flow ? 15 : 5) * 60 * 1000) return stop(); // 5 dk içinde olmazsa vazgeç (Flow: kullanıcıyı 15 dk bekler)
            if (inChat()) return stop(); // gönderildi
            const box = document.querySelector(S.box);
            if (!box) return;
            if (!box.textContent.trim()) {
                if (lastClick) return stop(); // bastıktan sonra kutu boşaldı: gönderildi
                if (wanted && Date.now() - started > 1500 && fixes < 10) putWanted(box); // ChatGPT tarifi koymadı: biz yazarız
                return;
            }
            if (!lastClick && wanted && flat(box.innerText) !== flat(wanted)) {
                // kutuda başka (eski) bir yazı var: asla onu gönderme
                if (fixes < 10) putWanted(box);
                else { stop(); say(NAME + ' kutusundaki yazı panelin tarifiyle aynı değil, gönderilmedi. Kutuyu temizleyip panelden yeniden bas.', 'error'); }
                return;
            }
            if (flow) { // Flow: betik basamaz, kullanıcı basar
                if (!lastClick) {
                    lastClick = 1;
                    try { GM_setClipboard(wanted, 'text'); } catch { /* pano yoksa da olur */ }
                    box.focus();
                    flowAsk();
                }
                return;
            }
            const button = document.querySelector(S.send)
                || box.closest('form')?.querySelector('button[type="submit"]');
            if (!button || button.disabled || button.getAttribute('aria-disabled') === 'true' || Date.now() - lastClick < 1500) return;
            if (Date.now() - started < 1500) return; // ilk 1,5 sn sayfanın oturmasını bekle
            lastClick = Date.now();
            button.click();
        };
        // Flow: büyük, göze batan "Enter'a bas" kutusu (proje açılınca kaybolur)
        let ask = null;
        function flowAsk() {
            if (ask || !document.body) return;
            ask = document.createElement('div');
            ask.style.cssText = 'position:fixed;left:50%;top:24px;transform:translateX(-50%);z-index:2147483647;max-width:560px;padding:16px 22px;border-radius:16px;background:#7c3aed;color:#fff;font:600 16px/1.45 system-ui,sans-serif;box-shadow:0 12px 40px rgba(0,0,0,.45);text-align:center';
            ask.textContent = 'TripSpoiler: tarif kutuya yazıldı (panoda da var). Kutuya tıklayıp Enter\'a bas. Resim gelince panele kendiliğinden kaydedilir, sekme kapanır.';
            document.body.append(ask);
            ding();
            // Bildirime tıklayınca bu Flow sekmesine gidilir (sekme kendiliğinden öne gelmez)
            try {
                GM_notification({ title: 'TripSpoiler · Flow', text: 'Flow hazır: tarif kutuda. Tıkla, sekmeye git, Enter\'a bas.', silent: false, timeout: 20000, onclick: () => { try { window.focus(); } catch { /* yok say */ } } });
            } catch {
                // bildirim izni yoksa
            }
        }
        // Flow açıldı, Enter bekleniyor: sesli haber ver. Tarayıcı sayfanın kendi sesini engelleyebildiği için
        // hem kısa bir "dıt dıt" çalınır hem de sistem bildirimi (Mac bildirim sesiyle) gösterilir.
        function ding() {
            try {
                const audio = new (window.AudioContext || window.webkitAudioContext)();
                const beep = (at, freq) => {
                    const osc = audio.createOscillator();
                    const gain = audio.createGain();
                    osc.frequency.value = freq;
                    gain.gain.setValueAtTime(0.0001, audio.currentTime + at);
                    gain.gain.exponentialRampToValueAtTime(0.4, audio.currentTime + at + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + at + 0.35);
                    osc.connect(gain).connect(audio.destination);
                    osc.start(audio.currentTime + at);
                    osc.stop(audio.currentTime + at + 0.4);
                };
                audio.resume().catch(() => {});
                beep(0, 880);
                beep(0.45, 1175);
            } catch {
                // ses çalınamazsa bildirim yeter
            }
        }
        const timer = setInterval(trySend, 300);
        const onShow = () => { if (!document.hidden) setTimeout(trySend, 300); };
        document.addEventListener('visibilitychange', onShow);
        function stop() {
            done = true;
            ask?.remove();
            sessionStorage.removeItem('tripspoiler-send');
            clearInterval(timer);
            document.removeEventListener('visibilitychange', onShow);
        }
    }

    // Flow: betik "İndir"e basarak büyük resmi alır; Flow'un bilgisayara indirdiği kopya engellenir (İndirilenler dolmasın).
    // Sadece betik İndir'e bastığı anda (flowGrab) engellenir; kullanıcının kendi indirmesine dokunulmaz.
    let flowGrab = 0;
    if (flow) {
        try {
            const page = typeof unsafeWindow !== 'undefined' ? unsafeWindow : window;
            const original = page.HTMLAnchorElement.prototype.click;
            page.HTMLAnchorElement.prototype.click = function () {
                if (this.download && Date.now() - flowGrab < 20000) return undefined;
                return original.apply(this, arguments);
            };
        } catch {
            // engellenemezse resim İndirilenler'e de düşer; iş yine yürür
        }
    }

    // ---------- 2) Üretilen resmi panele gönder (tsup=…) ----------
    // İş bu sekmeye özel saklanır (sessionStorage): sohbet adresi değişse de sürer.
    const KEY = 'tripspoiler-job';
    if (params.has('tsup')) {
        try {
            const json = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(params.get('tsup')), (c) => c.charCodeAt(0))));
            const old = JSON.parse(sessionStorage.getItem(KEY) || 'null');
            // Gemini adresteki tsup'u silmez: sayfa yenilenince aynı iş baştan başlamasın (resim iki kez gitmesin)
            // AI Mode: tarif saklanır (hata yazısını tariften ayırmak ve silinecek sohbeti tanımak için)
            if (!old || old.u !== json.u) sessionStorage.setItem(KEY, JSON.stringify({ ...json, ...(aimode ? { q: params.get('q') || '' } : {}), at: Date.now(), chat: null, sent: [] }));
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

    // "Buradayım": sekme açık olduğu sürece panele 20 sn'de bir haber ver; kapanırken "kapandı" de.
    // Böylece sekme kapatılırsa panel 6 dk beklemeden sıradakine geçer.
    // 7.3 (2026-12-25): 10 sn → 20 sn ve iş 25 dakikayı geçince hiç (panel en geç 20 dk sonra sıradakine geçmiş olur).
    // Eskiden takılıp açık kalan sekme 6 saat boyunca 10 sn'de bir haber veriyordu: tek bir resim adresine günde
    // 2.000–3.000 istek, panelin işlemcisini dolduran isteklerin başında buydu.
    const PING_FOR = 25 * 60 * 1000;
    const ping = (state) => {
        if (!sessionStorage.getItem(KEY)) return; // iş bitti
        if (state !== 'closed' && Date.now() - job.at > PING_FOR) return; // çok eski iş: panel çoktan vazgeçti
        const body = new FormData();
        body.append('alive', state);
        body.append('engine', SITE);
        GM_xmlhttpRequest({ method: 'POST', url: job.u, data: body, headers: { Accept: 'application/json' } });
    };
    ping('1');
    const pinger = setInterval(() => (Date.now() - job.at > PING_FOR ? clearInterval(pinger) : ping('1')), 20000);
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

    // Flow: proje açıldıktan sonra resim gelene kadar "çalışıyor" sayılır
    // 6.7: düğmeye bakmak yetiyorsa yazıya hiç bakılmaz; bakılırsa da textContent (innerText bütün sayfayı yeniden ölçüp donduruyordu)
    const busy = (shown = images()) => ((flow || aimode) ? inChat() && !shown.length : !!(document.querySelector(S.stop)
        || S.busyText.test(document.querySelector('main')?.textContent || '')));

    // Üretilen resim. ChatGPT: alt "Oluşturulan görsel 1" / "Generated image 1", adresi sayfaya gömülü (blob:).
    // Gemini: cevabın içindeki büyük resim (googleusercontent ya da blob:)
    // Flow: kitaplıktaki resim kutuları (her biri data-media-id taşır; ekrandaki 512 px, büyüğü "İndir" ile alınır)
    // AI Mode: üretilen resim alt="Yapay zekayla üretilmiş görüntü" / "AI-generated image" (data: adresli, 1344 px).
    // Altındaki "ilham için gerçek fotoğraflar" başka alt yazılı ve küçük: onlar ASLA alınmaz.
    // Aynı resmin bir de lens.usercontent kopyası var: sayfaya gömülü (data:) olan tercih edilir, indirmesi sorunsuz.
    const aiImages = () => {
        const all = [...document.querySelectorAll('img')].filter((img) => img.complete && img.naturalWidth >= 800
            && /yapay zekayla (üretilmiş|oluşturulmuş)|ai[- ]generated|generated (by|with) ai/i.test(img.alt || ''));
        const inline = all.filter((img) => /^(data|blob):/.test(img.currentSrc || img.src));
        return inline.length ? inline : all;
    };
    const images = () => (aimode
        ? aiImages()
        : flow
        ? [...document.querySelectorAll('flow-image-tile img[data-media-id]')].filter((img) => img.complete && img.naturalWidth >= 200)
        : gemini
        ? [...document.querySelectorAll('model-response img, generated-image img, single-image img')].filter((img) => img.complete && img.naturalWidth >= 500 && !img.closest(S.user))
        : [...document.querySelectorAll('main img')].filter((img) => img.complete && img.naturalWidth >= 700
            && (/oluşturulan görsel|generated image|görsel|image/i.test(img.alt) || /^blob:|estuary|oaiusercontent/i.test(img.currentSrc || img.src))));

    // 7.2: her isteğin süre sınırı var. Tampermonkey'in arka planı (Chrome eklentiyi uyutunca) isteği yolda kaybedebiliyor:
    // cevap hiç gelmiyordu, betik sonsuza kadar "panele gönderiliyor" deyip bekliyor, sekme kapanmıyordu.
    const request = (options, ms = 60000) => new Promise((resolve, reject) => {
        let done = false;
        let handle = null;
        const finish = (fn) => (value) => {
            if (done) return;
            done = true;
            clearTimeout(timer);
            fn(value);
        };
        const timer = setTimeout(() => {
            try { handle?.abort?.(); } catch { /* yok say */ }
            finish(reject)(new Error('panel ' + Math.round(ms / 1000) + ' sn cevap vermedi'));
        }, ms);
        try {
            handle = GM_xmlhttpRequest({ ...options, timeout: ms, onload: finish(resolve), onerror: finish(reject), ontimeout: finish(reject), onabort: finish(reject) });
        } catch (error) {
            finish(reject)(error);
        }
    });

    // Resmin kendisi (ekrandaki çizim değil): arkadaki sekmede Chrome resmi çizmediği için ekrandan alınca siyah çıkıyordu
    async function bitmapOf(img) {
        if (flow) return flowBitmap(img);
        const src = img.currentSrc || img.src;
        try {
            const blob = await (await fetch(src)).blob();
            return await createImageBitmap(blob);
        } catch {
            // Gemini resmi başka adreste (googleusercontent): sayfa okuyamaz, betik kendisi indirir
            if (/^https?:/.test(src)) {
                try {
                    const response = await request({ method: 'GET', url: src, responseType: 'blob' });
                    if (response.status >= 200 && response.status < 300 && response.response) return await createImageBitmap(response.response);
                } catch {
                    // aşağıdaki yola düş
                }
            }
            await img.decode().catch(() => {});
            return await createImageBitmap(img);
        }
    }

    // Flow'un büyük resmi (2496 px): "İndir"e basılır, Flow resmi imzalı bir adresten çeker; betik o adresi sayfanın
    // yükleme listesinden okuyup kendisi indirir.
    async function flowBitmap(img) {
        const id = img.dataset.mediaId;
        const find = () => performance.getEntriesByType('resource').map((entry) => entry.name).reverse()
            .find((name) => name.includes('flow-content.google/image/' + id));
        let url = find();
        if (!url) {
            const tile = img.closest('flow-grid-tile-container') || img.closest('flow-image-tile')?.parentElement;
            const button = tile?.querySelector('button.download-button, button[aria-label="İndir"], button[aria-label="Download"]');
            if (!button) throw new Error('Flow "İndir" düğmesi bulunamadı');
            flowGrab = Date.now();
            button.click();
            for (let i = 0; i < 40 && !url; i++) {
                await wait(500);
                url = find();
            }
        }
        if (!url) throw new Error('Flow büyük resmi vermedi');
        const response = await request({ method: 'GET', url, responseType: 'blob' });
        if (response.status < 200 || response.status >= 300 || !response.response) throw new Error('Flow resmi indirilemedi (' + response.status + ')');
        return createImageBitmap(response.response);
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

    // Resmi panelin istediği boyuta getir: oranı tutmayan kenarlar ortadan kırpılır.
    // Gemini sağ alt köşeye küçük yıldız işareti koyabiliyor: resmin sağından ve altından %4 kesilir, işaret görünmez.
    async function fit(image) {
        const trim = (gemini || aimode) ? 0.04 : 0; // AI Mode da köşeye işaret koyabilir
        const sw = image.width * (1 - trim);
        const sh = image.height * (1 - trim);
        const scale = Math.max(job.w / sw, job.h / sh);
        const canvas = document.createElement('canvas');
        canvas.width = job.w;
        canvas.height = job.h;
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, sw, sh, (job.w - sw * scale) / 2, (job.h - sh * scale) / 2, sw * scale, sh * scale);
        // toBlob arka sekmede geç dönebiliyor: 20 sn'de dönmezse resim başka yoldan (toDataURL) dosyaya çevrilir
        return new Promise((resolve) => {
            let done = false;
            const timer = setTimeout(() => {
                if (done) return;
                done = true;
                fetch(canvas.toDataURL('image/jpeg', 0.9)).then((r) => r.blob()).then(resolve, () => resolve(null));
            }, 20000);
            canvas.toBlob((blob) => {
                if (done) return;
                done = true;
                clearTimeout(timer);
                resolve(blob);
            }, 'image/jpeg', 0.9);
        });
    }

    // Kaydettikten sonra: ChatGPT sohbetini sil (geçmiş kalabalık olmasın) ve sekmeyi kapat.
    // ChatGPT'nin kendi "Sil" düğmesinin yaptığı gibi sohbet gizlenir (is_visible: false).
    // Hata durumunda sohbet henüz kaydedilmemiş olabiliyor ("Bu konuşmaya erişimin yok"): birkaç kez dener,
    // olmazsa da sekmeyi kapatır (hata sekmesi açık kalmasın).
    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    // Gemini'de sohbet silmenin açık bir adresi yok: Gemini'nin kendi menüsüyle silinir (⋮ › Sil › Sil)
    const byText = (selector, pattern) => [...document.querySelectorAll(selector)].find((el) => pattern.test((el.innerText || el.textContent || '').trim()) && el.offsetParent !== null);
    // Düğme hemen görünmeyebiliyor (Gemini bazen yavaş): 6 sn'ye kadar arar
    async function waitFor(find, ms = 6000) {
        for (let t = 0; t < ms; t += 250) {
            const el = find();
            if (el) return el;
            await wait(250);
        }
        return null;
    }
    async function hideGemini(id) {
        const link = document.querySelector(`a[href*="/app/${id}"]`);
        const item = link?.closest('gem-nav-list-item, [data-test-id="conversation"], li') || link?.parentElement;
        let menu = item?.querySelector('[data-test-id="actions-menu-button"] button, button[data-test-id="actions-menu-button"], button[aria-label*="diğer seçenekler" i], button[aria-label*="more options" i]');
        // kenar çubuğu kapalıysa: sağ üstteki sohbet menüsü (⋮)
        if (!menu) menu = await waitFor(() => document.querySelector('[data-test-id="conversation-actions-menu-icon-button"] button, button[data-test-id="conversation-actions-menu-icon-button"], [data-test-id="conversation-actions-button"] button, button[aria-label*="conversation actions" i], button[aria-label*="sohbet işlemleri" i]'));
        if (!menu) throw new Error('Gemini menüsü bulunamadı');
        // önceki denemeden açık kalmış onay penceresi varsa menüye basmadan onu onayla
        const findConfirm = () => document.querySelector('[data-test-id="confirm-button"]') || byText('mat-dialog-container button, [role="dialog"] button, [role="alertdialog"] button', /^(Delete|Sil)$/i);
        if (!findConfirm()) {
            menu.click();
            const remove = await waitFor(() => document.querySelector('[data-test-id="delete-button"]') || byText('[role="menuitem"], .mat-mdc-menu-item, button', /^(Delete|Sil)$/i));
            if (!remove) throw new Error('Gemini "Sil" bulunamadı');
            remove.click();
        }
        const confirm = await waitFor(findConfirm);
        if (!confirm) throw new Error('Gemini onay düğmesi bulunamadı');
        confirm.click();
        // Gemini silince boş sohbete geçer: adres değişene kadar bekle
        await waitFor(() => S.chatId() !== id || null, 8000);
    }
    // Flow: projeyi Flow'un kendi menüsüyle sil (⋮ › Sil › Projeyi sil)
    async function hideFlow() {
        const menu = document.querySelector('button.more-options-button, button[aria-label="Projeyle ilgili diğer seçenekler"]');
        if (!menu) throw new Error('Flow menüsü bulunamadı');
        menu.click();
        await wait(800);
        const remove = byText('.cdk-overlay-container [role="menuitem"], .cdk-overlay-container .flow-internal-menu-item', /(^|\s)(Sil|Delete)$/i);
        if (!remove) throw new Error('Flow "Sil" bulunamadı');
        remove.click();
        await wait(800);
        const confirm = byText('mat-dialog-container button, [role="dialog"] button, [role="alertdialog"] button', /^(Projeyi sil|Delete project)$/i);
        if (!confirm) throw new Error('Flow onay düğmesi bulunamadı');
        confirm.click();
        await wait(1500);
    }
    // AI Mode: sohbet adreste yok; kenardaki "Son" listesinde bu sekmenin açtığı sohbet aranır.
    // Google başlığı sonradan değiştiriyor (ör. "Best Rooftop Bars Lisbon"), o yüzden sayfa açılırken listede OLMAYAN
    // ya da başlığı tarifle başlayan EN ÜSTTEKİ sohbet seçilir. Emin olunamazsa hiçbir şey silinmez (kullanıcının sohbetleri).
    const aiMenus = () => [...document.querySelectorAll('button[aria-label]')]
        .map((button) => ({ button, label: (button.getAttribute('aria-label') || '').match(/^(.+) için diğer seçenekler$|^More options for (.+)$/) }))
        .filter((row) => row.label)
        .map((row) => ({ button: row.button, title: (row.label[1] || row.label[2]).trim() }));
    let aiBefore = null; // sayfa açılırken listede olan sohbetler
    if (aimode) {
        const wanted = (job?.q || '').replace(/\s+/g, ' ').slice(0, 25);
        const snap = setInterval(() => {
            const rows = aiMenus();
            if (!rows.length) return;
            aiBefore = new Set(rows.filter((row) => !wanted || !row.title.replace(/\s+/g, ' ').startsWith(wanted)).map((row) => row.title));
            clearInterval(snap);
        }, 300);
        setTimeout(() => clearInterval(snap), 60000);
    }
    async function hideAimode() {
        const prompt = (job?.q || '').replace(/\s+/g, ' ');
        const rows = aiMenus();
        const top = rows[0];
        const ours = top && (prompt && prompt.startsWith(top.title.replace(/\s+/g, ' ').replace(/…$/, ''))
            || (aiBefore && !aiBefore.has(top.title)));
        if (!ours) throw new Error('AI Mode sohbeti emin olunamadı, silinmedi');
        top.button.click();
        const remove = await waitFor(() => [...document.querySelectorAll('[role="menuitem"]')].find((el) => el.offsetParent !== null && /^(Sil|Delete)$/i.test(el.textContent.trim())));
        if (!remove) throw new Error('AI Mode "Sil" bulunamadı');
        remove.click();
        const confirm = await waitFor(() => [...document.querySelectorAll('button, [role="button"]')].filter((el) => el.offsetParent !== null && !el.closest('[role="menu"]') && /^(Sil|Delete)$/i.test(el.textContent.trim())).pop());
        if (!confirm) throw new Error('AI Mode onay düğmesi bulunamadı');
        confirm.click();
        await wait(2000);
    }
    async function hide(id) {
        if (aimode) return hideAimode();
        if (flow) return hideFlow();
        if (gemini) return hideGemini(id);
        const session = await (await fetch('https://chatgpt.com/api/auth/session', { credentials: 'include' })).json();
        const response = await fetch('https://chatgpt.com/backend-api/conversation/' + id, {
            method: 'PATCH',
            credentials: 'include',
            headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + session.accessToken },
            body: JSON.stringify({ is_visible: false }),
        });
        if (!response.ok) throw new Error('ChatGPT ' + response.status);
    }
    // Sekmeyi kapat; tarayıcı ilk seferde kapatmazsa birkaç kez daha dener
    async function closeTab() {
        sessionStorage.removeItem(KEY);
        for (let i = 0; i < 5; i++) {
            window.close();
            await wait(1500);
        }
        say('✓ İş bitti. Sekme kendiliğinden kapanmadı, kendin kapatabilirsin.', 'ok');
    }
    async function cleanUp(failText = '✓ Resim panele kaydedildi, ama sohbet silinemedi') {
        let lastError = null;
        let hadChat = false;
        for (let attempt = 0; attempt < 5; attempt++) {
            const id = S.chatId();
            try {
                if (!id) {
                    // önceki deneme hata saydı ama sohbet aslında silindi (Gemini boş sayfaya geçti): işi bitmiş say
                    if (hadChat && (gemini || flow || aimode)) return closeTab();
                    throw new Error('sohbet bulunamadı');
                }
                hadChat = true;
                await hide(id);
                return closeTab();
            } catch (error) {
                lastError = error;
                await wait(3000);
            }
        }
        // sohbet silinemese de sekme açık kalmasın (resim zaten panelde)
        say(failText + ' (' + (lastError?.message || 'hata') + '). Sekme kapatılıyor…', 'error');
        return closeTab();
    }

    // ChatGPT resim yerine hata yazdı (ör. "rate limit", "couldn't generate"): panele bildir, sohbeti sil, sekmeyi kapat.
    // Panel düğmesi kırmızı olur; tekrar basınca yeniden dener.
    const ERROR_TEXT = /can.t help with|i can.t create|i cannot create|unable to create|i.m not able to|yardımcı olamam|oluşturamıyorum|oluşturamam|üretemiyorum|rate limit|limit has been reached|couldn.t generate|could not generate|can.t generate|cannot generate|unable to generate|wasn.t able to generate|was not able to generate|try again later|please wait|something went wrong|content polic|polic(y|ies)|violate|içerik politika|politikalarımız|ihlal edebilir|ihlal ediyor|oluşturamadım|üretemedim|sınır(ına)? (ulaş|doldu)|daha sonra tekrar dene|bir hata oluştu/i;
    const FLOW_LIMIT = /last remaining|resets? in about|higher limit|son hakk|kalan son|saat sonra yenilen/i;
    let failing = false;
    async function fail(reason) {
        if (failing) return;
        failing = true;
        say(NAME + ' hata verdi: ' + reason + '. Panele bildiriliyor, sohbet siliniyor…', 'error');
        try {
            const body = new FormData();
            body.append('error', reason);
            body.append('engine', SITE);
            if (job.t) body.append('title', job.t);
            await request({ method: 'POST', url: job.u, data: body, headers: { Accept: 'application/json' } });
        } catch {
            // panel 6 dk sonra kendisi vazgeçer
        }
        setTimeout(() => cleanUp(NAME + ' hata verdi, panele bildirildi ama sohbet silinemedi'), 1500);
    }
    // Açılışta birkaç saniye görünüp kaybolan kırmızı uyarı ("limitine ulaştın" vb.): görünür görünmez yakala
    const LIMIT_TEXT = /limit(ine|e)? ulaşt|sınır(ına|a|ınıza|ınız)? ulaşt|limit for today|reached (your|the|our)?.{0,40}limit|rate limit|too many requests|çok fazla istek/i;
    // 6.7: eklenen parçalar toplanır, yarım saniyede bir topluca bakılır (ChatGPT yazarken saniyede yüzlerce parça ekliyor;
    // her birine anında bakmak sekmeyi donduruyordu). Büyük kutular atlanır: uyarı küçük bir kutudur.
    let pendingNodes = [];
    let checkTimer = 0;
    const checkNodes = () => {
        checkTimer = 0;
        const nodes = pendingNodes;
        pendingNodes = [];
        if (failing) return;
        for (const node of nodes) {
            const element = node.nodeType === 1 ? node : node.parentElement;
            if (!element || !element.isConnected || element.childElementCount > 25 || element.closest(S.user + ', ' + S.input)) continue;
            const text = (element.textContent || '').trim();
            if (text && text.length < 400 && LIMIT_TEXT.test(text)) {
                if (S.stop) document.querySelector(S.stop)?.click();
                return fail(NAME + ' sınırı: ' + text.slice(0, 140));
            }
        }
    };
    new MutationObserver((records) => {
        if (failing || pendingNodes.length > 500) return;
        for (const record of records) for (const node of record.addedNodes) pendingNodes.push(node);
        if (pendingNodes.length && !checkTimer) checkTimer = setTimeout(checkNodes, 500);
    }).observe(document.documentElement, { childList: true, subtree: true });

    const lastAnswer = () => [...document.querySelectorAll(S.answer)].pop();
    // Sayfadaki ChatGPT yazısı (bizim tarif ve yazı kutusu hariç): ret mesajı bazen "assistant" kutusunun dışında çıkıyor
    const pageReply = () => {
        const main = document.querySelector('main');
        if (!main) return '';
        const copy = main.cloneNode(true);
        copy.querySelectorAll(S.user + ', form, ' + S.input + ', textarea').forEach((el) => el.remove());
        return (copy.innerText || copy.textContent || '').trim();
    };

    let uploading = false;
    const tries = new Map(); // resim adresi → deneme sayısı (henüz hazır değilse)
    async function upload(img, src) {
        uploading = true;
        try {
            const bitmap = await bitmapOf(img);
            const { print, light } = probe(bitmap);
            if (job.sent.includes(print)) return tries.set(src, 99); // bu resim zaten gitti
            if (light < 12) { // siyah / boş: resim daha hazır değil, biraz sonra yeniden bak
                const n = (tries.get(src) || 0) + 1;
                tries.set(src, n);
                if (n >= 6) say('Resim boş (siyah) göründü, gönderilmedi. Bu sekmeye tıklayıp birkaç saniye bekle ya da resmi kopyalayıp panelde "Kopyaladığın resmi kaydet"e bas.', 'error');
                return;
            }
            say('Resim panele gönderiliyor…');
            const file = await fit(bitmap);
            if (!file) throw new Error('Resim okunamadı');
            // Panel kaydedemezse (ör. sunucu anlık hata verdi) 2 kez daha dener
            // 7.2: cevap gelmezse (zaman aşımı / bağlantı koptu) de yeniden dener
            let response;
            let lost = null;
            for (let attempt = 1; attempt <= 3; attempt++) {
                const body = new FormData();
                body.append('image', new File([file], SITE + '.jpg', { type: 'image/jpeg' }));
                body.append('engine', SITE);
                if (job.t) body.append('title', job.t);
                try {
                    response = await request({ method: 'POST', url: job.u, data: body, headers: { Accept: 'application/json' } }, 90000);
                    lost = null;
                } catch (error) {
                    response = { status: 0, responseText: '' };
                    lost = error;
                }
                if ((response.status >= 200 && response.status < 300) || response.status === 403 || response.status === 422) break;
                if (attempt < 3) {
                    say('Panel kaydedemedi (' + (lost ? (lost.message || 'bağlantı koptu') : response.status) + '), ' + (attempt + 1) + '. kez deneniyor…', 'error');
                    await new Promise((resolve) => setTimeout(resolve, 5000));
                }
            }
            if (lost) throw new Error(lost.message || 'panel cevap vermedi');
            let reason = '';
            try {
                reason = JSON.parse(response.responseText || '{}').message || '';
            } catch {
                reason = '';
            }
            if (response.status === 403) throw new Error('Bağlantının süresi dolmuş; panelden düğmeye yeniden bas');
            if (response.status < 200 || response.status >= 300) throw new Error('Panel kaydetmedi (' + response.status + (reason ? ': ' + reason : '') + ')');
            job.sent.push(print);
            tries.set(src, 99);
            saveJob();
            say('✓ Resim panele kaydedildi' + (job.t ? ': ' + job.t : '') + '. Sohbet siliniyor, sekme kapanacak…', 'ok');
            setTimeout(cleanUp, 2500);
        } catch (error) {
            tries.set(src, 99); // aynı resmi tekrar tekrar deneme
            // sekme açık kalıp sırayı bekletmesin: hata say, sohbeti sil, sıradakine geç
            uploading = false;
            return fail('Resim panele kaydedilemedi: ' + (error?.message || 'bilinmeyen hata'));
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
    let tick = 0;
    // Flow'un "son hakkın kaldı" yazısı: her kutunun yazısını okumak yerine sadece kısa yazı parçalarına bakılır
    const flowLimitNote = () => {
        const walker = document.createTreeWalker(document.body || document.documentElement, NodeFilter.SHOW_TEXT);
        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
            if (node.data.length < 500 && FLOW_LIMIT.test(node.data)) {
                const box = node.parentElement?.closest('p, div') || node.parentElement;
                const text = (box?.textContent || node.data).replace(/\s+/g, ' ').trim();
                return text.length < 500 ? text : node.data.trim();
            }
        }
        return null;
    };
    // AI Mode'un hata / sınır yazısı (bizim tarifin kendisi sayılmaz: tarif kutusundaki yazı tarifin bir parçasıdır)
    const AIMODE_ERROR = /geçici olarak kullanılamıyor|temporarily unavailable|higher than usual demand|daha fazla talep|limit(ine|e)? ulaşt|sınır(ına|a)? ulaşt|reached (your|the)?.{0,30}limit|can.t (create|generate|make) (that|this|images?)|unable to (create|generate)|oluşturamıyorum|oluşturamadım|üretemiyorum|daha sonra tekrar deneyin|try again later/i;
    const aimodeNote = () => {
        const prompt = (job.q || '').replace(/\s+/g, ' ');
        const walker = document.createTreeWalker(document.body || document.documentElement, NodeFilter.SHOW_TEXT);
        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
            const text = node.data.replace(/\s+/g, ' ').trim();
            if (!text || text.length > 400 || !AIMODE_ERROR.test(text)) continue;
            if (prompt && prompt.includes(text)) continue;
            const el = node.parentElement;
            if (!el || el.closest('script, style, textarea, [contenteditable="true"]')) continue;
            // sayfada gizli bekleyen uyarılar ("Panoya kopyalanamadı. Daha sonra tekrar deneyin.") sayılmaz: sadece görünen yazı
            if (!(el.checkVisibility ? el.checkVisibility({ visibilityProperty: true, opacityProperty: true }) : el.offsetParent !== null)) continue;
            const box = node.parentElement?.closest('p, div') || node.parentElement;
            const whole = (box?.textContent || text).replace(/\s+/g, ' ').trim();
            return whole.length < 400 ? whole : text;
        }
        return null;
    };
    setInterval(() => {
        tick++;
        if (Date.now() - job.at > 6 * 3600 * 1000 || uploading || failing) return;
        // Flow: Enter'a 12 dk basılmadı (başında kimse yok): panele söyle, panel Flow sırasını bekletir, sekme kapanır
        if (flow && !inChat() && Date.now() - job.at > 12 * 60 * 1000) return fail('Flow: Enter\'a basılmadı (başında kimse yoktu)');
        if (!inChat()) return;
        // Flow "son hakkın kaldı / ≈4 saat sonra yenilenir" diye seçenek soruyor: hiçbir seçeneğe basılmaz,
        // panele sınır doldu denir (panel Flow sırasını bekletir, düğmeler açık kalır), sekme kapanır
        const shown = images(); // bu turda bir kez bakılır
        if (flow && !shown.length && tick % 3 === 0) {
            const note = flowLimitNote();
            if (note) return fail('Flow sınırı doldu: ' + note.slice(0, 280));
        }
        // AI Mode resim yerine yazı verdi ("yoğunluk nedeniyle geçici olarak kullanılamıyor", sınır vb.): panele söyle
        if (aimode && !shown.length && tick % 2 === 0) {
            const note = aimodeNote();
            if (note) return fail(note.slice(0, 300));
        }
        // Gemini bazen resim bittikten sonra da "çalışıyor" görünüyor (sayfada gizli bir "Durdur" kalıyor): resim ekrandaysa beklemeyi bırak
        const geminiReady = (gemini || flow || aimode) && shown.length > 0;
        if (geminiReady) seenBusy = true;
        if (!geminiReady && busy(shown)) {
            busySince = busySince || Date.now();
            // ChatGPT takıldı (4 dk'dır düşünüyor, resim yok): hata say, sohbeti sil, sekmeyi kapat
            if (Date.now() - busySince > 4 * 60 * 1000 && !shown.length) {
                if (S.stop) document.querySelector(S.stop)?.click();
                return fail(NAME + ' takıldı, 4 dakikada resim üretmedi');
            }
            seenBusy = true;
            stable = 0;
            missing = 0;
            say('Resim bitince panele kendiliğinden kaydedilecek.');
            return;
        }
        const newest = shown[shown.length - 1];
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
            let refusal = (answer?.innerText || '').trim();
            if (!ERROR_TEXT.test(refusal)) {
                const whole = pageReply();
                const line = whole.split('\n').map((l) => l.trim()).find((l) => ERROR_TEXT.test(l));
                if (line) refusal = line;
            }
            if (refusal && ERROR_TEXT.test(refusal) && missing >= 1) return fail(refusal.replace(/\s+/g, ' ').slice(0, 300));
            // Çizim bitti ama ≈30 sn'dir resim yok: hata say, sohbeti sil, sekmeyi kapat (açık kalmasın)
            if (++missing >= 20) return fail('Resim üretmedi' + (refusal ? ': ' + refusal.split('\n')[0].slice(0, 120) : ''));
            if (missing === 10) say('Resim bulunamadı, biraz daha bekleniyor; gelmezse sohbet silinip sekme kapanacak.', 'error');
            return;
        }
        const src = newest.currentSrc || newest.src;
        if ((tries.get(src) || 0) >= 6) return; // gitti ya da vazgeçildi
        stable = src === last ? stable + 1 : 0;
        last = src;
        if (stable >= 4) upload(newest, src); // ≈6 sn değişmeden durunca (ara hâller gitmesin)
    }, 1500);
})();
