// Marketplace analytics charts, Chart.js v4, bundled by Vite (no CDN). Same
// brand ramp and NGN formatting as analytics.js so the three analytics pages
// read as one system. Marketplace money is native NGN.
import {
    Chart,
    LineController, LineElement, PointElement,
    BarController, BarElement,
    CategoryScale, LinearScale,
    Filler, Tooltip, Legend,
} from 'chart.js';

Chart.register(
    LineController, LineElement, PointElement,
    BarController, BarElement,
    CategoryScale, LinearScale,
    Filler, Tooltip, Legend,
);

const dataEl = document.getElementById('marketplace-analytics-data');
if (dataEl) {
    const d = JSON.parse(dataEl.textContent);

    const WINE = '#a38857';  // gold, sales line + product bars
    const GREEN = '#122f29'; // pine, commission line
    const BLUE = '#2a5a4e';  // pine-500, category bars

    const ngn = (v) => '₦' + Number(v).toLocaleString('en-NG', { maximumFractionDigits: 2 });

    const trendCanvas = document.getElementById('chart-mkt-trend');
    if (trendCanvas && d.trend) {
        new Chart(trendCanvas, {
            type: 'line',
            data: {
                labels: d.trend.labels,
                datasets: [
                    { label: 'Sales', data: d.trend.sales, borderColor: WINE, backgroundColor: 'rgba(163,136,87,0.12)', fill: true, tension: 0.3, pointRadius: 2 },
                    { label: 'Site commission', data: d.trend.commission, borderColor: GREEN, backgroundColor: 'rgba(18,47,41,0.10)', fill: true, tension: 0.3, pointRadius: 2 },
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

    const productCanvas = document.getElementById('chart-mkt-product');
    if (productCanvas && d.byProduct) {
        new Chart(productCanvas, {
            type: 'bar',
            data: {
                labels: d.byProduct.labels,
                datasets: [{ label: 'Revenue', data: d.byProduct.data, backgroundColor: WINE, borderRadius: 6 }],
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

    const categoryCanvas = document.getElementById('chart-mkt-category');
    if (categoryCanvas && d.byCategory) {
        new Chart(categoryCanvas, {
            type: 'bar',
            data: {
                labels: d.byCategory.labels,
                datasets: [{ label: 'Revenue', data: d.byCategory.data, backgroundColor: BLUE, borderRadius: 6 }],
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
