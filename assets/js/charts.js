/**
 * Chart rendering logic using ApexCharts
 */

function escHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function toNum(value) {
    const n = Number(value);
    return Number.isFinite(n) ? n : 0;
}

function shortLabel(value, maxLength = 20) {
    const txt = String(value || '').trim();
    if (txt.length <= maxLength) return txt || '-';
    return `${txt.slice(0, maxLength - 1)}...`;
}

let publicChartInstances = [];

function destroyPublicCharts() {
    publicChartInstances.forEach((chart) => {
        try {
            if (chart && typeof chart.destroy === 'function') chart.destroy();
        } catch (_) {
            // no-op
        }
    });
    publicChartInstances = [];
}

function mountPublicChart(selector, options) {
    const el = document.querySelector(selector);
    if (!el || typeof ApexCharts === 'undefined') return null;
    const chart = new ApexCharts(el, options);
    chart.render();
    publicChartInstances.push(chart);
    return chart;
}

function getChartHeight(selector, fallback = 220, minHeight = 140) {
    const el = document.querySelector(selector);
    if (!el) return fallback;
    const h = Math.floor(el.getBoundingClientRect().height || 0);
    if (!Number.isFinite(h) || h <= 0) return fallback;
    return Math.max(minHeight, h);
}

export function renderPublicCharts(clubs) {
    const container = document.getElementById('charts-container');
    destroyPublicCharts();
    if (!container) return;
    container.innerHTML = '';
    container.classList.add('hidden');
}

export function renderAdminCharts(data) {
    const container = document.getElementById('admin-charts-grid');
    if (!container || !data) return;

    const { popular_clubs, students } = data;

    container.innerHTML = `
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <!-- Chart 1: Registration Status -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="w-1 h-6 bg-blue-500 rounded-full"></span>
                    การลงทะเบียน
                </h3>
                <div id="admin-chart-reg" class="w-full h-64"></div>
            </div>

            <!-- Chart 2: Popular Clubs -->
            <div class="col-span-1 md:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                 <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="w-1 h-6 bg-pink-500 rounded-full"></span>
                    5 อันดับชุมนุมยอดนิยม
                </h3>
                <div id="admin-chart-popular" class="w-full h-64"></div>
            </div>
        </div>
    `;

    // 1. Donut: Registration
    const regOptions = {
        series: [parseInt(students.registered), parseInt(students.unregistered)],
        labels: ['ลงทะเบียนแล้ว', 'ยังไม่ลงทะเบียน'],
        chart: { type: 'donut', height: 260, fontFamily: 'Sarabun' },
        colors: ['#22c55e', '#ef4444'],
        dataLabels: { enabled: false },
        legend: { position: 'bottom' },
        plotOptions: {
            pie: {
                donut: {
                    labels: {
                        show: true,
                        total: { show: true, label: 'นักเรียนทั้งหมด', formatter: () => students.total }
                    }
                }
            }
        }
    };
    new ApexCharts(document.querySelector("#admin-chart-reg"), regOptions).render();

    // 2. Bar: Popular Clubs
    const popOptions = {
        series: [{
            name: 'ยอดจอง',
            data: popular_clubs.map(c => c.student_count)
        }],
        chart: { type: 'bar', height: 260, fontFamily: 'Sarabun', toolbar: { show: false } },
        colors: ['#ec4899'],
        plotOptions: {
            bar: { borderRadius: 4, horizontal: true, barHeight: '50%' }
        },
        xaxis: {
            categories: popular_clubs.map(c => c.name),
        },
        dataLabels: {
            enabled: true,
            formatter: (val, opt) => {
                const max = popular_clubs[opt.dataPointIndex].max_seats;
                return `${val} / ${max}`;
            }
        },
        tooltip: {
            y: { formatter: (val) => val + " คน" }
        }
    };
    new ApexCharts(document.querySelector("#admin-chart-popular"), popOptions).render();
}
