<template>
    <div class="nar-table-wrap">
        <table class="nar-table">
            <thead>
                <tr>
                    <th
                        v-for="col in columns"
                        :key="col.key"
                        scope="col"
                        
                        :class="col.align === 'right' ? 'text-right' : 'text-left'"
                    >{{ col.label }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(row, index) in rows"
                    :key="index"
                >
                    <td
                        v-for="col in columns"
                        :key="col.key"
                        :class="col.align === 'right' ? 'text-right tabular-nums whitespace-nowrap' : 'text-left'"
                    >
                        <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">{{ cell(row[col.key], col.format) }}</slot>
                    </td>
                </tr>
                <tr v-if="!rows.length">
                    <td :colspan="columns.length" class="nar-table__empty">{{ empty }}</td>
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
