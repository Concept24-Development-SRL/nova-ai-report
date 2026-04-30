<template>
    <div :style="{ minHeight: height + 'px' }">
        <!-- Empty state -->
        <div
            v-if="!hasSteps"
            class="flex items-center justify-center text-gray-400 dark:text-gray-500 text-sm italic"
            :style="{ height: height + 'px' }"
        >
            {{ emptyLabel }}
        </div>

        <!-- Funnel rows -->
        <div v-else class="flex flex-col">
            <template v-for="(step, index) in steps" :key="step.step_order">
                <!-- Step row -->
                <div class="grid items-center gap-4 py-1" :style="rowGridStyle">
                    <!-- Label (left, right-aligned, truncated) -->
                    <div
                        class="text-right text-xs font-medium text-gray-700 dark:text-gray-300 truncate"
                        :title="stepLabel(step)"
                    >
                        {{ stepLabel(step) }}
                    </div>

                    <!-- Bar track + filled bar + count -->
                    <div class="relative h-9 bg-gray-100 dark:bg-gray-800 rounded-lg overflow-hidden">
                        <div
                            class="absolute inset-y-0 left-0 rounded-lg transition-all duration-500 ease-out"
                            :style="{
                                width: barWidth(step) + '%',
                                minWidth: step.entered > 0 ? '56px' : '0',
                                background: 'linear-gradient(90deg, #6366f1 0%, #8b5cf6 100%)',
                            }"
                        />
                        <span
                            class="absolute inset-y-0 flex items-center text-xs font-semibold text-white drop-shadow-sm"
                            style="left: 15px;"
                        >
                            {{ formatNumber(step.entered) }}
                        </span>
                    </div>

                    <!-- PoP delta (right) -->
                    <div class="text-right text-xs font-semibold tabular-nums">
                        <span v-if="step.pop_delta === null || step.pop_delta === undefined" class="text-gray-300 dark:text-gray-600">—</span>
                        <span v-else-if="step.pop_delta >= 0" class="text-green-600 dark:text-green-400">
                            +{{ formatPct(step.pop_delta * 100) }}%
                        </span>
                        <span v-else class="text-red-600 dark:text-red-400">
                            −{{ formatPct(Math.abs(step.pop_delta) * 100) }}%
                        </span>
                    </div>
                </div>

                <!-- Connector row between two adjacent steps -->
                <div
                    v-if="index < steps.length - 1"
                    class="grid gap-4 px-1 py-1.5 text-[11px] text-gray-500 dark:text-gray-400"
                    :style="rowGridStyle"
                >
                    <div></div>
                    <div class="flex items-center gap-2 pl-1">
                        <span class="inline-flex items-center text-gray-400 dark:text-gray-500">↓</span>
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ continuationPct(step, index) }}%</span>
                        <span>{{ continuedLabel }}</span>
                        <span class="text-slate-600 dark:text-slate-300">→ {{ stepLabel(steps[index + 1]) }}</span>
                        <span class="ml-auto font-medium text-orange-600 dark:text-orange-400">
                            −{{ formatNumber(lostCount(step, index)) }} {{ lostLabel }}
                        </span>
                    </div>
                    <div></div>
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    steps: {
        type: Array,
        default: () => [],
    },
    height: {
        type: Number,
        default: 360,
    },
    emptyLabel: {
        type: String,
        default: 'No data for this period.',
    },
    continuedLabel: {
        type: String,
        default: 'continued to',
    },
    lostLabel: {
        type: String,
        default: 'lost',
    },
})

const rowGridStyle = { gridTemplateColumns: '160px 1fr 90px' }

const hasSteps = computed(() => props.steps.length > 0)

function stepLabel(step) {
    return step?.step_label || step?.step_name || ''
}

function barWidth(step) {
    const first = props.steps[0]?.entered ?? 0
    if (first <= 0) {
        return 0
    }
    return Math.max(0, Math.min(100, Math.round((step.entered / first) * 100)))
}

function continuationPct(step, index) {
    const next = props.steps[index + 1]
    if (!next || step.entered === 0) {
        return '0.0'
    }
    return ((next.entered / step.entered) * 100).toFixed(1)
}

function lostCount(step, index) {
    const next = props.steps[index + 1]
    if (!next) {
        return 0
    }
    return Math.max(0, step.entered - next.entered)
}

function formatNumber(n) {
    if (n === null || n === undefined) {
        return '0'
    }
    return Number(n).toLocaleString()
}

function formatPct(value) {
    return typeof value === 'number' ? value.toFixed(1) : value
}
</script>
