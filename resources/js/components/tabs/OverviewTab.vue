import axios from 'axios'
<template>
    <div>
        <!-- Loading -->
        <div v-if="loading" class="text-gray-500 py-8 text-center text-sm">Loading...</div>

        <!-- Error -->
        <div v-else-if="error" class="text-red-600 py-4 text-sm">
            Failed to load: {{ error.message }}
        </div>

        <template v-else>
            <!-- KPI Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4 mb-6">
                <KpiCard
                    label="Revenue"
                    :value="kpi('revenue')"
                    :previous="prev('revenue')"
                    format="currency"
                    icon="fas fa-dollar-sign"
                />
                <KpiCard
                    label="Orders"
                    :value="kpi('orders')"
                    :previous="prev('orders')"
                    format="number"
                    icon="fas fa-shopping-cart"
                />
                <KpiCard
                    label="Conversion Rate"
                    :value="kpi('conversion_rate')"
                    :previous="prev('conversion_rate')"
                    format="percent"
                    icon="fas fa-percent"
                />
                <KpiCard
                    label="Sessions"
                    :value="kpi('sessions')"
                    :previous="prev('sessions')"
                    format="number"
                    icon="fas fa-users"
                />
                <KpiCard
                    label="Avg. Order Value"
                    :value="kpi('aov')"
                    :previous="prev('aov')"
                    format="currency"
                    icon="fas fa-receipt"
                />
                <KpiCard
                    label="Unique Users"
                    :value="kpi('unique_users')"
                    :previous="prev('unique_users')"
                    format="number"
                    icon="fas fa-user"
                />
                <KpiCard
                    label="Cart Abandonment"
                    :value="kpi('cart_abandonment_rate')"
                    :previous="prev('cart_abandonment_rate')"
                    format="percent"
                    icon="fas fa-shopping-basket"
                    :inverse="true"
                />
            </div>

            <!-- Trend chart: revenue + orders -->
            <Card class="p-5 mb-6">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-4">Revenue &amp; Orders Trend</h3>
                <KpiTrendChart
                    :series="data.series ?? []"
                    :metrics="[
                        { key: 'revenue', label: 'Revenue', color: '#3b82f6', yAxisID: 'y' },
                        { key: 'orders',  label: 'Orders',  color: '#10b981', yAxisID: 'y1' },
                    ]"
                    type="area"
                    :height="300"
                />
            </Card>

            <!-- Traffic source breakdown -->
            <Card class="p-5" v-if="breakdownData.length > 0">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-4">Revenue by Traffic Source</h3>
                <div class="max-w-sm mx-auto">
                    <KpiPartitionChart :data="breakdownData" :height="280" />
                </div>
            </Card>
        </template>
    </div>
</template>

<script setup>
import { ref, watch, onMounted, computed } from 'vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'

const props = defineProps({
    dateRange: {
        type: Object,
        default: null,
    },
})

const loading = ref(false)
const error = ref(null)
const data = ref({})

// ─── Helpers ──────────────────────────────────────────────────────────────────

function kpi(key) {
    return data.value?.kpis?.[key]?.current ?? 0
}

function prev(key) {
    return data.value?.kpis?.[key]?.previous ?? null
}

const breakdownData = computed(() => data.value?.breakdown ?? [])

// ─── Fetch ────────────────────────────────────────────────────────────────────

async function fetchData() {
    if (!props.dateRange?.from) { return }

    loading.value = true
    error.value = null

    const params = new URLSearchParams({ date_from: props.dateRange.from, date_to: props.dateRange.to })

    if (props.dateRange.compareFrom) {
        params.append('compare_from', props.dateRange.compareFrom)
        params.append('compare_to', props.dateRange.compareTo)
    }

    try {
        const client = typeof Nova !== 'undefined' ? Nova.request() : axios
        const response = await client.get(`/nova-vendor/nova-ai-report/overview?${params}`)
        data.value = response.data ?? {}
    } catch (err) {
        error.value = err
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
