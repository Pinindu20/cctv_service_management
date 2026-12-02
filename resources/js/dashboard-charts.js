import Chart from 'chart.js/auto';

const chartInstances = {};

const palette = {
    brand600: '#1d4ed8',
    brand500: '#2563eb',
    brand400: '#60a5fa',
    brand100: '#dbeafe',
    navy900: '#0f1e3a',
    navy700: '#223b66',
    sky500: '#0ea5e9',
    emerald500: '#10b981',
    amber500: '#f59e0b',
    rose500: '#ef4444',
    indigo500: '#6366f1',
    slate400: '#94a3b8',
};

const baseFont = {
    family: "'Plus Jakarta Sans', 'Inter', ui-sans-serif, system-ui, sans-serif",
    size: 11,
};

function destroyChart(id) {
    if (chartInstances[id]) {
        chartInstances[id].destroy();
        delete chartInstances[id];
    }
}

function mountChart(canvasId, config) {
    const el = document.getElementById(canvasId);
    if (!el) return;

    destroyChart(canvasId);
    chartInstances[canvasId] = new Chart(el, config);
}

export function renderAdminDashboardCharts(charts) {
    if (!charts || !document.getElementById('chart-monthly-complaints')) {
        return;
    }

    Chart.defaults.font = baseFont;
    Chart.defaults.color = '#64748b';

    // 1. Monthly Complaint Trends (Line)
    mountChart('chart-monthly-complaints', {
        type: 'line',
        data: {
            labels: charts.monthly_complaint_trends?.labels ?? [],
            datasets: [
                {
                    label: 'Submitted',
                    data: charts.monthly_complaint_trends?.total ?? [],
                    borderColor: palette.brand600,
                    backgroundColor: 'rgba(37, 99, 235, 0.10)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointRadius: 3,
                },
                {
                    label: 'Resolved',
                    data: charts.monthly_complaint_trends?.resolved ?? [],
                    borderColor: palette.emerald500,
                    backgroundColor: 'rgba(16, 185, 129, 0.08)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: 3,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top', align: 'end' } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } },
            },
        },
    });

    // 2. Complaints by Status (Doughnut)
    mountChart('chart-complaints-status', {
        type: 'doughnut',
        data: {
            labels: charts.complaints_by_status?.labels ?? [],
            datasets: [
                {
                    data: charts.complaints_by_status?.values ?? [],
                    backgroundColor: [
                        palette.amber500,
                        palette.sky500,
                        palette.brand500,
                        palette.indigo500,
                        palette.navy700,
                        palette.emerald500,
                        palette.rose500,
                        palette.slate400,
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%',
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 12 } } },
        },
    });

    // 3. Complaints by Category (Horizontal Bar)
    mountChart('chart-complaints-category', {
        type: 'bar',
        data: {
            labels: charts.complaints_by_category?.labels ?? [],
            datasets: [
                {
                    label: 'Complaints',
                    data: charts.complaints_by_category?.values ?? [],
                    backgroundColor: palette.brand600,
                    borderRadius: 6,
                    barThickness: 18,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
                y: { grid: { display: false } },
            },
        },
    });

    // 4. District-wise Complaints (Bar)
    mountChart('chart-district-complaints', {
        type: 'bar',
        data: {
            labels: charts.district_wise_complaints?.labels ?? [],
            datasets: [
                {
                    label: 'Complaints',
                    data: charts.district_wise_complaints?.values ?? [],
                    backgroundColor: palette.navy900,
                    borderRadius: 6,
                    maxBarThickness: 32,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } },
            },
        },
    });

    // 5. Technician Performance (Grouped Bar)
    mountChart('chart-technician-performance', {
        type: 'bar',
        data: {
            labels: charts.technician_performance?.labels ?? [],
            datasets: [
                {
                    label: 'Completed Jobs',
                    data: charts.technician_performance?.completed_jobs ?? [],
                    backgroundColor: palette.brand600,
                    borderRadius: 6,
                },
                {
                    label: 'Reports Submitted',
                    data: charts.technician_performance?.reports_submitted ?? [],
                    backgroundColor: palette.sky500,
                    borderRadius: 6,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top', align: 'end' } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } },
            },
        },
    });

    // 6. Customer Growth (Line + Bar)
    mountChart('chart-customer-growth', {
        type: 'line',
        data: {
            labels: charts.customer_growth?.labels ?? [],
            datasets: [
                {
                    label: 'Cumulative Customers',
                    data: charts.customer_growth?.cumulative_customers ?? [],
                    borderColor: palette.navy900,
                    backgroundColor: 'rgba(15, 30, 58, 0.08)',
                    fill: true,
                    tension: 0.3,
                    borderWidth: 2.5,
                },
                {
                    label: 'New Signups',
                    data: charts.customer_growth?.new_customers ?? [],
                    borderColor: palette.brand500,
                    backgroundColor: palette.brand500,
                    type: 'bar',
                    borderRadius: 5,
                    maxBarThickness: 24,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top', align: 'end' } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } },
            },
        },
    });
}

export function renderAdminAnalyticsCharts(payload) {
    if (!payload) return;

    const charts = payload.charts ?? {};
    const techMonthly = payload.technician_monthly ?? {};
    const seriesColors = [
        palette.brand600,
        palette.sky500,
        '#10b981',
        '#f59e0b',
        '#8b5cf6',
        '#ef4444',
        '#14b8a6',
    ];

    const lineBarOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
            x: { grid: { display: false } },
        },
    };

    mountChart('chart-analytics-daily', {
        type: 'line',
        data: {
            labels: charts.daily?.labels ?? [],
            datasets: [{
                label: 'Daily Complaints',
                data: charts.daily?.values ?? [],
                borderColor: palette.brand600,
                backgroundColor: 'rgba(29, 78, 216, 0.12)',
                fill: true,
                tension: 0.3,
                borderWidth: 2,
            }],
        },
        options: lineBarOptions,
    });

    mountChart('chart-analytics-weekly', {
        type: 'bar',
        data: {
            labels: charts.weekly?.labels ?? [],
            datasets: [{
                label: 'Weekly Complaints',
                data: charts.weekly?.values ?? [],
                backgroundColor: palette.sky500,
                borderRadius: 6,
            }],
        },
        options: lineBarOptions,
    });

    mountChart('chart-analytics-monthly', {
        type: 'line',
        data: {
            labels: charts.monthly?.labels ?? [],
            datasets: [{
                label: 'Monthly Complaints',
                data: charts.monthly?.values ?? [],
                borderColor: palette.navy900,
                backgroundColor: 'rgba(15, 30, 58, 0.10)',
                fill: true,
                tension: 0.3,
                borderWidth: 2.5,
            }],
        },
        options: lineBarOptions,
    });

    mountChart('chart-analytics-category', {
        type: 'doughnut',
        data: {
            labels: charts.by_category?.labels ?? [],
            datasets: [{
                data: charts.by_category?.values ?? [],
                backgroundColor: seriesColors,
                borderWidth: 0,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } },
        },
    });

    mountChart('chart-analytics-priority', {
        type: 'doughnut',
        data: {
            labels: charts.by_priority?.labels ?? [],
            datasets: [{
                data: charts.by_priority?.values ?? [],
                backgroundColor: (charts.by_priority?.colors ?? []).length
                    ? charts.by_priority.colors
                    : seriesColors,
                borderWidth: 0,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } },
        },
    });

    mountChart('chart-analytics-customer-registrations', {
        type: 'bar',
        data: {
            labels: charts.customer_registrations?.labels ?? [],
            datasets: [{
                label: 'New Customers',
                data: charts.customer_registrations?.values ?? [],
                backgroundColor: '#10b981',
                borderRadius: 6,
            }],
        },
        options: lineBarOptions,
    });

    mountChart('chart-analytics-district', {
        type: 'bar',
        data: {
            labels: charts.by_district?.labels ?? [],
            datasets: [{
                label: 'Complaints',
                data: charts.by_district?.values ?? [],
                backgroundColor: palette.brand500,
                borderRadius: 6,
            }],
        },
        options: { ...lineBarOptions, indexAxis: 'y' },
    });

    mountChart('chart-analytics-town', {
        type: 'bar',
        data: {
            labels: charts.by_town?.labels ?? [],
            datasets: [{
                label: 'Complaints',
                data: charts.by_town?.values ?? [],
                backgroundColor: '#8b5cf6',
                borderRadius: 6,
            }],
        },
        options: { ...lineBarOptions, indexAxis: 'y' },
    });

    mountChart('chart-analytics-tech-monthly', {
        type: 'line',
        data: {
            labels: techMonthly.labels ?? [],
            datasets: (techMonthly.datasets ?? []).map((ds, i) => ({
                label: ds.label,
                data: ds.data,
                borderColor: seriesColors[i % seriesColors.length],
                backgroundColor: seriesColors[i % seriesColors.length],
                tension: 0.25,
                borderWidth: 2,
                fill: false,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } },
            },
        },
    });
}

function bootChartsFromDom() {
    const dataEl = document.getElementById('admin-dashboard-charts-data');
    if (dataEl) {
        try {
            const parsed = JSON.parse(dataEl.textContent || '{}');
            renderAdminDashboardCharts(parsed);
        } catch (e) {
            console.error('Failed to parse dashboard chart data.', e);
        }
    }

    const analyticsEl = document.getElementById('admin-analytics-charts-data');
    if (analyticsEl) {
        try {
            const parsedAnalytics = JSON.parse(analyticsEl.textContent || '{}');
            renderAdminAnalyticsCharts(parsedAnalytics);
        } catch (e) {
            console.error('Failed to parse analytics chart data.', e);
        }
    }
}

document.addEventListener('DOMContentLoaded', bootChartsFromDom);
document.addEventListener('livewire:navigated', bootChartsFromDom);
window.addEventListener('admin-charts-updated', (event) => {
    if (event.detail?.charts) {
        renderAdminDashboardCharts(event.detail.charts);
    }
});
