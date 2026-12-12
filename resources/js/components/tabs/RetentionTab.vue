<template>
    <div class="space-y-6">
        <SectionHeading
            v-if="show('customers')"
            :title="t('Customers (from orders)')"
            :note="`${t('A customer is the account that placed the order, or the order email for guest orders. Cancelled and deleted orders are excluded.')} ${t('Repurchase rate: customers with 2 or more orders, out of all customers up to the end of the period.')}`"
        />

        <p v-if="isActive" class="nar-note nar-segment-note">{{ t('Segments do not apply to orders.') }}</p>

        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-k-error">
            {{ error }}
        </div>

        <template v-else-if="customers">
            <div v-if="show('customers')" class="nar-kpi-grid">
                <KpiCard :label="t('New customers')" :value="kpi.new_customers" :previous="prev.new_customers" icon="fas fa-user-plus" />
                <KpiCard :label="t('Returning customers')" :value="kpi.returning_customers" :previous="prev.returning_customers" icon="fas fa-user-check" />
                <KpiCard :label="t('Revenue from new customers')" :value="kpi.new_customers_revenue" :previous="prev.new_customers_revenue" format="currency" icon="fas fa-coins" />
                <KpiCard :label="t('Revenue from returning customers')" :value="kpi.returning_customers_revenue" :previous="prev.returning_customers_revenue" format="currency" icon="fas fa-coins" />
                <KpiCard :label="t('Repurchase rate')" :value="kpi.repurchase_rate" :previous="prev.repurchase_rate" format="percent" icon="fas fa-redo" />
                <KpiCard :label="t('Median days to 2nd order')" :value="kpi.median_days_to_second_order" :previous="prev.median_days_to_second_order" icon="fas fa-hourglass-half" />
            </div>

            <Card v-if="show('cohorts')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Monthly cohorts: customers who ordered again') }}</p>
                <p class="nar-note mb-4">{{ t('Rows are the month of the first order; columns are months since then (month 0 = 100%). Each cell is the share of the cohort that ordered in that month.') }}</p>
                <CohortTable :cohorts="customers.cohorts" :size-label="t('Customers')" size-key="customers" period-prefix="M" :periods="customers.cohorts.months" />
            </Card>

            <Card v-if="show('ltv')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Lifetime value per customer') }}</p>
                <p class="nar-note mb-4">{{ t('Cumulative revenue per customer of the cohort, by months since the first order.') }}</p>
                <CohortTable :cohorts="customers.cohorts" :size-label="t('Customers')" size-key="customers" period-prefix="M" :periods="customers.cohorts.months" value-key="ltv" format="currency" />
            </Card>

            <Card v-if="show('top')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Top customers by lifetime value') }}</p>
                <p class="nar-note mb-4">{{ t('Name and email are shown only to Super Admin; everyone else sees the customer ID. Guests have no account: the link opens their first order.') }}</p>
                <DataTable :columns="topColumns" :rows="customers.top_customers" :empty="t('No orders yet.')">
                    <template #cell-customer_id="{ row }">
                        <div class="nar-stack">
                            <a v-if="row.customer?.name" :href="customerUrl(row)" class="nar-product-link">{{ row.customer.name }}</a>
                            <span v-if="row.customer?.email" class="nar-stack__sub nar-text-muted">{{ row.customer.email }}</span>
                            <a :href="customerUrl(row)" class="nar-product-link nar-stack__sub">{{ row.customer_id ? `#${row.customer_id}` : `${t('Guest')} · ${t('order')} #${row.first_order_id}` }}</a>
                        </div>
                    </template>
                    <template #cell-lifetime_value="{ value }">{{ formatValue(value, 'currency') }}</template>
                </DataTable>
            </Card>
        </template>

        <h2 v-if="show('visitors')" class="nar-section-title">{{ t('Visitors (from sessions)') }}</h2>

        <div v-if="visitorsLoading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="visitorsError" class="nar-k-error">
            {{ visitorsError }}
        </div>

        <KpiUnavailable v-else-if="visitors && visitors.available === false" />

        <template v-else-if="visitors">
            <Card class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('New vs returning visitors — daily') }}</p>
                <KpiTrendChart
                    v-if="visitors.series.length"
                    :series="visitors.series"
                    :metrics="[
                        { key: 'new', label: t('New visitors'), color: '#3b82f6' },
                        { key: 'returning', label: t('Returning visitors'), color: '#10b981' },
                    ]"
                    type="area"
                    :height="260"
                />
                <p v-else class="nar-text-muted py-6 text-center text-xs">{{ t('No visitors in this period.') }}</p>
            </Card>

            <Card class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('New visitors who came back') }}</p>
                <p class="nar-note mb-4">{{ t('Share of the period’s new visitors with another session at least 1 / 7 / 30 days later. Only visitors whose window has already ended are counted.') }}</p>
                <DataTable :columns="rateColumns" :rows="visitors.return_rates" :empty="t('No visitors in this period.')">
                    <template #cell-days="{ value }">{{ value === 1 ? t('After 1 day') : t('After :days days', { days: value }) }}</template>
                    <template #cell-rate="{ value }">{{ value === null ? '—' : formatValue(value, 'percent') }}</template>
                </DataTable>
            </Card>

            <Card class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Weekly cohorts: visitors who came back') }}</p>
                <p class="nar-note mb-4">{{ t('Rows are the week of the first visit; columns are weeks since then (week 0 = 100%).') }}</p>
                <CohortTable :cohorts="visitors.cohorts" :size-label="t('Visitors')" size-key="visitors" period-prefix="W" :periods="visitors.cohorts.weeks" />
            </Card>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { isActive } from '../../utils/segment.js'
import { ref, computed, watch, onMounted, h } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import DataTable from '../DataTable.vue'
import { formatValue } from '../../utils/format.js'
import { t } from '../../utils/i18n.js'
import { blockFilter, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: { type: Object, required: true },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

const loading = ref(false)
const error = ref(null)
const customers = ref(null)
const visitorsLoading = ref(false)
const visitorsError = ref(null)
const visitors = ref(null)

const unwrap = (key) => Object.fromEntries(Object.entries(customers.value?.kpis ?? {}).map(([k, v]) => [k, v?.[key] ?? 0]))
const kpi = computed(() => unwrap('current'))
const prev = computed(() => (props.dateRange?.compareFrom ? unwrap('previous') : {}))

const topColumns = computed(() => [
    { key: 'customer_id', label: t('Customer') },
    { key: 'orders', label: t('Orders'), align: 'right', format: 'number' },
    { key: 'lifetime_value', label: t('Lifetime value'), align: 'right' },
    { key: 'first_order_at', label: t('First order'), align: 'right' },
    { key: 'last_order_at', label: t('Last order'), align: 'right' },
])

const rateColumns = computed(() => [
    { key: 'days', label: t('Return window') },
    { key: 'eligible', label: t('New visitors counted'), align: 'right', format: 'number' },
    { key: 'returned', label: t('Came back'), align: 'right', format: 'number' },
    { key: 'rate', label: t('Rate'), align: 'right' },
])

function customerUrl(row) {
    return novaUrl(row.customer_id ? `/resources/users/${row.customer_id}` : `/resources/orders/${row.first_order_id}`)
}

function novaUrl(path) {
    return typeof Nova !== 'undefined' && typeof Nova.url === 'function' ? Nova.url(path) : `/nova${path}`
}

/**
 * Tabel de cohorte: intensitatea unei singure culori urmează procentul, dar valoarea e scrisă în fiecare celulă.
 */
const CohortTable = {
    props: {
        cohorts: { type: Object, required: true },
        periods: { type: Array, required: true },
        sizeKey: { type: String, required: true },
        sizeLabel: { type: String, required: true },
        periodPrefix: { type: String, default: 'M' },
        valueKey: { type: String, default: 'retention' },
        format: { type: String, default: 'percent' },
    },
    setup(p) {
        return () => {
            const rows = p.cohorts.rows ?? []
            if (!rows.length) {
                return h('p', { class: 'nar-text-muted py-6 text-center text-xs' }, t('No cohorts in this period.'))
            }
            const max = p.format === 'currency'
                ? Math.max(1, ...rows.flatMap((r) => r[p.valueKey].filter((v) => v !== null)))
                : 100

            return h('div', { class: 'nar-table-wrap' }, h('table', { class: 'nar-table nar-cohort' }, [
                h('thead', h('tr', [
                    h('th', { scope: 'col', style: { textAlign: 'left' } }, t('Cohort')),
                    h('th', { scope: 'col', style: { textAlign: 'right' } }, p.sizeLabel),
                    ...p.periods.map((i) => h('th', { scope: 'col', style: { textAlign: 'right' } }, `${p.periodPrefix}${i}`)),
                ])),
                h('tbody', rows.map((row) => h('tr', [
                    h('th', { scope: 'row', style: { textAlign: 'left', fontWeight: 500 } }, row.cohort),
                    h('td', { style: { textAlign: 'right', fontVariantNumeric: 'tabular-nums' } }, formatValue(row[p.sizeKey], 'number')),
                    ...row[p.valueKey].map((value) => value === null
                        ? h('td', { class: 'nar-cohort__cell nar-text-muted' }, '·')
                        : h('td', {
                            class: 'nar-cohort__cell nar-text-strong',
                            style: { backgroundColor: `rgba(37, 99, 235, ${(0.5 * Math.min(1, value / max)).toFixed(3)})` },
                        }, formatValue(value, p.format))),
                ]))),
            ]))
        }
    },
}

async function load(url, loadingRef, errorRef, target) {
    loadingRef.value = true
    errorRef.value = null

    const params = {
        date_from: props.dateRange.from,
        date_to: props.dateRange.to,
        compare_from: props.dateRange.compareFrom,
        compare_to: props.dateRange.compareTo,
    }

    try {
        const response = await cachedGet(url, { params })
        target.value = response.data ?? {}
    } catch (e) {
        errorRef.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
        target.value = null
    } finally {
        loadingRef.value = false
    }
}

function fetchData() {
    if (!props.dateRange?.from) { return }

    if (show('customers') || show('cohorts') || show('ltv') || show('top')) {
        load('/nova-vendor/nova-ai-report/retention/customers', loading, error, customers)
    }
    // Vizitatorii se calculează din toate sesiunile (greu): doar când blocul lor se vede.
    if (show('visitors')) {
        load('/nova-vendor/nova-ai-report/retention/visitors', visitorsLoading, visitorsError, visitors)
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
