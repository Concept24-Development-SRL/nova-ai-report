<template>
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                    <th
                        v-for="col in columns"
                        :key="col.key"
                        scope="col"
                        class="px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide"
                        :class="col.align === 'right' ? 'text-right' : 'text-left'"
                    >{{ col.label }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(row, index) in rows"
                    :key="index"
                    class="border-b border-gray-100 dark:border-gray-700 last:border-0 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors"
                >
                    <td
                        v-for="col in columns"
                        :key="col.key"
                        class="px-4 py-2.5 nar-text-strong"
                        :class="col.align === 'right' ? 'text-right tabular-nums whitespace-nowrap' : 'text-left'"
                    >
                        <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">{{ cell(row[col.key], col.format) }}</slot>
                    </td>
                </tr>
                <tr v-if="!rows.length">
                    <td :colspan="columns.length" class="px-4 py-6 text-center text-xs nar-text-muted">{{ empty }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script setup>
import { formatValue } from '../utils/format.js'

defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    empty: { type: String, default: '' },
})

function cell(value, format) {
    if (value === null || value === undefined || value === '') { return '—' }

    return format === 'number' || format === 'percent' || format === 'currency' ? formatValue(value, format) : value
}
</script>
