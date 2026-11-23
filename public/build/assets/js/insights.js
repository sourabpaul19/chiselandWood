/* ChiselWood Insights – shared chart + export helpers for the dashboard and reports.
   Requires Chart.js 4 (loaded by the layout). Exposes window.Insights. */
(function () {
    'use strict';

    var css = getComputedStyle(document.documentElement);
    var v = function (name, fallback) { return (css.getPropertyValue(name) || '').trim() || fallback; };

    var palette = [
        v('--ins-c1', '#9d4f1e'), v('--ins-c2', '#0f766e'), v('--ins-c3', '#d08a1f'),
        v('--ins-c4', '#3f5f8a'), v('--ins-c5', '#6b8e4e'), v('--ins-c6', '#8a4f7d'),
        v('--ins-c7', '#c2566b'), v('--ins-c8', '#6f6a64')
    ];
    var colors = {
        brand: palette[0], teal: palette[1], amber: palette[2], blue: palette[3], sage: palette[4], plum: palette[5],
        pos: v('--ins-pos', '#1a7f5a'), neg: v('--ins-neg', '#c23b33'), warn: v('--ins-warn', '#b86e00'),
        muted: v('--ins-muted', '#7d746d'), line: v('--ins-line', '#ece6e1'), ink: v('--ins-ink', '#1f1a17')
    };

    /* ---------- Indian number formatting ---------- */
    var inrFmt = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 });
    var inrFmt2 = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function inr(n, decimals) {
        n = Number(n) || 0;
        var s = (decimals ? inrFmt2 : inrFmt).format(Math.abs(n));
        return (n < 0 ? '-₹' : '₹') + s;
    }

    /* ₹1.2Cr / ₹12.5L / ₹45.3K – for axes and compact labels */
    function inrShort(n) {
        n = Number(n) || 0;
        var a = Math.abs(n), sign = n < 0 ? '-' : '';
        if (a >= 1e7) return sign + '₹' + trim(a / 1e7) + 'Cr';
        if (a >= 1e5) return sign + '₹' + trim(a / 1e5) + 'L';
        if (a >= 1e3) return sign + '₹' + trim(a / 1e3) + 'K';
        return sign + '₹' + Math.round(a);
    }
    function trim(x) { return (x >= 100 ? x.toFixed(0) : x.toFixed(1)).replace(/\.0$/, ''); }

    function alpha(hex, a) {
        var h = hex.replace('#', '');
        var r = parseInt(h.substr(0, 2), 16), g = parseInt(h.substr(2, 2), 16), b = parseInt(h.substr(4, 2), 16);
        return 'rgba(' + r + ',' + g + ',' + b + ',' + a + ')';
    }

    /* ---------- Chart.js defaults ---------- */
    function setupDefaults() {
        if (!window.Chart || setupDefaults.done) return;
        setupDefaults.done = true;
        var C = window.Chart;
        C.defaults.font.family = '"Plus Jakarta Sans", system-ui, sans-serif';
        C.defaults.font.size = 12;
        C.defaults.color = colors.muted;
        C.defaults.borderColor = colors.line;
        C.defaults.maintainAspectRatio = false;
        C.defaults.plugins.legend.display = false;
        C.defaults.plugins.tooltip.backgroundColor = '#1f1a17';
        C.defaults.plugins.tooltip.titleColor = '#fff';
        C.defaults.plugins.tooltip.bodyColor = '#f1ece8';
        C.defaults.plugins.tooltip.padding = 10;
        C.defaults.plugins.tooltip.cornerRadius = 8;
        C.defaults.plugins.tooltip.boxPadding = 4;
        C.defaults.plugins.tooltip.usePointStyle = true;
        C.defaults.elements.bar.borderRadius = 5;
        C.defaults.elements.line.tension = 0.35;
        C.defaults.elements.line.borderWidth = 2.5;
        C.defaults.elements.point.radius = 0;
        C.defaults.elements.point.hoverRadius = 5;
        C.defaults.elements.point.hitRadius = 12;
        C.defaults.interaction = { mode: 'index', intersect: false };
        C.defaults.animation.duration = 650;
    }

    function moneyTooltip(ctx) {
        var label = ctx.dataset.label ? ctx.dataset.label + ': ' : '';
        var val = ctx.parsed && typeof ctx.parsed === 'object' ? (ctx.parsed.y !== undefined ? ctx.parsed.y : ctx.parsed.x) : ctx.parsed;
        if (ctx.chart.config.type === 'doughnut') val = ctx.parsed;
        return ' ' + label + inr(val);
    }

    function axes(opts) {
        opts = opts || {};
        var money = opts.money !== false;
        var horizontal = !!opts.horizontal;
        var valueAxis = {
            beginAtZero: true,
            grid: { color: alpha(colors.line.length === 7 ? colors.line : '#ece6e1', 1), drawTicks: false },
            border: { display: false },
            ticks: { padding: 8, maxTicksLimit: 6, callback: function (x) { return money ? inrShort(x) : x; } },
            stacked: !!opts.stacked
        };
        var catAxis = {
            grid: { display: false },
            border: { display: false },
            ticks: { padding: 6, autoSkip: true, maxRotation: 0 },
            stacked: !!opts.stacked
        };
        return horizontal ? { x: valueAxis, y: catAxis } : { x: catAxis, y: valueAxis };
    }

    function make(el, config) {
        setupDefaults();
        var canvas = typeof el === 'string' ? document.getElementById(el) : el;
        if (!canvas || !window.Chart) return null;
        return new window.Chart(canvas, config);
    }

    /* Bar / line / combo chart. datasets: [{label, data, color, type?, fill?, dashed?, stack?, yAxisID?}] */
    function chart(el, labels, datasets, opts) {
        opts = opts || {};
        var ds = datasets.map(function (d, i) {
            var c = d.color || palette[i % palette.length];
            var type = d.type || opts.type || 'bar';
            var o = {
                type: type,
                label: d.label,
                data: d.data,
                order: d.order !== undefined ? d.order : (type === 'line' ? 0 : 1),
                stack: d.stack
            };
            if (type === 'line') {
                o.borderColor = c;
                o.backgroundColor = d.fill ? function (context) {
                    var area = context.chart.chartArea;
                    if (!area) return alpha(c, .12);
                    var g = context.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                    g.addColorStop(0, alpha(c, .22));
                    g.addColorStop(1, alpha(c, 0));
                    return g;
                } : c;
                o.fill = !!d.fill;
                o.pointBackgroundColor = c;
                if (d.dashed) o.borderDash = [6, 5];
                if (d.points) o.pointRadius = 3;
            } else {
                o.backgroundColor = d.colors || (d.soft ? alpha(c, .25) : c);
                o.hoverBackgroundColor = d.colors || c;
                o.maxBarThickness = opts.barMax || 34;
                o.categoryPercentage = .72;
                o.barPercentage = .9;
            }
            return o;
        });

        return make(el, {
            type: opts.type || 'bar',
            data: { labels: labels, datasets: ds },
            options: {
                indexAxis: opts.horizontal ? 'y' : 'x',
                scales: axes(opts),
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: opts.money === false ? undefined : moneyTooltip } }
                }
            }
        });
    }

    /* Doughnut with a centre total. */
    function donut(el, labels, data, opts) {
        opts = opts || {};
        var cols = opts.colors || labels.map(function (_, i) { return palette[i % palette.length]; });
        var total = data.reduce(function (a, b) { return a + (Number(b) || 0); }, 0);
        var centre = {
            id: 'centreText',
            afterDraw: function (c) {
                var area = c.chartArea; if (!area) return;
                var x = (area.left + area.right) / 2, y = (area.top + area.bottom) / 2, ctx = c.ctx;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = colors.muted;
                ctx.font = '600 11px "Plus Jakarta Sans", sans-serif';
                ctx.fillText(opts.centreLabel || 'Total', x, y - 11);
                ctx.fillStyle = colors.ink;
                ctx.font = '800 17px "Plus Jakarta Sans", sans-serif';
                ctx.fillText(opts.money === false ? String(total) : inrShort(total), x, y + 9);
                ctx.restore();
            }
        };
        return make(el, {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: data, backgroundColor: cols, borderColor: '#fff', borderWidth: 3, hoverOffset: 6 }] },
            options: {
                cutout: '70%',
                interaction: { mode: 'nearest', intersect: true },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                var pct = total ? (ctx.parsed / total * 100).toFixed(1) : 0;
                                return ' ' + ctx.label + ': ' + (opts.money === false ? ctx.parsed : inr(ctx.parsed)) + ' (' + pct + '%)';
                            }
                        }
                    }
                }
            },
            plugins: [centre]
        });
    }

    /* Tiny sparkline inside KPI cards. */
    function spark(el, data, color, light) {
        var c = color || colors.brand;
        return make(el, {
            type: 'line',
            data: { labels: data.map(function (_, i) { return i; }), datasets: [{ data: data, borderColor: light ? 'rgba(255,255,255,.85)' : c, borderWidth: 2, fill: true, backgroundColor: light ? 'rgba(255,255,255,.12)' : alpha(c, .1), tension: .4, pointRadius: 0 }] },
            options: {
                animation: false,
                plugins: { legend: { display: false }, tooltip: { enabled: false } },
                scales: { x: { display: false }, y: { display: false, beginAtZero: true } },
                layout: { padding: 0 },
                events: []
            }
        });
    }

    /* ---------- CSV export from any table[data-export="filename"] ---------- */
    function exportCsv(tableOrId, filename) {
        var table = typeof tableOrId === 'string' ? document.getElementById(tableOrId) : tableOrId;
        if (!table) return;
        var rows = [];
        table.querySelectorAll('tr').forEach(function (tr) {
            if (tr.closest('.no-export')) return;
            var cells = [];
            tr.querySelectorAll('th, td').forEach(function (cell) {
                // textContent ignores CSS text-transform, so headers keep their real case.
                var text = (cell.getAttribute('data-value') !== null ? cell.getAttribute('data-value') : cell.textContent)
                    .replace(/\s+/g, ' ').trim();
                // "₹1,52,862.50" / "−₹3,838.99" / "45.5%" -> plain numbers Excel can sum.
                var money = text.match(/^([−-])?\s*₹\s*([\d,]+(?:\.\d+)?)$/);
                if (money) text = (money[1] ? '-' : '') + money[2].replace(/,/g, '');
                var pct = text.match(/^([+−-])?([\d.]+)%$/);
                if (pct) text = (pct[1] === '−' || pct[1] === '-' ? '-' : '') + pct[2];
                cells.push('"' + text.replace(/"/g, '""') + '"');
            });
            if (cells.length) rows.push(cells.join(','));
        });
        var blob = new Blob(['﻿' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = (filename || table.getAttribute('data-export') || 'report') + '.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-ins-export]');
        if (btn) {
            e.preventDefault();
            var target = btn.getAttribute('data-ins-export');
            var table = target ? document.getElementById(target) : document.querySelector('table[data-export]');
            exportCsv(table, btn.getAttribute('data-filename'));
        }
        if (e.target.closest('[data-ins-print]')) {
            e.preventDefault();
            window.print();
        }
    });

    window.Insights = {
        palette: palette, colors: colors, alpha: alpha,
        inr: inr, inrShort: inrShort,
        chart: chart, donut: donut, spark: spark,
        exportCsv: exportCsv
    };
})();
