(() => {
    function parseTrend(canvas) {
        try {
            const parsed = JSON.parse(canvas.dataset.salesTrend || '{}');

            return {
                labels: Array.isArray(parsed.labels) ? parsed.labels : [],
                revenue: Array.isArray(parsed.data) ? parsed.data : [],
                orders: Array.isArray(parsed.orders) ? parsed.orders : [],
            };
        } catch {
            return {
                labels: [],
                revenue: [],
                orders: [],
            };
        }
    }

    function initStatisticsRuntime() {
        const root = document.querySelector('[data-statistics-runtime]');

        if (!root || root.dataset.statisticsRuntimeBound === '1') {
            return;
        }

        root.dataset.statisticsRuntimeBound = '1';

        const period = root.querySelector('[data-statistics-period]');
        const customDates = root.querySelector('[data-custom-dates]');

        const syncCustomDates = () => {
            if (!period || !customDates) {
                return;
            }

            customDates.hidden = period.value !== 'custom';
        };

        period?.addEventListener('change', syncCustomDates);
        syncCustomDates();

        const canvas = root.querySelector('[data-sales-trend-chart]');
        const ChartCtor = window.Chart;

        if (!canvas || typeof ChartCtor !== 'function') {
            return;
        }

        const trend = parseTrend(canvas);
        const mode = canvas.dataset.chartMode === 'orders'
            ? 'orders'
            : 'revenue';

        const isOrders = mode === 'orders';

        const money = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' });
        const whole = new Intl.NumberFormat('de-DE');

        const chart = new ChartCtor(canvas, {
            type: 'line',
            data: {
                labels: trend.labels,
                datasets: [
                    {
                        label: isOrders ? 'Verkäufe' : 'Umsatz',
                        data: isOrders ? trend.orders : trend.revenue,
                        borderWidth: 2,
                        tension: 0,
                        fill: true,
                        pointRadius: trend.labels.length > 40 ? 0 : 4,
                        pointHoverRadius: 6,
                        pointBorderWidth: 2,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        displayColors: false,
                        callbacks: {
                            label: (item) => isOrders
                                ? `${whole.format(item.parsed.y)} Verkäufe`
                                : money.format(item.parsed.y),
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 14 } },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        ticks: {
                            maxTicksLimit: 5,
                            callback: (value) => whole.format(value),
                            ...(isOrders ? { precision: 0 } : {}),
                        },
                    },
                },
            },
        });

        /** Farben kommen aus dem aktuellen Design und wechseln mit Hell/Dunkel. */
        const paint = () => {
            const css = getComputedStyle(canvas);
            const color = (name) => css.getPropertyValue(name).trim();
            const line = chart.data.datasets[0];

            line.borderColor = line.pointBackgroundColor = line.pointHoverBackgroundColor = color('--accl');
            line.pointBorderColor = line.pointHoverBorderColor = color('--panel');
            line.backgroundColor = `${color('--accl')}22`;
            Object.values(chart.options.scales).forEach((scale) => {
                scale.ticks.color = color('--ink2');
                scale.grid.color = color('--line');
            });
            chart.update('none');
        };

        paint();
        document.addEventListener('erp:theme', paint);
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initStatisticsRuntime,
            { once: true }
        );
    } else {
        initStatisticsRuntime();
    }
})();
