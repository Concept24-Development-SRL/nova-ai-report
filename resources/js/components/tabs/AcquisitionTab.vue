<template>
    <div class="space-y-6">
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-k-error">
            {{ error }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>

            <div v-if="show('kpis')" class="nar-kpi-grid">
                <KpiCard :label="t('Sessions')" :value="kpi.sessions" :previous="prev.sessions" icon="fas fa-users" />
                <KpiCard :label="t('Orders')" :value="kpi.orders" :previous="prev.orders" icon="fas fa-shopping-cart" />
                <KpiCard :label="t('Conversion Rate')" :value="kpi.conversion_rate" :previous="prev.conversion_rate" format="percent" icon="fas fa-percent" />
                <KpiCard :label="t('Revenue')" :value="kpi.revenue" :previous="prev.revenue" format="currency" icon="fas fa-coins" />
                <KpiCard :label="t('Revenue per session')" :value="kpi.revenue_per_session" :previous="prev.revenue_per_session" format="currency" icon="fas fa-chart-line" />
                <KpiCard :label="t('New users')" :value="kpi.new_users" :previous="prev.new_users" icon="fas fa-user-plus" />
                <KpiCard :label="t('Leads')" :value="kpi.leads" :previous="prev.leads" icon="fas fa-envelope" />
            </div>

            <Card v-if="show('channels')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Channels') }}</p>
                <p class="nar-note mb-4">{{ t('Sessions by source / medium, with the orders and revenue of those sessions.') }}</p>
                <DataTable :columns="channelColumns" :rows="data?.channels ?? []" :empty="t('No sessions in this period.')" />
            </Card>

            <Card v-if="show('campaigns')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Campaigns') }}</p>
                <p class="nar-note mb-4">{{ t('Sessions that came with a campaign (utm_campaign).') }}<template v-if="data?.segmented">{{ ' ' }}{{ t('Costs cannot be split by segment, so cost, ROAS and cost per order are hidden while a segment is active.') }}</template></p>
                <DataTable :columns="campaignColumns" :rows="data?.campaigns ?? []" :empty="t('No campaigns in this period.')">
                    <template #cell-campaign="{ value }"><span class="whitespace-nowrap">{{ value }}</span></template>
                    <template #cell-source="{ row }"><span class="whitespace-nowrap">{{ row.source }} / {{ row.medium }}</span></template>
                    <template #cell-cost="{ row, value }">{{ costCell(row, value, 'cost') }}</template>
                    <template #cell-roas="{ row, value }">{{ costCell(row, value, 'roas') }}</template>
                    <template #cell-cost_per_order="{ row, value }">{{ costCell(row, value, 'cost_per_order') }}</template>
                </DataTable>
            </Card>

            <Card v-if="show('new_users')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('New users by first-visit source') }}</p>
                <p class="nar-note mb-4">{{ t('Visitors whose very first visit fell in this period, grouped by the source of that visit, with the orders they placed in the period.') }}</p>
                <DataTable :columns="newUserColumns" :rows="data?.new_users ?? []" :empty="t('No new users in this period.')" />
            </Card>

            <Card v-if="show('leads')" class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Leads — Daily Trend') }}</p>
                <div class="nar-kpi-grid mb-4">
                    <KpiCard :label="t('Sign-ups')" :value="leadTotal('sign_up', 'current')" :previous="leadPrev('sign_up')" icon="fas fa-user-plus" />
                    <KpiCard :label="t('Newsletter sign-ups')" :value="leadTotal('newsletter_signup', 'current')" :previous="leadPrev('newsletter_signup')" icon="fas fa-newspaper" />
                    <KpiCard :label="t('Contact forms')" :value="leadTotal('contact_form_submit', 'current')" :previous="leadPrev('contact_form_submit')" icon="fas fa-envelope" />
                </div>
                <KpiTrendChart
                    v-if="leadSeries.length"
                    :series="leadSeries"
                    :metrics="[
                        { key: 'sign_up', label: t('Sign-ups'), color: '#3b82f6' },
                        { key: 'newsletter_signup', label: t('Newsletter sign-ups'), color: '#10b981' },
                        { key: 'contact_form_submit', label: t('Contact forms'), color: '#f59e0b' },
                    ]"
                    type="area"
                    :height="260"
                />
                <p v-else class="nar-text-muted py-6 text-center text-xs">{{ t('No leads in this period.') }}</p>
            </Card>

            <Card v-if="show('leads_by_source')" class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Leads by source') }}</p>
                <DataTable :columns="leadColumns" :rows="data?.leads?.by_source ?? []" :empty="t('No leads in this period.')" />
            </Card>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import DataTable from '../DataTable.vue'
import { t } from '../../utils/i18n.js'
import { formatValue } from '../../utils/format.js'
import { blockFilter, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: { type: Object, required: true },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

const loading = ref(false)
const error = ref(null)
const data = ref(null)

const unwrap = (key) => Object.fromEntries(Object.entries(data.value?.kpis ?? {}).map(([k, v]) => [k, v?.[key] ?? 0]))
const kpi = computed(() => unwrap('current'))
const prev = computed(() => (props.dateRange?.compareFrom ? unwrap('previous') : {}))
const leadSeries = computed(() => data.value?.leads?.series ?? [])

const leadTotal = (event, key) => data.value?.leads?.totals?.[event]?.[key] ?? 0
const leadPrev = (event) => (props.dateRange?.compareFrom ? leadTotal(event, 'previous') : null)

function costCell(row, value, kind) {
    if (row.mixed_currencies && kind !== 'cost') { return t('mixed currencies') }
    if (row.other_currency && (kind === 'roas' || kind === 'cost_per_order')) { return t('other currency') }
    if (value === null || value === undefined) { return '—' }
    if (kind === 'roas') { return formatValue(value, 'number') }

    return formatValue(value, 'currency', row.currency || 'RON')
}

const hasCost = (rows) => rows.some((row) => row.cost !== null && row.cost !== undefined)

const channelColumns = computed(() => [
    { key: 'source', label: t('Source') },
    { key: 'medium', label: t('Medium') },
    { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
    { key: 'orders', label: t('Orders'), align: 'right', format: 'number' },
    { key: 'conversion_rate', label: t('Conversion Rate'), align: 'right', format: 'percent' },
    { key: 'revenue', label: t('Revenue'), align: 'right', format: 'currency' },
    { key: 'revenue_per_session', label: t('Revenue per session'), align: 'right', format: 'currency' },
])

const campaignColumns = computed(() => {
    const columns = [
        { key: 'campaign', label: t('Campaign') },
        // Sursa și mediul într-o coloană (ca în GA): tabelul are loc pentru cost, ROAS și cost per comandă.
        { key: 'source', label: t('Source / medium') },
        { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
        { key: 'orders', label: t('Orders'), align: 'right', format: 'number' },
        { key: 'conversion_rate', label: t('Conversion Rate'), align: 'right', format: 'percent' },
        { key: 'revenue', label: t('Revenue'), align: 'right', format: 'currency' },
    ]

    if (hasCost(data.value?.campaigns ?? [])) {
        columns.push(
            { key: 'cost', label: t('Cost'), align: 'right', format: 'currency' },
            { key: 'roas', label: t('ROAS'), align: 'right', format: 'number' },
            { key: 'cost_per_order', label: t('Cost per order'), align: 'right', format: 'currency' },
        )
    }

    return columns
})

const newUserColumns = computed(() => [
    { key: 'source', label: t('Source') },
    { key: 'medium', label: t('Medium') },
    { key: 'new_users', label: t('New users'), align: 'right', format: 'number' },
    { key: 'orders', label: t('Orders'), align: 'right', format: 'number' },
    { key: 'revenue', label: t('Revenue'), align: 'right', format: 'currency' },
])

const leadColumns = computed(() => [
    { key: 'source', label: t('Source') },
    { key: 'medium', label: t('Medium') },
    { key: 'sign_up', label: t('Sign-ups'), align: 'right', format: 'number' },
    { key: 'newsletter_signup', label: t('Newsletter sign-ups'), align: 'right', format: 'number' },
    { key: 'contact_form_submit', label: t('Contact forms'), align: 'right', format: 'number' },
    { key: 'total', label: t('Total'), align: 'right', format: 'number' },
])

async function fetchData() {
    if (!props.dateRange?.from) { return }

    loading.value = true
    error.value = null

    const params = {
        date_from: props.dateRange.from,
        date_to: props.dateRange.to,
        compare_from: props.dateRange.compareFrom,
        compare_to: props.dateRange.compareTo,
    }

    try {
        const response = await cachedGet('/nova-vendor/nova-ai-report/acquisition', { params })
        data.value = response.data ?? {}
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
        data.value = null
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
