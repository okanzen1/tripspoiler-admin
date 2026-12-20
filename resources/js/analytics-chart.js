// Analitik sayfasındaki günlük grafik. KPI kartına tıklanınca metrik değişir.
import {
    CategoryScale,
    Chart,
    Filler,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip);

// her metriğin rengi (KPI kartlarıyla aynı): ziyaretçi mavi, görüntüleme mor, tıklama turuncu, oran yeşil
const COLORS = { visitors: '#0ea5e9', views: '#8b5cf6', clicks: '#f59e0b', ctr: '#10b981' };
const rgba = (hex, a) => `rgba(${parseInt(hex.slice(1, 3), 16)}, ${parseInt(hex.slice(3, 5), 16)}, ${parseInt(hex.slice(5, 7), 16)}, ${a})`;
const TEXT_MUTED = '#94a3b8';
const GRID = '#eef1f5';

const number = new Intl.NumberFormat('tr-TR');
const formatters = {
    visitors: (v) => number.format(v),
    views: (v) => number.format(v),
    clicks: (v) => number.format(v),
    ctr: (v) => `%${v.toLocaleString('tr-TR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}`,
};

// Hover'da dikey çizgi
const crosshair = {
    id: 'crosshair',
    afterDatasetsDraw(chart) {
        const active = chart.tooltip?.getActiveElements?.();
        if (!active?.length) return;

        const { ctx, chartArea } = chart;
        const x = active[0].element.x;
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(x, chartArea.top);
        ctx.lineTo(x, chartArea.bottom);
        ctx.lineWidth = 1;
        ctx.strokeStyle = '#cbd5e1';
        ctx.stroke();
        ctx.restore();
    },
};

function init() {
    const canvas = document.getElementById('analytics-chart');
    const source = document.getElementById('analytics-data');
    if (!canvas || !source) return;

    const initial = JSON.parse(source.textContent);
    let { daily, labels } = initial;
    const title = document.querySelector('[data-chart-title]');
    const tabs = () => [...document.querySelectorAll('[data-metric]')];
    // ilk gösterilen metrik: veride verilmişse o (İçerik performansı: görüntüleme), yoksa tıklama
    let metric = initial.metric || 'clicks';

    const gradient = (ctx) => {
        const { chartArea } = ctx.chart;
        if (!chartArea) return 'transparent';
        const g = ctx.chart.ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
        g.addColorStop(0, rgba(COLORS[metric], 0.22));
        g.addColorStop(1, rgba(COLORS[metric], 0));
        return g;
    };

    const chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: daily.labels,
            datasets: [{
                data: daily[metric],
                borderColor: COLORS[metric],
                backgroundColor: gradient,
                borderWidth: 2,
                fill: true,
                tension: 0.3,
                pointRadius: 0,
                pointHoverRadius: 5,
                pointHoverBorderWidth: 2,
                pointHoverBorderColor: '#ffffff',
                pointHoverBackgroundColor: COLORS[metric],
            }],
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            animation: { duration: 300 },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: { color: TEXT_MUTED, maxRotation: 0, autoSkipPadding: 24, font: { size: 11 } },
                },
                y: {
                    beginAtZero: true,
                    grid: { color: GRID },
                    border: { display: false },
                    ticks: {
                        color: TEXT_MUTED,
                        font: { size: 11 },
                        maxTicksLimit: 5,
                        callback: (v) => formatters[metric](v),
                    },
                },
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#16244a',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                    titleFont: { weight: '500' },
                    bodyFont: { weight: '600', size: 13 },
                    callbacks: {
                        label: (item) => `${labels[metric]}: ${formatters[metric](item.parsed.y)}`,
                    },
                },
            },
        },
        plugins: [crosshair],
    });

    const select = (key) => {
        metric = key;
        chart.data.datasets[0].data = daily[key];
        chart.data.datasets[0].borderColor = COLORS[key];
        chart.data.datasets[0].pointHoverBackgroundColor = COLORS[key];
        chart.update();
        title.textContent = labels[key];
        tabs().forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.metric === key)));
    };

    // Kartlar canlı yenilemede (analytics/index) yeniden çizilir: tıklama belgeden dinlenir
    document.addEventListener('click', (e) => {
        const tab = e.target.closest('[data-metric]');
        if (tab) select(tab.dataset.metric);
    });

    // Canlı yenileme yeni günlük veriyi gönderir: çizgi yumuşakça yeni değerlere kayar, seçili metrik korunur
    document.addEventListener('analytics:data', (e) => {
        ({ daily, labels } = e.detail);
        chart.data.labels = daily.labels;
        chart.options.animation = { duration: 900, easing: 'easeOutQuart' };
        select(metric);
    });
}

init();
