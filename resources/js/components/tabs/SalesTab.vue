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
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 mb-6">
                <KpiCard
                    label="Revenue"
                    :value="kpi('revenue')"
                    :previous="prev('revenue')"
                    format="currency"
                    icon="fas fa-dollar-sign"
                />
                <KpiCard
                    label="Orders"
                    :value="kpi('orders_count')"
                    :previous="prev('orders_count')"
                    format="number"
                    icon="fas fa-shopping-cart"
                />
                <KpiCard
                    label="Avg. Order Value"
                    :value="kpi('aov')"
                    :previous="prev('aov')"
                    format="currency"
                    icon="fas fa-receipt"
                />
                <KpiCard
                    label="Units Sold"
                    :value="kpi('units_sold')"
                    :previous="prev('units_sold')"
                    format="number"
                    icon="fas fa-box"
                />
                <KpiCard
                    label="New Customers"
                    :value="kpi('new_customers')"
                    :previous="prev('new_customers')"
                    format="number"
                    icon="fas fa-user-plus"
                />
                <KpiCard
                    label="Returning Customers"
                    :value="kpi('returning_customers')"
                    :previous="prev('returning_customers')"
                    format="number"
                    icon="fas fa-user-check"
                />
                <KpiCard
                    label="Cancelled Orders"
                    :value="kpi('cancelled_orders')"
                    :previous="prev('cancelled_orders')"
                    format="number"
                    icon="fas fa-times-circle"
                    :inverse="true"
                />
                <KpiCard
                    label="Discount Total"
                    :value="kpi('discount_total')"
                    :previous="prev('discount_total')"
                    format="currency"
                    icon="fas fa-tag"
                    :inverse="true"
                />
                <KpiCard
                    label="Conversion Rate"
                    :value="kpi('conversion_rate')"
                    :previous="prev('conversion_rate')"
                    format="percent"
                    icon="fas fa-percent"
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

            <!-- Trend chart: daily revenue + orders -->
            <Card class="p-5 mb-6">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-4">Daily Revenue &amp; Orders</h3>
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

            <!-- Comparison table -->
            <Card class="p-5">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-4">Current vs. Previous Period</h3>
                <KpiComparisonTable :rows="comparisonRows" />
            </Card>
        </template>
    </div>
</template>

<script setup>
import { ref, watch, onMounted, computed } from 'vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiComparisonTable from '../KpiComparisonTable.vue'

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

const comparisonRows = computed(() => {
    const definitions = [
        { key: 'revenue',              label: 'Revenue',              format: 'currency' },
        { key: 'orders_count',         label: 'Orders',               format: 'number' },
        { key: 'aov',                  label: 'Avg. Order Value',     format: 'currency' },
        { key: 'units_sold',           label: 'Units Sold',           format: 'number' },
        { key: 'new_customers',        label: 'New Customers',        format: 'number' },
        { key: 'returning_customers',  label: 'Returning Customers',  format: 'number' },
        { key: 'cancelled_orders',     label: 'Cancelled Orders',     format: 'number',   inverse: true },
        { key: 'discount_total',       label: 'Discount Total',       format: 'currency', inverse: true },
        { key: 'conversion_rate',      label: 'Conversion Rate',      format: 'percent' },
        { key: 'cart_abandonment_rate',label: 'Cart Abandonment',     format: 'percent',  inverse: true },
    ]

    return definitions.map((def) => ({
        label:    def.label,
        current:  data.value?.kpis?.[def.key]?.current  ?? 0,
        previous: data.value?.kpis?.[def.key]?.previous ?? 0,
        format:   def.format,
        inverse:  def.inverse ?? false,
    }))
})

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
        const response = await client.get(`/nova-vendor/nova-ai-report/sales?${params}`)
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
