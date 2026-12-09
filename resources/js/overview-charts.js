// Grafik halaman Ringkasan, digambar Chart.js (lisensi MIT).
// Data tiap grafik ada di <script type="application/json" data-chart-data> di samping canvas-nya.
// Warna diambil dari token warna aplikasi (--color-*), jadi artinya sama dengan badge: hijau hadir/HC, merah belum/ditolak, dst.
// Tampilannya mengikuti sistem desain: batang tipis maksimal 24px, ujung atas membulat 4px, celah 2px antar bagian, grid tipis.
import { BarController, BarElement, CategoryScale, Chart, Legend, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Legend, Tooltip);

const css = getComputedStyle(document.documentElement);
const token = (name) => css.getPropertyValue(`--color-${name}`).trim();
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.font.size = 10;
Chart.defaults.color = token('slate-muted');
Chart.defaults.animation = reduceMotion ? false : { duration: 250 };

const tooltip = {
    backgroundColor: token('surface'),
    borderColor: token('slate-edge'),
    borderWidth: 1,
    titleColor: token('slate-muted'),
    bodyColor: token('ink'),
    titleFont: { size: 11, weight: '600' },
    bodyFont: { size: 11 },
    padding: 8,
    boxWidth: 10,
    boxHeight: 2,
    usePointStyle: false,
    caretSize: 0,
    cornerRadius: 6,
};

// Bagian paling atas dari satu kolom bertumpuk: hanya bagian ini yang ujungnya dibulatkan.
const isTop = (ctx) => {
    const { datasets } = ctx.chart.data;
    for (let i = datasets.length - 1; i >= 0; i--) {
        if (!ctx.chart.isDatasetVisible(i) || !datasets[i].data[ctx.dataIndex]) continue;
        return i === ctx.datasetIndex;
    }
    return false;
};

function daily(canvas, data) {
    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels: data.labels,
            datasets: data.series.map((s) => ({
                label: s.label,
                data: s.data,
                backgroundColor: token(s.color),
                hoverBackgroundColor: token(s.color),
                maxBarThickness: 24,
                categoryPercentage: 0.7,
                barPercentage: 1,
                borderSkipped: 'start',
                // Garis atas setebal 2px berwarna permukaan menjadi celah antar bagian.
                borderColor: token('surface'),
                borderWidth: (ctx) => ({ top: isTop(ctx) ? 0 : 2 }),
                borderRadius: (ctx) => (isTop(ctx) ? { topLeft: 4, topRight: 4 } : 0),
            })),
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                x: { stacked: true, grid: { display: false }, border: { color: token('slate-edge-strong') }, ticks: { maxRotation: 0, autoSkipPadding: 8 } },
                y: { stacked: true, beginAtZero: true, grid: { color: token('slate-divider') }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } },
            },
            plugins: {
                legend: { position: 'top', align: 'start', labels: { boxWidth: 8, boxHeight: 8, padding: 10, color: token('slate-body'), font: { size: 10.5 } } },
                tooltip: {
                    ...tooltip,
                    itemSort: (a, b) => b.datasetIndex - a.datasetIndex,
                    callbacks: {
                        title: (items) => data.titles[items[0].dataIndex],
                        label: (item) => ` ${item.raw}  ${item.dataset.label}`,
                        // Kunci warna dari isi batang, bukan dari garis celahnya yang berwarna permukaan.
                        labelColor: (item) => ({ borderColor: item.dataset.backgroundColor, backgroundColor: item.dataset.backgroundColor }),
                        footer: (items) => `Total ${items.reduce((sum, i) => sum + i.raw, 0)}`,
                    },
                    footerColor: token('slate-muted'),
                    footerFont: { size: 10.5, weight: '600' },
                },
            },
        },
    });
}

// Angka di ujung batang (satu angka per batang), digambar sendiri karena Chart.js tidak punya label data bawaan.
const endLabels = {
    id: 'endLabels',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.font = `600 11px ${Chart.defaults.font.family}`;
        ctx.fillStyle = token('ink');
        ctx.textBaseline = 'middle';
        chart.getDatasetMeta(0).data.forEach((bar, i) => {
            ctx.fillText(String(chart.data.datasets[0].data[i]), bar.x + 6, bar.y);
        });
        ctx.restore();
    },
};

function ranked(canvas, data) {
    const [s] = data.series;
    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels: data.labels,
            datasets: [{
                label: s.label,
                data: s.data,
                backgroundColor: token(s.color),
                hoverBackgroundColor: token('sky-action-deep'),
                maxBarThickness: 14,
                categoryPercentage: 0.8,
                barPercentage: 1,
                borderSkipped: 'start',
                borderRadius: { topRight: 4, bottomRight: 4 },
            }],
        },
        plugins: [endLabels],
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            layout: { padding: { right: 28 } },
            scales: {
                x: { display: false, beginAtZero: true },
                y: { grid: { display: false }, border: { display: false }, ticks: { color: token('slate-body'), font: { size: 11 } } },
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    ...tooltip,
                    displayColors: false,
                    callbacks: {
                        label: (item) => [`${item.raw} HC`, ...data.extra[item.dataIndex].map(([name, value]) => `${value} ${name}`)],
                    },
                },
            },
        },
    });
}

document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
    const data = JSON.parse(canvas.parentElement.querySelector('[data-chart-data]').textContent);
    (data.type === 'ranked' ? ranked : daily)(canvas, data);
});
