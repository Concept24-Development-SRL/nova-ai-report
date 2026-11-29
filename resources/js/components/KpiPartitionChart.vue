<template>
    <div>
        <div v-if="!hasData" class="flex items-center justify-center nar-text-muted text-sm" :style="{ height: height + 'px' }">
            {{ t('No partition data for this period.') }}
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
import { t } from '../utils/i18n.js'
import { decimal } from '../utils/format.js'
import { palette, chartBase } from '../utils/kpiTheme.js'

ChartJS.register(ArcElement, Tooltip, Legend)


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
                    (item, i) => item.color ?? palette().series[i % palette().series.length],
                ),
                borderColor: palette().tip,
                borderWidth: 2,
                hoverOffset: 6,
            },
        ],
    }
})

const chartOptions = computed(() => { const base = chartBase(); return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            display: props.showLegend,
            position: 'bottom',
            labels: {
                ...base.legendLabels,
                padding: 14,
            },
        },
        tooltip: {
            ...base.tooltip,
            callbacks: {
                label(ctx) {
                    const value = ctx.parsed
                    const pct = total.value > 0 ? decimal((value / total.value) * 100, 1) : '0'
                    return ` ${ctx.label}: ${decimal(value, 0, 2)} (${pct}%)`
                },
            },
        },
    },
} })
</script>
