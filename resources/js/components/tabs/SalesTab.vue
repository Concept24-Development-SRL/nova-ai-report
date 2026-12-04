import axios from 'axios'
<template>
    <div>
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-text-bad py-4 text-sm">
            {{ t('Failed to load') }}: {{ error.message }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>
            <div class="nar-kpi-grid mb-6">
                <KpiCard :label="t('Revenue')" :value="kpi('revenue')" :previous="prev('revenue')" format="currency" icon="fas fa-dollar-sign" />
                <KpiCard :label="t('Orders')" :value="kpi('orders_count')" :previous="prev('orders_count')" format="number" icon="fas fa-shopping-cart" />
                <KpiCard :label="t('Avg. Order Value')" :value="kpi('aov')" :previous="prev('aov')" format="currency" icon="fas fa-receipt" />
                <KpiCard :label="t('Units Sold')" :value="kpi('units_sold')" :previous="prev('units_sold')" format="number" icon="fas fa-box" />
                <KpiCard :label="t('New Customers')" :value="kpi('new_customers')" :previous="prev('new_customers')" format="number" icon="fas fa-user-plus" />
                <KpiCard :label="t('Returning Customers')" :value="kpi('returning_customers')" :previous="prev('returning_customers')" format="number" icon="fas fa-user-check" />
                <KpiCard :label="t('Cancelled Orders')" :value="kpi('cancelled_orders')" :previous="prev('cancelled_orders')" format="number" icon="fas fa-times-circle" :inverse="true" />
                <KpiCard :label="t('Discount Total')" :value="kpi('discount_total')" :previous="prev('discount_total')" format="currency" icon="fas fa-tag" :inverse="true" />
                <KpiCard :label="t('Conversion Rate')" :value="kpi('conversion_rate')" :previous="prev('conversion_rate')" format="percent" icon="fas fa-percent" />
                <KpiCard :label="t('Visit abandonment rate')" :value="kpi('cart_abandonment_rate')" :previous="prev('cart_abandonment_rate')" format="percent" icon="fas fa-shopping-basket" :inverse="true" />
                <KpiCard :label="t('Visits with items in cart, no order')" :value="kpi('abandoned_carts_count')" :previous="prev('abandoned_carts_count')" format="number" icon="fas fa-cart-arrow-down" :inverse="true" />
                <KpiCard :label="t('Value of those visits')" :value="kpi('abandoned_carts_value')" :previous="prev('abandoned_carts_value')" format="currency" icon="fas fa-hand-holding-usd" :inverse="true" />
            </div>

            <!-- Ascuns când tabelul kpi_abandoned_carts lipsește (API-ul întoarce null) -->
            <section v-if="abandoned" class="mb-6">
                <SectionHeading
                    :title="t('Abandoned and recovered carts')"
                    :note="t('Not to be confused with the visit figures above (visits that added to cart without ordering): here the shop’s own carts are counted. A cart counts as abandoned once it has been left untouched past the shop’s abandoned-cart delay, and is counted once. It is recovered when the same customer, or the same visitor from the same cart, places an order within 30 days. A cart left again after being refilled counts as a new abandonment. Values are cart values; the recovery rate is recovered carts out of the carts abandoned in the period.')"
                />

                <Card class="nar-panel">
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Abandoned carts')" :value="abandoned.current.abandoned" :previous="abandonedPrev('abandoned')" format="number" icon="fas fa-cart-arrow-down" :inverse="true" />
                        <KpiCard tile :label="t('Abandoned value')" :value="abandoned.current.abandoned_value" :previous="abandonedPrev('abandoned_value')" format="currency" icon="fas fa-hand-holding-usd" :inverse="true" />
                        <KpiCard tile :label="t('Recovered carts')" :value="abandoned.current.recovered" :previous="abandonedPrev('recovered')" format="number" icon="fas fa-undo" />
                        <KpiCard tile :label="t('Recovered value')" :value="abandoned.current.recovered_value" :previous="abandonedPrev('recovered_value')" format="currency" icon="fas fa-coins" />
                        <KpiCard tile :label="t('Recovery rate')" :value="abandoned.current.recovery_rate" :previous="abandonedPrev('recovery_rate')" format="percent" icon="fas fa-percent" />
                    </div>
                </Card>

                <Card class="nar-panel">
                    <SectionHeading
                        level="group"
                        :title="t('With and without a reminder email')"
                        :note="t('Only carts of customers with an account, since only they can be sent the reminder email: whether the email was sent, and how many of those carts ended in an order. Visitors without an account are left out of this comparison.')"
                    />
                    <DataTable :columns="reminderColumns" :rows="reminderRows" :empty="t('No abandoned carts in this period.')" />
                    <p class="nar-note mt-3">{{ t("The reminder email now goes only to newsletter subscribers, so the two rows compare different groups of customers: the difference between them doesn't show the effect of the email.") }}</p>
                </Card>
            </section>

            <Card class="nar-panel mb-6">
                <h3 class="nar-card-title mb-4">{{ t('Daily Revenue & Orders') }}</h3>
                <KpiTrendChart
                    :series="data.series ?? []"
                    :metrics="[
                        { key: 'revenue', label: t('Revenue'), color: '#3b82f6', yAxisID: 'y', format: 'currency' },
                        { key: 'orders',  label: t('Orders'),  color: '#10b981', yAxisID: 'y1', format: 'number' },
                    ]"
                    type="area"
                    :height="300"
                />
            </Card>

            <Card class="nar-panel">
                <h3 class="nar-card-title mb-4">{{ t('Current vs. Previous Period') }}</h3>
                <KpiComparisonTable :rows="comparisonRows" />
            </Card>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, watch, onMounted, computed } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import DataTable from '../DataTable.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiComparisonTable from '../KpiComparisonTable.vue'
import { t } from '../../utils/i18n.js'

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
    return props.dateRange?.compareFrom ? (data.value?.kpis?.[key]?.previous ?? null) : null
}

const abandoned = computed(() => data.value?.abandoned_carts ?? null)

function abandonedPrev(key) {
    return props.dateRange?.compareFrom ? (abandoned.value?.previous?.[key] ?? null) : null
}

const reminderColumns = computed(() => [
    { key: 'group', label: t('Customers') },
    { key: 'abandoned', label: t('Abandoned carts'), align: 'right', format: 'number' },
    { key: 'recovered', label: t('Recovered carts'), align: 'right', format: 'number' },
    { key: 'recovery_rate', label: t('Recovery rate'), align: 'right', format: 'percent' },
])

const reminderRows = computed(() => {
    const current = abandoned.value?.current
    if (!current || !current.abandoned) { return [] }

    return [
        { group: t('Sent a reminder email'), ...current.with_reminder },
        { group: t('No reminder email'), ...current.without_reminder },
    ]
})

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
        { key: 'cart_abandonment_rate',label: 'Visit abandonment rate',format: 'percent',  inverse: true },
        { key: 'abandoned_carts_count',label: 'Visits with items in cart, no order',format: 'number',   inverse: true },
        { key: 'abandoned_carts_value',label: 'Value of those visits',format: 'currency', inverse: true },
    ]

    return definitions.map((def) => ({
        label:    t(def.label),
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
