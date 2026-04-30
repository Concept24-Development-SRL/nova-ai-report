<template>
    <div>
        <div v-if="!hasData" class="flex items-center justify-center text-gray-400 dark:text-gray-500 text-sm" :style="{ height: height + 'px' }">
            No partition data for this period.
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
import { Chart as ChartJS, ArcElement, Tooltip, Legend } from 'chart.js'
import { Doughnut, Pie } from 'vue-chartjs'

ChartJS.register(ArcElement, Tooltip, Legend)

const DEFAULT_PALETTE = [
    '#3b82f6',
    '#10b981',
    '#f59e0b',
    '#ef4444',
    '#8b5cf6',
    '#06b6d4',
    '#ec4899',
    '#84cc16',
]

const props = defineProps({
    data: {
        type: Array,
        default: () => [],
    },
    type: {
        type: String,
        default: 'doughnut',
        validator: (v) => ['doughnut', 'pie'].includes(v),
    },
    height: {
        type: Number,
        default: 280,
    },
    showLegend: {
        type: Boolean,
        default: true,
    },
})

const hasData = computed(() => props.data.length > 0)

const chartComponent = computed(() => (props.type === 'pie' ? Pie : Doughnut))

const total = computed(() => props.data.reduce((sum, item) => sum + (item.value ?? 0), 0))

const chartData = computed(() => {
    if (!hasData.value) {
        return { labels: [], datasets: [] }
    }

    return {
        labels: props.data.map((item) => item.label),
        datasets: [
            {
                data: props.data.map((item) => item.value ?? 0),
                backgroundColor: props.data.map(
                    (item, i) => item.color ?? DEFAULT_PALETTE[i % DEFAULT_PALETTE.length],
                ),
                borderColor: 'rgba(17, 24, 39, 0.08)',
                borderWidth: 2,
                hoverOffset: 6,
            },
        ],
    }
})

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            display: props.showLegend,
            position: 'bottom',
            labels: {
                color: 'rgb(107 114 128)',
                boxWidth: 12,
                padding: 14,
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
            callbacks: {
                label(ctx) {
                    const value = ctx.parsed
                    const pct = total.value > 0 ? ((value / total.value) * 100).toFixed(1) : '0'
                    return ` ${ctx.label}: ${value.toLocaleString()} (${pct}%)`
                },
            },
        },
    },
}))
</script>
