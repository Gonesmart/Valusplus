// Analytics dashboard charts — Chart.js v4, bundled by Vite (no CDN).
// Only the controllers/elements we use are registered (keeps the bundle small).
// All values arrive already in NGN from the server; colours are OUR design
// tokens (wine / blue / green / amber) — no default rainbow palette.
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

const dataEl = document.getElementById('analytics-data');
if (dataEl) {
    const d = JSON.parse(dataEl.textContent);

    const WINE = '#5C1A2E';
    const BLUE = '#0d1b71';
    const GREEN = '#059669';
    const AMBER = '#d97706';

    const ngn = (v) => '₦' + Number(v).toLocaleString('en-NG', { maximumFractionDigits: 2 });

    const trendCanvas = document.getElementById('chart-trend');
    if (trendCanvas) {
        new Chart(trendCanvas, {
            type: 'line',
            data: {
                labels: d.trend.labels,
                datasets: [
                    { label: 'Revenue', data: d.trend.revenue, borderColor: WINE, backgroundColor: 'rgba(92,26,46,0.12)', fill: true, tension: 0.3, pointRadius: 2 },
                    { label: 'Profit', data: d.trend.profit, borderColor: GREEN, backgroundColor: 'rgba(5,150,105,0.10)', fill: true, tension: 0.3, pointRadius: 2 },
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

    const donutCanvas = document.getElementById('chart-donut');
    if (donutCanvas) {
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

    const topCanvas = document.getElementById('chart-top-services');
    if (topCanvas) {
        new Chart(topCanvas, {
            type: 'bar',
            data: {
                labels: d.topServices.labels,
                datasets: [{ label: 'Revenue', data: d.topServices.data, backgroundColor: BLUE, borderRadius: 6 }],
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

    const growthCanvas = document.getElementById('chart-user-growth');
    if (growthCanvas && d.userGrowth) {
        new Chart(growthCanvas, {
            type: 'line',
            data: {
                labels: d.userGrowth.labels,
                datasets: [
                    { label: 'Total users', data: d.userGrowth.cumulative, borderColor: BLUE, backgroundColor: 'rgba(13,27,113,0.10)', fill: true, tension: 0.3, pointRadius: 2 },
                    { label: 'New users', data: d.userGrowth.new, borderColor: AMBER, backgroundColor: 'rgba(217,119,6,0.08)', fill: false, tension: 0.3, pointRadius: 2 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'top' } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            },
        });
    }

    const topUsersCanvas = document.getElementById('chart-top-users');
    if (topUsersCanvas && d.topUsers) {
        new Chart(topUsersCanvas, {
            type: 'bar',
            data: {
                labels: d.topUsers.labels,
                datasets: [{ label: 'Spend', data: d.topUsers.data, backgroundColor: GREEN, borderRadius: 6 }],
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
