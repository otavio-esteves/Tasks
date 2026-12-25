const countFormat = new Intl.NumberFormat('pt-BR');
const percentFormat = new Intl.NumberFormat('pt-BR', {
    style: 'percent',
    maximumFractionDigits: 1,
});
const dateFormat = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeZone: 'UTC' });

document.addEventListener('alpine:init', () => {
    window.Alpine.data('taskProgressChart', (periods) => {
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const animation = () => motion.matches ? false : { duration: 520, easing: 'easeOutCubic' };
        let chart;
        let themeObserver;
        let loading = false;
        let destroyed = false;

        function updateMotion() {
            chart.stop();
            chart.options.animation = animation();
            chart.update('none');
        }

        return {
            periods,
            showData: false,
            pageSize: 24,
            offset: Math.max(0, periods.length - 24),
            maximum: Math.max(1, ...periods.map(period => period.value)),
            get lastOffset() {
                return Math.max(0, periods.length - this.pageSize);
            },
            get visiblePeriods() {
                return periods.slice(this.offset, this.offset + this.pageSize);
            },
            get rangeLabel() {
                const visible = this.visiblePeriods;
                return visible.length ? this.formatDate(visible[0].date) + ' – ' + this.formatDate(visible.at(-1).date) : '';
            },
            formatDate(date) {
                return dateFormat.format(new Date(date));
            },
            formatPercentage(value) {
                return value === null ? '—' : value.toFixed(1).replace('.', ',') + '%';
            },
            moveColumns(direction) {
                this.offset = Math.min(this.lastOffset, Math.max(0, this.offset + direction * this.pageSize));
                this.$refs.periodScroller.scrollLeft = 0;
            },
            showRecent() {
                this.offset = this.lastOffset;
                this.$nextTick(() => {
                    this.$refs.periodScroller.scrollLeft = this.$refs.periodScroller.scrollWidth;
                });
            },
            async draw() {
                if (chart || loading) return;

                loading = true;
                const {
                    Chart, CategoryScale, LinearScale, LineController, LineElement, PointElement, Tooltip,
                } = await import('chart.js');

                if (destroyed) return;

                Chart.register(CategoryScale, LinearScale, LineController, LineElement, PointElement, Tooltip);

                const canvas = this.$refs.chart;
                const themeColor = (token) => `hsl(${getComputedStyle(canvas).getPropertyValue(token)})`;
                const ticks = { color: () => themeColor('--muted-foreground') };
                const progressColor = '#3b82f6';
                const completionColor = '#059669';
                const completionPoints = periods.filter((period) => period.completion_percentage !== null).length;

                chart = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: periods.map((period) => period.label),
                        datasets: [
                            {
                                label: 'Em andamento',
                                data: periods.map((period) => period.in_progress),
                                yAxisID: 'inProgress',
                                borderColor: progressColor,
                                backgroundColor: progressColor,
                                pointRadius: periods.length <= 24 ? 3 : 0,
                            },
                            {
                                label: 'Taxa de conclusão',
                                data: periods.map((period) => period.completion_percentage),
                                yAxisID: 'completion',
                                borderColor: completionColor,
                                backgroundColor: completionColor,
                                borderDash: [5, 4],
                                pointRadius: completionPoints <= 24 ? 3 : 0,
                                spanGaps: true,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: animation(),
                        interaction: { mode: 'index', intersect: false },
                        elements: { line: { borderWidth: 2 }, point: { hoverRadius: 5 } },
                        scales: {
                            x: { ticks: { ...ticks, maxRotation: 0 }, grid: { display: false } },
                            inProgress: {
                                type: 'linear',
                                position: 'left',
                                min: 0,
                                suggestedMax: 1,
                                ticks: { ...ticks, precision: 0, maxTicksLimit: 5 },
                                grid: { color: () => themeColor('--border') },
                            },
                            completion: {
                                type: 'linear',
                                position: 'right',
                                min: 0,
                                max: 100,
                                ticks: { ...ticks, stepSize: 25, callback: (value) => `${value}%` },
                                grid: { drawOnChartArea: false },
                            },
                        },
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    title: ([item]) => {
                                        const period = periods[item.dataIndex];
                                        return `${period.label} · ${dateFormat.format(new Date(period.date))}`;
                                    },
                                    label: ({ dataset, parsed }) => {
                                        const value = dataset.yAxisID === 'completion'
                                            ? percentFormat.format(parsed.y / 100)
                                            : countFormat.format(parsed.y);
                                        return `${dataset.label}: ${value}`;
                                    },
                                },
                            },
                        },
                    },
                });

                motion.addEventListener('change', updateMotion);
                themeObserver = new MutationObserver(() => chart.update('none'));
                themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            },

            destroy() {
                destroyed = true;
                motion.removeEventListener('change', updateMotion);
                themeObserver?.disconnect();
                chart?.destroy();
            },
        };
    });
});
