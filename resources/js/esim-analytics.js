// eSIM analytics charts, Chart.js v4, bundled by Vite (no CDN). Same brand ramp
// and NGN formatting as analytics.js so the three analytics pages read as one
// system. All values arrive already in NGN from the server.
import {
    Chart,
    LineController, LineElement, PointElement,
    BarController, BarElement,
    DoughnutController, ArcElement,
    CategoryScale, LinearScale,
    Filler, Tooltip, Legend,
} from 'chart.js';

Chart.register(
    LineController, LineElement, PointElement,
    BarController, BarElement,
    DoughnutController, ArcElement,
    CategoryScale, LinearScale,
    Filler, Tooltip, Legend,
);

const dataEl = document.getElementById('esim-analytics-data');
if (dataEl) {
    const d = JSON.parse(dataEl.textContent);

    const WINE = '#a38857';  // gold, revenue line + donut slice
    const GREEN = '#122f29'; // pine, profit line + top-plans bars
    const AMBER = '#8c7146'; // gold-deep, donut slice

    const ngn = (v) => '₦' + Number(v).toLocaleString('en-NG', { maximumFractionDigits: 2 });

    const trendCanvas = document.getElementById('chart-esim-trend');
    if (trendCanvas && d.trend) {
        new Chart(trendCanvas, {
            type: 'line',
            data: {
                labels: d.trend.labels,
                datasets: [
                    { label: 'Volume', data: d.trend.revenue, borderColor: WINE, backgroundColor: 'rgba(163,136,87,0.12)', fill: true, tension: 0.3, pointRadius: 2 },
                    { label: 'Profit', data: d.trend.profit, borderColor: GREEN, backgroundColor: 'rgba(18,47,41,0.10)', fill: true, tension: 0.3, pointRadius: 2 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: { callbacks: { label: (c) => `${c.dataset.label}: ${ngn(c.parsed.y)}` } },
                },
                scales: { y: { ticks: { callback: (v) => ngn(v) } } },
            },
        });
    }

    const donutCanvas = document.getElementById('chart-esim-donut');
    if (donutCanvas && d.donut) {
        new Chart(donutCanvas, {
            type: 'doughnut',
            data: {
                labels: d.donut.labels,
                datasets: [{ data: d.donut.data, backgroundColor: [GREEN, WINE, AMBER], borderWidth: 0 }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: { legend: { position: 'bottom' } },
            },
        });
    }

    const plansCanvas = document.getElementById('chart-esim-plans');
    if (plansCanvas && d.topPlans) {
        new Chart(plansCanvas, {
            type: 'bar',
            data: {
                labels: d.topPlans.labels,
                datasets: [{ label: 'Revenue', data: d.topPlans.data, backgroundColor: GREEN, borderRadius: 6 }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (c) => ngn(c.parsed.x) } },
                },
                scales: { x: { ticks: { callback: (v) => ngn(v) } } },
            },
        });
    }
}
