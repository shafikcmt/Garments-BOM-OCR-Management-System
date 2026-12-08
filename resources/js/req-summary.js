// Requisition Summary charts (Chart.js). The page hands its figures over in a
// <script type="application/json" id="rq-chart-data"> block, so nothing here
// talks to the server.
import {
    Chart,
    BarController,
    BarElement,
    DoughnutController,
    ArcElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
} from 'chart.js';

Chart.register(BarController, BarElement, DoughnutController, ArcElement, CategoryScale, LinearScale, Tooltip, Legend);

const css = getComputedStyle(document.documentElement);
const token = (name, fallback) => (css.getPropertyValue(name) || '').trim() || fallback;
const muted = token('--bs-secondary-color', '#64748b');
const grid = 'rgba(148, 163, 184, 0.18)';
const number = (v) => Number(v || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
const compact = (v) => Math.abs(v) >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : Math.abs(v) >= 1e3 ? (v / 1e3).toFixed(0) + 'K' : v;

Chart.defaults.font.family = token('--bs-body-font-family', 'Inter, system-ui, sans-serif');
Chart.defaults.font.size = 12;
Chart.defaults.color = muted;
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 8;

const REQUIRED = '#3b82f6';
const PAID = '#10b981';
const statusColours = { Done: '#10b981', Pending: '#f59e0b', Hold: '#6366f1', Suspended: '#ef4444' };

function mount(id, config) {
    const el = document.getElementById(id);
    if (el) {
        new Chart(el, config);
    }
}

function legend() {
    return { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 14 } };
}

function doughnut(id, labels, values, colours, animation) {
    mount(id, {
        type: 'doughnut',
        data: { labels, datasets: [{ data: values, backgroundColor: colours, borderWidth: 2, borderColor: '#fff' }] },
        options: {
            animation,
            maintainAspectRatio: false,
            cutout: '66%',
            plugins: {
                legend: legend(),
                tooltip: { callbacks: { label: (c) => ` ${c.label}: ${number(c.parsed)}` } },
            },
        },
    });
}

// One horizontal pair of bars (required / paid) per name.
function pairBars(id, rows, animation) {
    mount(id, {
        type: 'bar',
        data: {
            labels: rows.map((r) => r.name),
            datasets: [
                { label: 'Required', data: rows.map((r) => r.required), backgroundColor: REQUIRED, borderRadius: 4, barThickness: 10 },
                { label: 'Paid', data: rows.map((r) => r.paid), backgroundColor: PAID, borderRadius: 4, barThickness: 10 },
            ],
        },
        options: {
            indexAxis: 'y',
            animation,
            maintainAspectRatio: false,
            plugins: { legend: legend(), tooltip: { callbacks: { label: (c) => ` ${c.dataset.label}: ${number(c.parsed.x)}` } } },
            scales: {
                x: { beginAtZero: true, grid: { color: grid }, ticks: { callback: compact } },
                y: { grid: { display: false } },
            },
        },
    });
}

function init() {
    const source = document.getElementById('rq-chart-data');
    if (!source) {
        return;
    }

    const d = JSON.parse(source.textContent);
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const animation = reduced ? false : { duration: 800, easing: 'easeOutQuart' };

    if (d.statuses.some((s) => s.value > 0)) {
        doughnut('rqStatusChart', d.statuses.map((s) => s.name), d.statuses.map((s) => s.value),
            d.statuses.map((s) => statusColours[s.name] || '#94a3b8'), animation);
    }

    if (d.types.length) {
        doughnut('rqTypeChart', d.types.map((t) => t.name), d.types.map((t) => t.paid),
            ['#3b82f6', '#10b981', '#f59e0b', '#8b5cf6', '#ef4444', '#06b6d4'], animation);
    }

    pairBars('rqCategoryChart', d.categories, animation);
    pairBars('rqDepartmentChart', d.departments, animation);

    mount('rqMonthChart', {
        type: 'bar',
        data: {
            labels: d.months.map((m) => m.label),
            datasets: [
                { label: 'Required', data: d.months.map((m) => m.required), backgroundColor: REQUIRED, borderRadius: 5, maxBarThickness: 34 },
                { label: 'Paid', data: d.months.map((m) => m.paid), backgroundColor: PAID, borderRadius: 5, maxBarThickness: 34 },
            ],
        },
        options: {
            animation,
            maintainAspectRatio: false,
            plugins: { legend: legend(), tooltip: { callbacks: { label: (c) => ` ${c.dataset.label}: ${number(c.parsed.y)}` } } },
            scales: {
                y: { beginAtZero: true, grid: { color: grid }, ticks: { callback: compact } },
                x: { grid: { display: false } },
            },
        },
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
