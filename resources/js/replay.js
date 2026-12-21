// Analitik › Tek ziyaret (resources/views/admin/analytics/replay.blade.php).
// Sayfa bu kişinin ekran boyunda çerçevede açılır (heatmap.js ile aynı ?ts-heatmap yolu). Üstüne: tıkladığı yerler sırayla
// numaralı, açılışta gördüğü ekranın sonu ve hiç görmediği (inmediği) kısım gri.

const root = document.querySelector('[data-replay]');

if (root) {
    const data = JSON.parse(document.getElementById('replay-data').textContent);
    const W = data.width;
    const fold = data.fold;
    const mobile = data.device === 'mobile';
    const frame = root.querySelector('[data-replay-frame]');
    const viewport = root.querySelector('[data-replay-viewport]');
    const scaler = root.querySelector('[data-replay-scale]');
    const layer = root.querySelector('[data-replay-layer]');
    const loading = root.querySelector('[data-replay-loading]');
    const origin = new URL(frame.src).origin;

    // kaydedildiği andaki sayfa boyu (tıklamalardan), çerçeve gerçek boyu bildirince güncellenir
    const recordedH = Math.max(0, ...data.points.map((p) => p[3] || 0));
    let H = Math.max(fold, recordedH, 2000);
    let heightKnown = false;
    let scroll = 0;
    let scale = 1;

    const mapX = (x, vw) => Math.max(0, Math.min(W, mobile ? (x * W) / vw : x - vw / 2 + W / 2));
    const mapY = (y, ph) => (ph && heightKnown ? (y * H) / ph : y);

    function layout() {
        scale = Math.min(1, (root.clientWidth - 32) / W);
        viewport.style.width = `${W * scale}px`;
        viewport.style.height = `${fold * scale}px`;
        scaler.style.transform = `scale(${scale})`;
    }

    const follow = () => { layer.style.transform = `translateY(${-scroll}px)`; };

    function line(y, text, tone) {
        const el = document.createElement('div');
        el.className = 'absolute inset-x-0 border-t-2 border-dashed';
        el.style.top = `${y}px`;
        el.style.borderColor = tone;
        const pill = document.createElement('span');
        pill.className = 'absolute left-3 -translate-y-1/2 rounded-full px-3 py-1 text-[13px] font-bold text-white shadow-lg';
        pill.style.background = tone;
        pill.textContent = text;
        el.append(pill);
        layer.append(el);
    }

    function draw() {
        layer.replaceChildren();
        layer.style.height = `${H}px`;

        // hiç görmediği kısım
        if (typeof data.scroll === 'number' && data.scroll < 100) {
            const seen = Math.max(fold, (data.scroll / 100) * H);
            const shade = document.createElement('div');
            shade.className = 'absolute inset-x-0 bottom-0 bg-slate-900/45';
            shade.style.top = `${seen}px`;
            layer.append(shade);
            line(seen, root.dataset.unseenLabel, '#0f172a');
        }
        if (fold < H) line(fold, root.dataset.foldLabel, 'rgba(14,165,233,0.9)');

        // tıklamalar: sırası numara olarak
        for (const [x, y, vw, ph, n, rage, dead, label] of data.points) {
            const el = document.createElement('span');
            el.className = `absolute grid size-9 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full text-base font-bold text-white shadow-lg ring-4 ${rage ? 'bg-red-600 ring-red-400/50' : dead ? 'bg-amber-500 ring-amber-300/60' : 'bg-violet-600 ring-violet-300/60'}`;
            el.style.left = `${mapX(x, vw)}px`;
            el.style.top = `${mapY(y, ph)}px`;
            el.title = label;
            el.textContent = n;
            layer.append(el);
        }
    }

    const scrollFrame = (y) => frame.contentWindow?.postMessage({ type: 'ts-heatmap-scroll', y: Math.max(0, y), smooth: true }, origin);

    let ready = false;
    window.addEventListener('message', (event) => {
        if (event.source !== frame.contentWindow || event.data?.type !== 'ts-heatmap') return;
        if (typeof event.data.scroll === 'number') {
            scroll = event.data.scroll;
            follow();
        }
        if (event.data.height) {
            const changed = Math.abs(event.data.height - H) > 2;
            H = event.data.height;
            heightKnown = true;
            if (changed) draw();
        }
        if (!ready) {
            ready = true;
            loading.classList.add('hidden');
            draw();
            // ilk tıklamaya git
            if (data.points.length) scrollFrame(mapY(data.points[0][1], data.points[0][3]) - fold / 3);
        }
    });
    setTimeout(() => {
        if (!ready) loading.querySelector('[data-replay-loading-text]').textContent = root.dataset.failLabel;
    }, 9000);

    // çerçevenin üstünde tekerlek: sayfayı kaydır
    viewport.addEventListener('wheel', (event) => {
        if (event.target === frame) return;
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'ts-heatmap-scroll', y: Math.max(0, scroll + event.deltaY / scale), smooth: false }, origin);
    }, { passive: false });

    // soldaki listede numaraya tıklayınca: sayfada o tıklamaya git
    document.querySelectorAll('[data-replay-jump]').forEach((item) => {
        item.addEventListener('click', () => {
            const point = data.points[Number(item.dataset.replayJump) - 1];
            if (!point) return;
            scrollFrame(mapY(point[1], point[3]) - fold / 3);
            viewport.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    new ResizeObserver(layout).observe(root);
    layout();
    draw();
}
