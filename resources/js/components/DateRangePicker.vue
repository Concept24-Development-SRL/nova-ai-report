<template>
    <div class="flex flex-wrap items-center gap-2 p-3 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 text-sm">
        <!-- Preset buttons -->
        <div class="flex items-center gap-1 flex-wrap">
            <button
                v-for="preset in presets"
                :key="preset.key"
                class="px-3 py-1.5 rounded border text-xs font-medium transition-colors"
                :class="activePreset === preset.key
                    ? 'bg-primary-500 border-primary-500 text-white'
                    : 'bg-white dark:bg-gray-700 border-gray-300 dark:border-gray-600 nar-text-strong hover:border-primary-400 hover:text-primary-600 dark:hover:text-primary-400'"
                @click="selectPreset(preset.key)"
            >
                {{ t(preset.label) }}
            </button>
        </div>

        <!-- Custom date inputs -->
        <template v-if="activePreset === 'custom'">
            <div class="flex items-center gap-1.5 border-l border-gray-200 dark:border-gray-600 pl-2">
                <input
                    type="date"
                    :value="local.from"
                    class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500"
                    @change="onCustomDate('from', $event.target.value)"
                />
                <span class="nar-text-muted text-xs">→</span>
                <input
                    type="date"
                    :value="local.to"
                    class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500"
                    @change="onCustomDate('to', $event.target.value)"
                />
            </div>
        </template>

        <!-- Compare toggle -->
        <div class="flex items-center gap-1.5 border-l border-gray-200 dark:border-gray-600 pl-2">
            <label class="flex items-center gap-1.5 cursor-pointer select-none nar-text-strong text-xs font-medium">
                <input
                    type="checkbox"
                    :checked="compareEnabled"
                    class="rounded border-gray-300 dark:border-gray-600 text-primary-500 focus:ring-primary-500 w-3.5 h-3.5"
                    @change="toggleCompare($event.target.checked)"
                />
                {{ t('Compare') }}
            </label>

            <template v-if="compareEnabled">
                <div class="flex items-center gap-2 pl-1">
                    <label class="flex items-center gap-1 text-xs nar-text-strong cursor-pointer">
                        <input
                            type="radio"
                            value="auto"
                            :checked="compareMode === 'auto'"
                            class="text-primary-500 focus:ring-primary-500 w-3 h-3"
                            @change="setCompareMode('auto')"
                        />
                        {{ t('Previous period') }}
                    </label>
                    <label class="flex items-center gap-1 text-xs nar-text-strong cursor-pointer">
                        <input
                            type="radio"
                            value="custom"
                            :checked="compareMode === 'custom'"
                            class="text-primary-500 focus:ring-primary-500 w-3 h-3"
                            @change="setCompareMode('custom')"
                        />
                        {{ t('Custom') }}
                    </label>

                    <template v-if="compareMode === 'custom'">
                        <input
                            type="date"
                            :value="local.compareFrom"
                            class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500"
                            @change="onCustomDate('compareFrom', $event.target.value)"
                        />
                        <span class="nar-text-muted text-xs">→</span>
                        <input
                            type="date"
                            :value="local.compareTo"
                            class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500"
                            @change="onCustomDate('compareTo', $event.target.value)"
                        />
                    </template>

                    <template v-else>
                        <span class="text-xs nar-text-muted italic">
                            {{ local.compareFrom }} → {{ local.compareTo }}
                        </span>
                    </template>
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import dayjs from 'dayjs'
import { t } from '../utils/i18n.js'

const props = defineProps({
    modelValue: {
        type: Object,
        default: null,
    },
})

const emit = defineEmits(['update:modelValue'])

// ─── Presets ─────────────────────────────────────────────────────────────────

const presets = [
    { key: '7d',     label: '7 days' },
    { key: '30d',    label: '30 days' },
    { key: '90d',    label: '90 days' },
    { key: 'mtd',    label: 'This month' },
    { key: 'qtd',    label: 'This quarter' },
    { key: 'ytd',    label: 'This year' },
    { key: 'custom', label: 'Custom' },
]

/**
 * Compute from/to dates for a preset key.
 *
 * @param {string} key
 * @returns {{ from: string, to: string }}
 */
function computePresetRange(key) {
    const today = dayjs()

    switch (key) {
        case '7d':
            return { from: today.subtract(6, 'day').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
        case '30d':
            return { from: today.subtract(29, 'day').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
        case '90d':
            return { from: today.subtract(89, 'day').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
        case 'mtd':
            return { from: today.startOf('month').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
        case 'qtd':
            return { from: today.startOf('quarter').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
        case 'ytd':
            return { from: today.startOf('year').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
        default:
            return { from: today.subtract(29, 'day').format('YYYY-MM-DD'), to: today.format('YYYY-MM-DD') }
    }
}

/**
 * Compute the prior period that mirrors the given range in length.
 *
 * @param {string} from  YYYY-MM-DD
 * @param {string} to    YYYY-MM-DD
 * @returns {{ compareFrom: string, compareTo: string }}
 */
function computePriorPeriod(from, to) {
    const start = dayjs(from)
    const end = dayjs(to)
    const days = end.diff(start, 'day') + 1

    return {
        compareFrom: start.subtract(days, 'day').format('YYYY-MM-DD'),
        compareTo:   start.subtract(1, 'day').format('YYYY-MM-DD'),
    }
}

// ─── State ────────────────────────────────────────────────────────────────────

const activePreset  = ref('30d')
const compareEnabled = ref(true)
const compareMode   = ref('auto') // 'auto' | 'custom'

function buildInitial() {
    if (props.modelValue?.from) {
        const { from, to, compareFrom, compareTo } = props.modelValue
        return { from, to, compareFrom: compareFrom ?? '', compareTo: compareTo ?? '' }
    }

    const { from, to } = computePresetRange('30d')
    const { compareFrom, compareTo } = computePriorPeriod(from, to)

    return { from, to, compareFrom, compareTo }
}

const local = ref(buildInitial())

// ─── Actions ─────────────────────────────────────────────────────────────────

function selectPreset(key) {
    activePreset.value = key

    if (key === 'custom') {
        return
    }

    const { from, to } = computePresetRange(key)
    const { compareFrom, compareTo } = computePriorPeriod(from, to)

    local.value = { from, to, compareFrom, compareTo }
    emitChange()
}

function onCustomDate(field, value) {
    local.value = { ...local.value, [field]: value }

    if ((field === 'from' || field === 'to') && compareMode.value === 'auto') {
        const { compareFrom, compareTo } = computePriorPeriod(local.value.from, local.value.to)
        local.value = { ...local.value, compareFrom, compareTo }
    }

    emitChange()
}

function toggleCompare(enabled) {
    compareEnabled.value = enabled

    if (enabled && (compareMode.value === 'auto' || !local.value.compareFrom)) {
        const { compareFrom, compareTo } = computePriorPeriod(local.value.from, local.value.to)
        local.value = { ...local.value, compareFrom, compareTo }
    }

    emitChange()
}

function setCompareMode(mode) {
    compareMode.value = mode

    if (mode === 'auto') {
        const { compareFrom, compareTo } = computePriorPeriod(local.value.from, local.value.to)
        local.value = { ...local.value, compareFrom, compareTo }
        emitChange()
    }
}

function emitChange() {
    const payload = {
        from:        local.value.from,
        to:          local.value.to,
        compareFrom: compareEnabled.value ? local.value.compareFrom : null,
        compareTo:   compareEnabled.value ? local.value.compareTo   : null,
    }

    emit('update:modelValue', payload)
}

// Sync from external modelValue changes
watch(
    () => props.modelValue,
    (val) => {
        if (val?.from) {
            local.value = {
                from:        val.from,
                to:          val.to,
                compareFrom: val.compareFrom ?? local.value.compareFrom,
                compareTo:   val.compareTo   ?? local.value.compareTo,
            }
        }
    },
    { deep: true },
)

// Emit initial value on mount
emitChange()
</script>
