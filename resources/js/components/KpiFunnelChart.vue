<template>
    <div :style="{ minHeight: height + 'px' }">
        <!-- Empty state -->
        <div
            v-if="!hasSteps"
            class="flex items-center justify-center text-gray-400 dark:text-gray-500 text-sm"
            :style="{ height: height + 'px' }"
        >
            No funnel data for this period.
        </div>

        <!-- Funnel rows -->
        <div v-else class="flex flex-col gap-1 py-2">
            <template v-for="(step, index) in steps" :key="step.step_name">
                <!-- Step row -->
                <div class="flex items-center gap-3 px-1">
                    <!-- Label -->
                    <div class="w-32 shrink-0 text-right text-xs font-medium text-gray-600 dark:text-gray-300 truncate" :title="step.step_name">
                        {{ step.step_name }}
                    </div>

                    <!-- Bar track -->
                    <div class="relative flex-1 h-8 bg-gray-100 dark:bg-gray-800 rounded-md overflow-hidden">
                        <!-- Filled bar -->
                        <div
                            class="absolute inset-y-0 left-0 rounded-md shadow-sm transition-all duration-500"
                            :style="{
                                width: barWidth(step) + '%',
                                background: 'linear-gradient(90deg, #3b82f6 0%, #6366f1 100%)',
                            }"
                        />
                        <!-- Count label on top of bar -->
                        <span class="absolute inset-y-0 left-3 flex items-center text-xs font-semibold text-white drop-shadow z-10">
                            {{ step.entered.toLocaleString() }}
                        </span>
                    </div>

                    <!-- Drop-off % on right -->
                    <div class="w-16 shrink-0 text-right">
                        <span
                            v-if="step.drop_off_rate > 0"
                            class="text-xs font-medium"
                            :class="dropOffClass(step.drop_off_rate)"
                        >
                            -{{ formatPct(step.drop_off_rate) }}%
                        </span>
                        <span v-else class="text-xs text-gray-300 dark:text-gray-600">—</span>
                    </div>
                </div>

                <!-- Drop-off connector (between steps) -->
                <div
                    v-if="index < steps.length - 1"
                    class="flex items-center gap-3 px-1 h-5"
                >
                    <div class="w-32 shrink-0" />
                    <div class="flex-1 flex items-center gap-1 pl-1">
                        <svg class="text-gray-300 dark:text-gray-600 shrink-0" width="12" height="12" viewBox="0 0 12 12" fill="none">
                            <path d="M6 1v10M3 8l3 3 3-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span class="text-xs text-gray-400 dark:text-gray-500">
                            {{ conversionLabel(step, index) }}
                        </span>
                    </div>
                    <div class="w-16 shrink-0" />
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
})

const hasSteps = computed(() => props.steps.length > 0)

/** Width of the bar relative to the first step (100%). */
function barWidth(step) {
    const first = props.steps[0]?.entered ?? 0
    if (first === 0) {
        return 0
    }
    return Math.min(100, Math.round((step.entered / first) * 100))
}

/** Conversion rate from previous step to current step. */
function conversionLabel(step, index) {
    const next = props.steps[index + 1]
    if (!next || step.entered === 0) {
        return ''
    }
    const rate = ((next.entered / step.entered) * 100).toFixed(1)
    return `${rate}% continued → ${next.step_name}`
}

/** Color class based on drop-off severity. */
function dropOffClass(rate) {
    if (rate >= 50) {
        return 'text-red-500 dark:text-red-400'
    }
    if (rate >= 25) {
        return 'text-amber-500 dark:text-amber-400'
    }
    return 'text-gray-500 dark:text-gray-400'
}

function formatPct(value) {
    return typeof value === 'number' ? value.toFixed(1) : value
}
</script>
