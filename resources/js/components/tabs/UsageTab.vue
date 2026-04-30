<template>
    <div class="nar-usage">
        <div v-if="loading" class="nar-usage__empty">Loading…</div>
        <div v-else-if="error" class="nar-usage__empty" style="color: var(--ai-red)">{{ error }}</div>
        <template v-else>
            <div class="nar-usage__kpis">
                <div class="nar-usage__kpi">
                    <div class="nar-usage__kpi-label">Total cost (USD)</div>
                    <div class="nar-usage__kpi-value">${{ totals.cost_usd?.toFixed(4) ?? '0' }}</div>
                </div>
                <div class="nar-usage__kpi">
                    <div class="nar-usage__kpi-label">Total tokens</div>
                    <div class="nar-usage__kpi-value">{{ totals.total_tokens?.toLocaleString() ?? '0' }}</div>
                </div>
                <div class="nar-usage__kpi">
                    <div class="nar-usage__kpi-label">Requests</div>
                    <div class="nar-usage__kpi-value">{{ totals.requests ?? 0 }}</div>
                </div>
            </div>

            <div class="nar-usage__table-wrap">
                <table class="nar-usage__table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Model</th>
                            <th class="text-right">Tokens</th>
                            <th class="text-right">Cost (USD)</th>
                            <th class="text-right">Requests</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.day + r.model">
                            <td>{{ r.day }}</td>
                            <td>{{ r.model }}</td>
                            <td class="text-right">{{ r.total_tokens?.toLocaleString() }}</td>
                            <td class="text-right">${{ Number(r.cost_usd).toFixed(4) }}</td>
                            <td class="text-right">{{ r.requests }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, watch, onMounted } from 'vue'

const props = defineProps({
    dateRange: { type: Object, required: true },
})

const loading = ref(false)
const error = ref(null)
const rows = ref([])
const totals = ref({})

async function load() {
    loading.value = true
    error.value = null
    try {
        const url = `/nova-vendor/nova-ai-report/bi-agent/usage?from=${props.dateRange.from}&to=${props.dateRange.to}`
        const r = await fetch(url)
        const j = await r.json()
        rows.value = j.rows || []
        totals.value = j.totals || {}
    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
}

onMounted(load)
watch(() => props.dateRange, load, { deep: true })
</script>
