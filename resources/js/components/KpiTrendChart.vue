<template>
    <div>
        <div v-if="!hasSeries" class="flex items-center justify-center nar-text-muted text-sm" :style="{ height: height + 'px' }">
            {{ t('No trend data for this period.') }}
        </div>
        <template v-else>
            <div :style="{ height: height + 'px' }">
                <component
                    :is="chartComponent"
                    :data="chartData"
                    :options="chartOptions"
                />
            </div>

            <!-- Single day: bars with the values written out (no line/axes to read them from) -->
            <ul v-if="isSinglePoint" class="flex flex-wrap gap-x-6 gap-y-1 mt-3 text-sm">
                <li v-for="(metric, index) in metrics" :key="metric.key" class="flex items-center gap-2">
                    <span class="inline-block w-2.5 h-2.5 rounded-sm" :style="{ background: colorOf(metric, index) }" />
                    <span class="nar-text-muted">{{ t(metric.label) }}</span>
                    <span class="font-semibold tabular-nums nar-text-strong">
                        {{ formatValue(series[0][metric.key], metric.format ?? 'number') }}
                    </span>
                </li>
            </ul>
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js'
import { Line, Bar } from 'vue-chartjs'
import { t } from '../utils/i18n.js'
import { formatValue, decimal } from '../utils/format.js'
import { palette, chartBase } from '../utils/kpiTheme.js'

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    Tooltip,
    Legend,
    Filler,
)


/**
 * Convert a 6-digit hex color to an rgba() string with the given alpha.
 */
function hexToRgba(hex, alpha) {
    const clean = hex.replace('#', '')
    const r = parseInt(clean.substring(0, 2), 16)
    const g = parseInt(clean.substring(2, 4), 16)
    const b = parseInt(clean.substring(4, 6), 16)
    return `rgba(${r}, ${g}, ${b}, ${alpha})`
}

const props = defineProps({
    series: {
        type: Array,
        default: () => [],
    },
    metrics: {
        type: Array,
        default: () => [],
    },
    type: {
        type: String,
        default: 'line',
        validator: (v) => ['line', 'area', 'bar'].includes(v),
    },
    height: {
        type: Number,
        default: 300,
    },
})

const hasSeries = computed(() => props.series.length > 0 && props.metrics.length > 0)

const isSinglePoint = computed(() => hasSeries.value && props.series.length < 2)

const effectiveType = computed(() => (isSinglePoint.value ? 'bar' : props.type))

const chartComponent = computed(() => (effectiveType.value === 'bar' ? Bar : Line))

const usesSecondAxis = computed(() => props.metrics.some((m) => m.yAxisID === 'y1'))

/** Culoarea din paleta temei (albastru, chihlimbar, gri-albăstrui…); `metric.color` o înlocuiește doar când e dată explicit. */
function colorOf(metric, index) {
    const series = palette().series

    return metric.color ?? series[index % series.length]
}

const chartData = computed(() => {
    if (!hasSeries.value) {
        return { labels: [], datasets: [] }
    }

    const labels = props.series.map((row) => row.date)

    const datasets = props.metrics.map((metric, index) => {
        const color = colorOf(metric, index)
        const isArea = effectiveType.value === 'area'

        let backgroundColor
        if (isArea) {
            backgroundColor = hexToRgba(color, 0.15)
        } else if (effectiveType.value === 'bar') {
            backgroundColor = hexToRgba(color, 0.8)
        } else {
            backgroundColor = 'transparent'
        }

        return {
            label: t(metric.label),
            data: props.series.map((row) => row[metric.key] ?? null),
            borderColor: color,
            backgroundColor,
            fill: isArea,
            tension: 0.35,
            pointRadius: props.series.length > 60 ? 0 : 3,
            pointHoverRadius: 5,
            yAxisID: metric.yAxisID ?? 'y',
            borderWidth: 2,
            ...(isSinglePoint.value ? { maxBarThickness: 64, borderRadius: 4 } : {}),
        }
    })

    return { labels, datasets }
})

const chartOptions = computed(() => { const base = chartBase(); return {
    responsive: true,
    maintainAspectRatio: false,
    interaction: {
        mode: 'index',
        intersect: false,
    },
    plugins: {
        legend: {
            position: 'top',
            labels: {
                ...base.legendLabels,
            },
        },
        tooltip: {
            ...base.tooltip,
            callbacks: {
                label(ctx) {
                    const metric = props.metrics[ctx.datasetIndex]

                    return ` ${ctx.dataset.label}: ${formatValue(ctx.parsed.y, metric?.format ?? 'number')}`
                },
            },
        },
    },
    scales: {
        x: {
            grid: {
                color: base.grid,
                drawTicks: false,
            },
            ticks: {
                ...base.tick,
                maxRotation: 45,
                maxTicksLimit: 12,
            },
        },
        y: {
            grid: {
                color: base.grid,
            },
            ticks: {
                ...base.tick,
                callback: (value) =>
                    typeof value === 'number' && value >= 1000
                        ? decimal(value, 0, 2)
                        : value,
            },
            beginAtZero: true,
        },
        ...(usesSecondAxis.value
            ? {
                y1: {
                    position: 'right',
                    beginAtZero: true,
                    grid: { drawOnChartArea: false },
                    ticks: { ...base.tick },
                },
            }
            : {}),
    },
} })
</script>
