<template>
    <div>
        <div v-if="!hasSeries" class="flex items-center justify-center text-gray-400 dark:text-gray-500 text-sm" :style="{ height: height + 'px' }">
            No trend data for this period.
        </div>
        <div v-else :style="{ height: height + 'px' }">
            <component
                :is="chartComponent"
                :data="chartData"
                :options="chartOptions"
            />
        </div>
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

const DEFAULT_PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6']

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

const chartComponent = computed(() => (props.type === 'bar' ? Bar : Line))

const chartData = computed(() => {
    if (!hasSeries.value) {
        return { labels: [], datasets: [] }
    }

    const labels = props.series.map((row) => row.date)

    const datasets = props.metrics.map((metric, index) => {
        const color = metric.color ?? DEFAULT_PALETTE[index % DEFAULT_PALETTE.length]
        const isArea = props.type === 'area'

        let backgroundColor
        if (isArea) {
            backgroundColor = hexToRgba(color, 0.15)
        } else if (props.type === 'bar') {
            backgroundColor = hexToRgba(color, 0.8)
        } else {
            backgroundColor = 'transparent'
        }

        return {
            label: metric.label,
            data: props.series.map((row) => row[metric.key] ?? null),
            borderColor: color,
            backgroundColor,
            fill: isArea,
            tension: 0.35,
            pointRadius: props.series.length > 60 ? 0 : 3,
            pointHoverRadius: 5,
            yAxisID: metric.yAxisID ?? 'y',
            borderWidth: 2,
        }
    })

    return { labels, datasets }
})

const chartOptions = computed(() => ({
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
                color: 'rgb(107 114 128)',
                boxWidth: 12,
                padding: 16,
                font: { size: 12 },
            },
        },
        tooltip: {
            backgroundColor: 'rgba(17, 24, 39, 0.9)',
            titleColor: 'rgb(243 244 246)',
            bodyColor: 'rgb(209 213 219)',
            borderColor: 'rgba(75 85 99 / 0.4)',
            borderWidth: 1,
            padding: 10,
        },
    },
    scales: {
        x: {
            grid: {
                color: 'rgba(156 163 175 / 0.1)',
                drawTicks: false,
            },
            ticks: {
                color: 'rgb(156 163 175)',
                maxRotation: 45,
                font: { size: 11 },
                maxTicksLimit: 12,
            },
        },
        y: {
            grid: {
                color: 'rgba(156 163 175 / 0.1)',
            },
            ticks: {
                color: 'rgb(156 163 175)',
                font: { size: 11 },
                callback: (value) =>
                    typeof value === 'number' && value >= 1000
                        ? value.toLocaleString()
                        : value,
            },
        },
    },
}))
</script>
