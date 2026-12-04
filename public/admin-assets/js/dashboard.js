/*
========================================================================
   OYSTERCHECKS ADMIN · Dashboard charts
   Same ApexCharts styling as the Spark Admin template, fed with live data
   from window.OysterDashboard (rendered by DashboardController).
========================================================================
*/
document.addEventListener('DOMContentLoaded', function () {
    const data = window.OysterDashboard;
    if (!data || !window.ApexCharts) return;

    const font = 'IBM Plex Sans, sans-serif';
    const forest = '#0B3B36';
    const mint = '#4FD1BF';

    // Alert throughput: raised vs closed per month (template "Revenue" bar chart)
    const alertsChartEl = document.querySelector('#alerts-chart');
    if (alertsChartEl) {
        new ApexCharts(alertsChartEl, {
            series: [
                { name: 'Raised', data: data.trend.raised },
                { name: 'Closed', data: data.trend.closed }
            ],
            chart: { type: 'bar', height: 240, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: font },
            colors: [forest, mint],
            states: { hover: { filter: { type: 'none' } } },
            plotOptions: { bar: { horizontal: false, columnWidth: '48%', borderRadius: 4, borderRadiusApplication: 'end' } },
            dataLabels: { enabled: false },
            stroke: { show: true, width: 2, colors: ['transparent'] },
            legend: { show: false },
            grid: { borderColor: '#E2E5E9', strokeDashArray: 4, xaxis: { lines: { show: false } }, padding: { top: 0, right: 0, bottom: 0, left: 0 } },
            xaxis: {
                categories: data.trend.labels,
                labels: { style: { colors: '#687280', fontSize: '11px', fontWeight: 500 } },
                axisBorder: { show: false },
                axisTicks: { show: false }
            },
            yaxis: { labels: { style: { colors: '#687280', fontSize: '11px' }, formatter: function (v) { return Math.round(v); } } },
            fill: { opacity: 1 },
            tooltip: { theme: 'dark', y: { formatter: function (v) { return v + ' alerts'; } } }
        }).render();
    }

    // Residual risk profile donut (template "Total View Performance")
    const donutEl = document.querySelector('#risk-donut');
    if (donutEl) {
        new ApexCharts(donutEl, {
            series: Object.values(data.residual),
            labels: Object.keys(data.residual),
            chart: { type: 'donut', height: 250, fontFamily: font },
            colors: ['#EF4444', '#F97316', mint, forest],
            states: { hover: { filter: { type: 'none' } } },
            legend: { show: false },
            dataLabels: { enabled: false },
            stroke: { width: 3, colors: ['#FFFFFF'] },
            plotOptions: {
                pie: {
                    donut: {
                        size: '72%',
                        labels: {
                            show: true,
                            name: { show: true, fontSize: '12px', fontWeight: 500, color: '#687280', offsetY: -8 },
                            value: { show: true, fontSize: '26px', fontWeight: 800, color: '#15191E', offsetY: 8 },
                            total: { show: true, label: 'Risks', fontSize: '11px', fontWeight: 500, color: '#687280', formatter: function () { return data.totalRisks; } }
                        }
                    }
                }
            },
            tooltip: { theme: 'dark' }
        }).render();
    }

    // Sparklines on the stat cards (fewer is better, so they use brand colours)
    const spark = function (selector, name, series, color) {
        const el = document.querySelector(selector);
        if (!el) return;
        new ApexCharts(el, {
            series: [{ name: name, data: series }],
            chart: { type: 'area', height: 45, sparkline: { enabled: true }, fontFamily: font },
            stroke: { curve: 'smooth', width: 2 },
            fill: { opacity: 0.12, type: 'solid' },
            colors: [color],
            tooltip: { fixed: { enabled: false }, x: { show: false }, y: { title: { formatter: function () { return name + ': '; } } }, marker: { show: false } }
        }).render();
    };
    spark('#alerts-sparkline', 'Alerts', data.alertsSpark, '#0E6B63');
    spark('#incidents-sparkline', 'Incidents', data.incidentsSpark, '#F97316');
});
