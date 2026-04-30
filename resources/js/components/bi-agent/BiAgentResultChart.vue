<template>
    <!-- Failed tool calls render nothing — agent retries silently, user shouldn't see DB errors. -->
    <div v-if="error" />

    <div v-else class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 my-2">
        <div v-if="purpose" class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">
            {{ purpose }}
        </div>

        <template v-if="rows.length === 0">
            <div class="text-sm text-gray-500">Nu sunt date pentru acest interval.</div>
        </template>

        <!-- Scalar -->
        <template v-else-if="resolvedType === 'scalar'">
            <div class="text-3xl font-bold text-gray-900 dark:text-gray-100">{{ formatScalar }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ humanLabel(scalarColumn) }}</div>
        </template>

        <!-- Time series / area / bar via KpiTrendChart -->
        <template v-else-if="resolvedType === 'line' || resolvedType === 'area' || resolvedType === 'bar'">
            <KpiTrendChart
                :series="trendSeries"
                :metrics="trendMetrics"
                :type="resolvedType"
                :height="320"
            />
        </template>

        <!-- Doughnut / pie via KpiPartitionChart -->
        <template v-else-if="resolvedType === 'doughnut' || resolvedType === 'pie'">
            <KpiPartitionChart
                :data="partitionData"
                :type="resolvedType"
                :height="320"
            />
        </template>

        <!-- Funnel via KpiFunnelChart -->
        <template v-else-if="resolvedType === 'funnel'">
            <KpiFunnelChart
                :steps="funnelSteps"
                :height="funnelHeight"
                empty-label="Nu sunt date pentru acest interval."
                continued-label="continuă la"
                lost-label="ieșiți"
            />
        </template>

        <!-- Default → table -->
        <template v-else>
            <div style="overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table style="min-width: 100%; font-size: 0.75rem; border-collapse: collapse; white-space: nowrap;">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th
                                v-for="c in columns"
                                :key="c"
                                class="text-left px-3 py-2 font-medium border-b border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300"
                                style="white-space: nowrap;"
                            >
                                {{ humanLabel(c) }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(r, i) in rows.slice(0, 100)"
                            :key="i"
                            class="border-b last:border-b-0 border-gray-100 dark:border-gray-800"
                        >
                            <td v-for="c in columns" :key="c" class="px-3 py-1.5 text-gray-700 dark:text-gray-300" style="white-space: nowrap;">
                                {{ formatCell(r[c], c) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="rows.length > 100" class="text-xs text-gray-500 mt-2">
                    Afișare primele 100 din {{ rows.length }} rânduri
                </div>
            </div>
        </template>

        <div v-if="rows.length > 0 && resolvedType !== 'scalar' && resolvedType !== 'table'" class="text-xs text-gray-400 dark:text-gray-500 mt-2">
            {{ rows.length }} rânduri{{ result.truncated ? ' (truncate la 10K)' : '' }}
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'
import KpiFunnelChart from '../KpiFunnelChart.vue'

const props = defineProps({
    result: { type: Object, default: () => ({}) },
})

const error = computed(() => props.result?.ok === false ? props.result.error : null)
const rows  = computed(() => props.result?.rows ?? [])
const purpose = computed(() => props.result?.purpose ?? '')
const requestedType = computed(() => props.result?.chart_type ?? 'auto')
const columns = computed(() => rows.value.length ? Object.keys(rows.value[0]) : [])

const resolvedType = computed(() => {
    if (rows.value.length === 0) return 'empty'
    const explicit = requestedType.value
    if (explicit && explicit !== 'auto') return explicit
    return autoDetect()
})

function autoDetect() {
    const cols = columns.value
    const first = rows.value[0]
    if (rows.value.length === 1 && cols.length === 1 && isNumeric(first[cols[0]])) return 'scalar'
    const dateCol = cols.find(c => isDateLike(first[c]))
    const numCols = cols.filter(c => isNumeric(first[c]))
    if (dateCol && numCols.length >= 1) return 'line'
    if (cols.length === 2 && numCols.length === 1 && rows.value.length <= 10) return 'doughnut'
    if (cols.length === 2 && numCols.length === 1) return 'bar'
    return 'table'
}

const scalarColumn = computed(() => columns.value[0])
const formatScalar = computed(() => {
    const v = rows.value[0]?.[scalarColumn.value]
    return formatNumber(v)
})

// Pick the X-axis label column: prefer date, then non-numeric (string/category), fallback to first.
function pickLabelCol(cols, sample) {
    return cols.find(c => isDateLike(sample?.[c]))
        ?? cols.find(c => ! isNumeric(sample?.[c]))
        ?? cols[0]
}

// Time-series shape for KpiTrendChart: rows mapped to {date, key1, key2, ...}, metrics list.
const trendSeries = computed(() => {
    const cols = columns.value
    const labelCol = pickLabelCol(cols, rows.value[0])
    return rows.value.map(r => {
        const out = { date: r[labelCol] }
        cols.forEach(c => {
            if (c !== labelCol) out[c] = isNumeric(r[c]) ? Number(r[c]) : r[c]
        })
        return out
    })
})

const trendMetrics = computed(() => {
    const cols = columns.value
    const labelCol = pickLabelCol(cols, rows.value[0])
    return cols
        .filter(c => c !== labelCol && isNumeric(rows.value[0]?.[c]))
        .map(c => ({ key: c, label: humanLabel(c) }))
})

// Funnel shape for KpiFunnelChart: list of {step_order, step_label, entered, pop_delta}.
const funnelSteps = computed(() => {
    const cols = columns.value
    const labelCol = cols.find(c => ! isNumeric(rows.value[0]?.[c])) ?? cols[0]
    const valCol   = cols.find(c => isNumeric(rows.value[0]?.[c])) ?? cols[1]
    return rows.value.map((r, i) => ({
        step_order: i + 1,
        step_label: String(r[labelCol] ?? ''),
        entered:    Number(r[valCol] ?? 0),
        pop_delta:  null,
    }))
})

const funnelHeight = computed(() => Math.max(200, rows.value.length * 70))

// Partition shape for KpiPartitionChart: list of {label, value}.
const partitionData = computed(() => {
    const cols = columns.value
    const labelCol = cols.find(c => !isNumeric(rows.value[0]?.[c])) ?? cols[0]
    const valCol   = cols.find(c => isNumeric(rows.value[0]?.[c])) ?? cols[1]
    return rows.value.map(r => ({
        label: String(r[labelCol] ?? ''),
        value: Number(r[valCol] ?? 0),
    }))
})

function isNumeric(v) {
    if (v === null || v === undefined || v === '') return false
    if (typeof v === 'number') return true
    if (typeof v === 'string') return !isNaN(parseFloat(v)) && isFinite(v)
    return false
}
function isDateLike(v) {
    return typeof v === 'string' && /^\d{4}-\d{2}-\d{2}/.test(v)
}
function humanLabel(key) {
    return key.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase())
}
function formatNumber(v) {
    const n = Number(v)
    if (!isFinite(n)) return String(v)
    if (Math.abs(n) >= 1000) return n.toLocaleString()
    if (n % 1 !== 0) return n.toFixed(2)
    return String(n)
}
const ID_COLS = /\b(sku|id|cod|code|ref|barcode|ean|asin|isbn)\b/i

function formatCell(v, col = '') {
    if (v === null || v === undefined) return ''
    if (isNumeric(v) && !isDateLike(v) && !ID_COLS.test(col)) return formatNumber(v)
    return String(v)
}
</script>
