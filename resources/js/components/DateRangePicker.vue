<template>
    <div class="nar-drp">
        <div class="nar-k-seg" role="group" :aria-label="t('Period')">
            <button
                v-for="preset in presets"
                :key="preset.key"
                type="button"
                class="nar-k-pill"
                :class="{ 'is-on': activePreset === preset.key }"
                :aria-pressed="String(activePreset === preset.key)"
                @click="selectPreset(preset.key)"
            >
                {{ t(preset.label) }}
            </button>
        </div>

        <div v-if="activePreset === 'custom'" class="nar-drp__group">
            <input
                type="date"
                :value="local.from"
                class="nar-k-input"
                :aria-label="t('From')"
                @change="onCustomDate('from', $event.target.value)"
            />
            <span class="nar-text-muted" aria-hidden="true">→</span>
            <input
                type="date"
                :value="local.to"
                class="nar-k-input"
                :aria-label="t('To')"
                @change="onCustomDate('to', $event.target.value)"
            />
        </div>

        <div v-if="compare" class="nar-drp__group">
            <label class="nar-k-chip" :class="{ 'is-on': compareEnabled }">
                <input
                    type="checkbox"
                    :checked="compareEnabled"
                    class="nar-sr"
                    @change="toggleCompare($event.target.checked)"
                />
                {{ t('Compare') }}
            </label>

            <template v-if="compareEnabled">
                <div class="nar-k-chips" role="group" :aria-label="t('Compare')">
                    <label class="nar-k-chip" :class="{ 'is-on': compareMode === 'auto' }">
                        <input type="radio" value="auto" :checked="compareMode === 'auto'" class="nar-sr" @change="setCompareMode('auto')" />
                        {{ t('Previous period') }}
                    </label>
                    <label class="nar-k-chip" :class="{ 'is-on': compareMode === 'custom' }">
                        <input type="radio" value="custom" :checked="compareMode === 'custom'" class="nar-sr" @change="setCompareMode('custom')" />
                        {{ t('Custom') }}
                    </label>
                </div>

                <template v-if="compareMode === 'custom'">
                    <input
                        type="date"
                        :value="local.compareFrom"
                        class="nar-k-input"
                        :aria-label="t('Compare from')"
                        @change="onCustomDate('compareFrom', $event.target.value)"
                    />
                    <span class="nar-text-muted" aria-hidden="true">→</span>
                    <input
                        type="date"
                        :value="local.compareTo"
                        class="nar-k-input"
                        :aria-label="t('Compare to')"
                        @change="onCustomDate('compareTo', $event.target.value)"
                    />
                </template>

                <span v-else class="nar-k-mono">{{ local.compareFrom }} → {{ local.compareTo }}</span>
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
    /** Fără comparație (fila Interese): sfera compară mereu cu perioada de dinainte, de aceeași lungime. */
    compare: { type: Boolean, default: true },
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
