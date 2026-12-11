<template>
    <!-- Placa de indicator (aspectul plăcilor din Interese); tile = placă în interiorul unui panou, cu fundal secundar. -->
    <div class="nar-kpi-card" :class="{ 'nar-kpi-card--tile': tile }">
        <div class="flex items-center justify-between gap-2">
            <span class="nar-kpi-card__label truncate">{{ label }}</span>
            <span v-if="icon" class="nar-text-muted flex-shrink-0 text-sm leading-none" aria-hidden="true">
                <i :class="icon" />
            </span>
        </div>

        <div class="nar-kpi-card__value tabular-nums truncate">{{ formattedValue }}</div>

        <div class="flex items-center gap-1.5 text-xs font-medium">
            <template v-if="computedDelta !== null">
                <span class="nar-delta" :class="badgeClass">
                    <svg
                        v-if="isGood !== null"
                        width="9"
                        height="9"
                        viewBox="0 0 10 10"
                        fill="currentColor"
                        :class="arrowClass"
                        class="flex-shrink-0"
                        aria-hidden="true"
                    >
                        <path d="M5 1L9 7H1L5 1Z" />
                    </svg>
                    <span class="tabular-nums">{{ formattedDelta }}</span>
                </span>
                <span class="nar-text-muted">{{ t('vs prev. period') }}</span>
            </template>
            <!-- Comparație pornită, dar perioada anterioară e 0: delta nu se poate calcula, valoarea anterioară se arată. -->
            <span v-else-if="props.previous !== null && props.previous !== undefined" class="nar-text-muted">
                {{ t('prev. period:') }} <span class="tabular-nums">{{ formatValue(props.previous, props.format, props.currency) }}</span>
            </span>
            <span v-else class="nar-text-muted">{{ t('no comparison') }}</span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { formatValue, formatDelta } from '../utils/format.js'
import { t } from '../utils/i18n.js'

const props = defineProps({
    tile: {
        type: Boolean,
        default: false,
    },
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
    // ponytail: sub 0,05% badge-ul arată „0,0%”: nici bun, nici rău
    if (computedDelta.value === null || Math.abs(computedDelta.value) < 0.05) { return null }

    return props.inverse ? !isPositive.value : isPositive.value
})

const badgeClass = computed(() => {
    if (isGood.value === null) { return 'nar-delta--neutral' }

    return isGood.value ? 'nar-delta--good' : 'nar-delta--bad'
})

/** Rotate arrow down for negative deltas */
const arrowClass = computed(() => {
    return isPositive.value ? '' : 'rotate-180'
})
</script>
