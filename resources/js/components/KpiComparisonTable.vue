<template>
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                    <th class="text-left px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                        {{ t('Metric') }}
                    </th>
                    <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                        {{ t('Current') }}
                    </th>
                    <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                        {{ t('Previous') }}
                    </th>
                    <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                        Δ%
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(row, index) in rows"
                    :key="index"
                    class="border-b border-gray-100 dark:border-gray-700/60 last:border-0 hover:bg-gray-50 dark:hover:bg-gray-800/60 transition-colors"
                >
                    <td class="px-4 py-2.5 nar-text-strong font-medium">
                        {{ row.label }}
                    </td>
                    <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong font-semibold">
                        {{ formatValue(row.current, row.format, row.currency) }}
                    </td>
                    <td class="px-4 py-2.5 text-right tabular-nums nar-text-muted">
                        {{ formatValue(row.previous, row.format, row.currency) }}
                    </td>
                    <td
                        class="px-4 py-2.5 text-right tabular-nums font-medium"
                        :class="deltaClass(row)"
                    >
                        {{ rowDelta(row) }}
                    </td>
                </tr>

                <tr v-if="!rows || rows.length === 0">
                    <td colspan="4" class="px-4 py-6 text-center nar-text-muted text-sm italic">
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
