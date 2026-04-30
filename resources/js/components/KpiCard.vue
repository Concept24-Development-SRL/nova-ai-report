<template>
    <Card class="p-5 flex flex-col gap-2 min-w-0">
        <!-- Top row: label + optional icon -->
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide truncate">
                {{ label }}
            </span>
            <span v-if="icon" class="text-gray-400 dark:text-gray-500 flex-shrink-0 text-base leading-none" aria-hidden="true">
                <i :class="icon" />
            </span>
        </div>

        <!-- Main value -->
        <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 leading-none tabular-nums truncate">
            {{ formattedValue }}
        </div>

        <!-- Delta badge -->
        <div class="flex items-center gap-1.5 text-xs font-medium">
            <template v-if="computedDelta !== null">
                <span
                    class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full"
                    :class="badgeClass"
                >
                    <!-- Arrow icon -->
                    <svg
                        v-if="computedDelta !== 0"
                        width="10"
                        height="10"
                        viewBox="0 0 10 10"
                        fill="currentColor"
                        :class="arrowClass"
                        class="flex-shrink-0"
                    >
                        <path d="M5 1L9 7H1L5 1Z" />
                    </svg>
                    <span class="tabular-nums">{{ formattedDelta }}</span>
                </span>
                <span class="text-gray-400 dark:text-gray-500 text-xs">vs prev. period</span>
            </template>
            <span v-else class="text-gray-300 dark:text-gray-600 text-xs">— no comparison</span>
        </div>
    </Card>
</template>

<script setup>
import { computed } from 'vue'
import { formatValue, formatDelta, deltaColorClass } from '../utils/format.js'

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    value: {
        type: [Number, String],
        default: null,
    },
    previous: {
        type: Number,
        default: null,
    },
    delta: {
        type: Number,
        default: null,
    },
    format: {
        type: String,
        default: 'number',
        validator: (v) => ['number', 'currency', 'percent', 'duration'].includes(v),
    },
    currency: {
        type: String,
        default: 'RON',
    },
    inverse: {
        type: Boolean,
        default: false,
    },
    icon: {
        type: String,
        default: null,
    },
})

// ─── Computed ─────────────────────────────────────────────────────────────────

const formattedValue = computed(() => {
    return formatValue(props.value, props.format, props.currency)
})

const computedDelta = computed(() => {
    if (props.delta !== null && props.delta !== undefined) {
        return props.delta
    }

    if (props.previous !== null && props.previous !== undefined && props.previous !== 0) {
        const current = parseFloat(props.value)
        const prev    = parseFloat(props.previous)

        if (!isNaN(current) && !isNaN(prev) && prev !== 0) {
            return ((current - prev) / Math.abs(prev)) * 100
        }
    }

    return null
})

const formattedDelta = computed(() => formatDelta(computedDelta.value))

const isPositive = computed(() => computedDelta.value !== null && computedDelta.value >= 0)

/** Whether the delta direction is "good" for this metric. */
const isGood = computed(() => {
    if (computedDelta.value === null) { return null }

    return props.inverse ? !isPositive.value : isPositive.value
})

const badgeClass = computed(() => {
    if (isGood.value === null) { return 'bg-gray-100 text-gray-400 dark:bg-gray-700 dark:text-gray-500' }

    return isGood.value
        ? 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400'
        : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400'
})

/** Rotate arrow down for negative deltas */
const arrowClass = computed(() => {
    return isPositive.value ? '' : 'rotate-180'
})
</script>
