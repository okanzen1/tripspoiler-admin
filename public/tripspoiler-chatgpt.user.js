// ==UserScript==
// @name         TripSpoiler - ChatGPT otomatik gönder
// @description  Paneldeki "ChatGPT ile üret" düğmesinin açtığı tarifi ChatGPT'de kendiliğinden gönderir (sadece tsauto=1 olan bağlantılarda).
// @version      2.1
// @match        https://chatgpt.com/*
// @run-at       document-start
// @grant        none
// @updateURL    https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// @downloadURL  https://admin.tripspoiler.com/tripspoiler-chatgpt.user.js
// ==/UserScript==

(function () {
    // Sadece panelin açtığı sekmelerde çalışır (ChatGPT adresten ?q= kısmını sonradan siler, o yüzden sayfa açılır açılmaz bakılır)
    if (!new URLSearchParams(location.search).has('tsauto')) return;

    // Sayfa tam hazır olmadan basılan "Gönder" yok sayılıyor: tarif gidene kadar (kutu boşalana ya da sohbet açılana kadar) tekrar bas
    const started = Date.now();
    let lastClick = 0;
    const timer = setInterval(() => {
        if (Date.now() - started > 40000) return clearInterval(timer); // 40 sn içinde olmazsa vazgeç
        if (location.pathname.startsWith('/c/')) return clearInterval(timer); // gönderildi
        const box = document.querySelector('#prompt-textarea, .ProseMirror[contenteditable="true"]');
        if (!box) return;
        if (!box.textContent.trim()) {
            if (lastClick) clearInterval(timer); // bastıktan sonra kutu boşaldı: gönderildi
            return;
        }
        const send = box.closest('form')?.querySelector('button[type="submit"]')
            || document.querySelector('button[data-testid="send-button"], #composer-submit-button');
        if (!send || send.disabled || Date.now() - lastClick < 1500) return;
        if (Date.now() - started < 1500) return; // ilk 1,5 sn sayfanın oturmasını bekle
        lastClick = Date.now();
        send.click();
    }, 300);
})();
