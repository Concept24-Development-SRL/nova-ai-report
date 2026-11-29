<template>
    <div class="nar-table-wrap">
        <table class="nar-table">
            <thead>
                <tr>
                    <th class="text-left">
                        {{ t('Metric') }}
                    </th>
                    <th class="text-right">
                        {{ t('Current') }}
                    </th>
                    <th class="text-right">
                        {{ t('Previous') }}
                    </th>
                    <th class="text-right">
                        Δ%
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(row, index) in rows"
                    :key="index"
                >
                    <td class="font-medium">
                        {{ row.label }}
                    </td>
                    <td class="text-right tabular-nums font-semibold">
                        {{ formatValue(row.current, row.format, row.currency) }}
                    </td>
                    <td class="text-right tabular-nums nar-text-muted">
                        {{ formatValue(row.previous, row.format, row.currency) }}
                    </td>
                    <td
                        class="text-right tabular-nums font-medium"
                        :class="deltaClass(row)"
                    >
                        {{ rowDelta(row) }}
                    </td>
                </tr>

                <tr v-if="!rows || rows.length === 0">
                    <td colspan="4" class="nar-table__empty">
                        {{ t('No data available') }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script setup>
import { formatValue, formatDelta, deltaColorClass } from '../utils/format.js'
import { t } from '../utils/i18n.js'

defineProps({
    rows: {
        type: Array,
        default: () => [],
    },
})

/**
 * Compute delta percentage for a row.
 *
 * @param {{ current: number, previous: number }} row
 * @returns {number|null}
 */
function computeDelta(row) {
    const current  = parseFloat(row.current)
    const previous = parseFloat(row.previous)

    if (isNaN(current) || isNaN(previous) || previous === 0) {
        return null
    }

    return ((current - previous) / Math.abs(previous)) * 100
}

/**
 * Formatted delta string for display.
 *
 * @param {object} row
 * @returns {string}
 */
function rowDelta(row) {
    return formatDelta(computeDelta(row))
}

/**
 * Tailwind color class for the delta cell.
 *
 * @param {object} row
 * @returns {string}
 */
function deltaClass(row) {
    return deltaColorClass(computeDelta(row), row.inverse ?? false)
}
</script>
