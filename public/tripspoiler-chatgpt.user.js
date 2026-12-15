// ==UserScript==
// @name         TripSpoiler - ChatGPT otomatik gönder
// @description  Paneldeki "ChatGPT ile üret" düğmesinin açtığı tarifi ChatGPT'de kendiliğinden gönderir (sadece tsauto=1 olan bağlantılarda).
// @version      2.0
// @match        https://chatgpt.com/*
// @run-at       document-start
// @grant        none
// @updateURL    https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// @downloadURL  https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// ==/UserScript==

(function () {
    // Sadece panelin açtığı sekmelerde çalışır (ChatGPT adresten ?q= kısmını sonradan siler, o yüzden sayfa açılır açılmaz bakılır)
    if (!new URLSearchParams(location.search).has('tsauto')) return;

    const started = Date.now();
    const timer = setInterval(() => {
        if (Date.now() - started > 30000) return clearInterval(timer); // 30 sn içinde olmazsa vazgeç
        const box = document.querySelector('#prompt-textarea, .ProseMirror[contenteditable="true"]');
        if (!box || !box.textContent.trim()) return;
        const send = box.closest('form')?.querySelector('button[type="submit"]')
            || document.querySelector('button[data-testid="send-button"], #composer-submit-button');
        if (send && !send.disabled) {
            clearInterval(timer);
            setTimeout(() => send.click(), 500);
        }
    }, 300);
})();
