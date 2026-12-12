<template>
    <div>
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-text-bad py-4 text-sm">
            {{ t('Failed to load') }}: {{ error.message }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>
            <div v-if="show('kpis')" class="nar-kpi-grid mb-6">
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
                    v-if="show('carts')"
                    :title="t('Abandoned and recovered carts')"
                    :note="t('Not to be confused with the visit figures above (visits that added to cart without ordering): here the shop’s own carts are counted. A cart counts as abandoned once it has been left untouched past the shop’s abandoned-cart delay, and is counted once. It is recovered when the same customer, or the same visitor from the same cart, places an order within 30 days. A cart left again after being refilled counts as a new abandonment. Values are cart values; the recovery rate is recovered carts out of the carts abandoned in the period.')"
                />

                <Card v-if="show('carts')" class="nar-panel">
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Abandoned carts')" :value="abandoned.current.abandoned" :previous="abandonedPrev('abandoned')" format="number" icon="fas fa-cart-arrow-down" :inverse="true" />
                        <KpiCard tile :label="t('Abandoned value')" :value="abandoned.current.abandoned_value" :previous="abandonedPrev('abandoned_value')" format="currency" icon="fas fa-hand-holding-usd" :inverse="true" />
                        <KpiCard tile :label="t('Recovered carts')" :value="abandoned.current.recovered" :previous="abandonedPrev('recovered')" format="number" icon="fas fa-undo" />
                        <KpiCard tile :label="t('Recovered value')" :value="abandoned.current.recovered_value" :previous="abandonedPrev('recovered_value')" format="currency" icon="fas fa-coins" />
                        <KpiCard tile :label="t('Recovery rate')" :value="abandoned.current.recovery_rate" :previous="abandonedPrev('recovery_rate')" format="percent" icon="fas fa-percent" />
                    </div>
                </Card>

                <Card v-if="show('reminder')" class="nar-panel">
                    <SectionHeading
                        level="group"
                        :title="t('With and without a reminder email')"
                        :note="t('All the carts of the period, in three rows that add up to the totals above: carts that got the reminder email, carts of customers with an account that did not get it, and carts of visitors without an account, whom the shop cannot email.')"
                    />
                    <DataTable :columns="reminderColumns" :rows="reminderRows" :empty="t('No abandoned carts in this period.')" />
                    <p class="nar-note mt-3">{{ t("The reminder email now goes only to newsletter subscribers, so the two rows compare different groups of customers: the difference between them doesn't show the effect of the email.") }}</p>
                </Card>

                <div v-if="show('no_reminder') || show('recovery_time')" class="nar-grid-2" :class="{ 'nar-grid-2--single': !(show('no_reminder') && show('recovery_time')) }">
                    <Card v-if="show('no_reminder')" class="nar-panel">
                        <SectionHeading
                            level="group"
                            :title="t('Carts that cannot get a reminder')"
                            :note="t('Carts of visitors without an account that got no reminder: the shop has no email address to write to them. Asking for the email earlier in checkout is the usual way to reach them.')"
                        />
                        <div class="nar-tile-grid">
                            <KpiCard tile :label="t('Carts without an account')" :value="abandoned.current.without_account?.count ?? null" :previous="abandonedPrev('without_account', 'count')" format="number" icon="fas fa-user-slash" :inverse="true" />
                            <KpiCard tile :label="t('Their value')" :value="abandoned.current.without_account?.value ?? null" :previous="abandonedPrev('without_account', 'value')" format="currency" icon="fas fa-hand-holding-usd" :inverse="true" />
                        </div>
                    </Card>

                    <Card v-if="show('recovery_time')" class="nar-panel">
                        <SectionHeading
                            level="group"
                            :title="t('Time to recovery')"
                            :note="t('How long after the abandonment the recovered carts became orders. It shows when a reminder still has a chance: the usual series is one email after an hour, one after a day, one after two days.')"
                        />
                        <DataTable :columns="recoveryColumns" :rows="recoveryRows" :empty="t('No recovered carts in this period.')" />
                    </Card>
                </div>

                <Card v-if="automation && show('automation')" class="nar-panel">
                    <SectionHeading
                        level="group"
                        :title="t('What the abandoned-cart automation brings')"
                        :note="t('Carts entered in the automation: the customers who got the emails compared with the control group, who got nothing. The difference between the two recovery rates is the effect of the emails; the verdict, with its confidence, is in the automation report.')"
                    />
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Recovery with the emails')" :value="automation.test.recovery_rate" format="percent" icon="fas fa-envelope" />
                        <KpiCard tile :label="t('Recovery in the control group')" :value="automation.control.recovery_rate" format="percent" icon="fas fa-user-friends" />
                        <KpiCard tile :label="t('Carts with emails')" :value="automation.test.enrolled" format="number" icon="fas fa-cart-arrow-down" />
                        <KpiCard tile :label="t('Carts in the control group')" :value="automation.control.enrolled" format="number" icon="fas fa-cart-arrow-down" />
                    </div>
                    <DataTable class="mt-4" :columns="stepColumns" :rows="stepRows" :empty="t('No email sent in this period.')" />
                    <p class="nar-note mt-3">
                        {{ t('For comparison, published averages for abandoned-cart emails: about 6% of recipients click and 1.5–3.3% place an order (Klaviyo, Omnisend). They count an order within 5 days of the email; here it is any order within 30 days of the abandonment.') }}
                        <template v-for="flow in automation.flows" :key="flow.id">
                            <a :href="novaUrl(`/automations/${flow.id}`)" class="nar-product-link">{{ t('Report') }}: {{ flow.name }}</a>
                        </template>
                    </p>
                </Card>

                <AbandonedCartsList v-if="show('carts_list')" :date-range="dateRange" />
            </section>

            <Card v-if="show('trend')" class="nar-panel mb-6">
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

            <Card v-if="show('compare')" class="nar-panel">
                <h3 class="nar-card-title mb-4">{{ t('Current vs. Previous Period') }}</h3>
                <KpiComparisonTable :rows="comparisonRows" />
            </Card>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, watch, onMounted, computed } from 'vue'
import AbandonedCartsList from '../AbandonedCartsList.vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import DataTable from '../DataTable.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiComparisonTable from '../KpiComparisonTable.vue'
import { t } from '../../utils/i18n.js'
import { blockFilter, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: {
        type: Object,
        default: null,
    },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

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

function abandonedPrev(key, sub = null) {
    if (!props.dateRange?.compareFrom) { return null }
    const value = abandoned.value?.previous?.[key]

    return (sub ? value?.[sub] : value) ?? null
}

const automation = computed(() => abandoned.value?.automation ?? null)
const novaUrl = (path) => (typeof Nova !== 'undefined' && Nova.url ? Nova.url(path) : path)

const recoveryColumns = computed(() => [
    { key: 'label', label: t('After') },
    { key: 'count', label: t('Recovered carts'), align: 'right', format: 'number' },
    { key: 'share', label: t('Share'), align: 'right', format: 'percent' },
])

const recoveryRows = computed(() => {
    const buckets = abandoned.value?.current?.recovery_time
    if (!buckets) { return [] }
    const sum = Object.values(buckets).reduce((total, count) => total + count, 0)
    if (!sum) { return [] }
    const labels = { under_1h: 'Under an hour', under_24h: '1 to 24 hours', under_3d: '1 to 3 days', over_3d: '3 to 30 days' }

    return Object.entries(labels).map(([key, label]) => ({ label: t(label), count: buckets[key] ?? 0, share: Math.round((buckets[key] ?? 0) / sum * 1000) / 10 }))
})

const stepColumns = computed(() => [
    { key: 'step', label: t('Email') },
    { key: 'sent', label: t('Sent'), align: 'right', format: 'number' },
    { key: 'clicked', label: t('Clicked'), align: 'right', format: 'number' },
    { key: 'click_rate', label: t('Click rate'), align: 'right', format: 'percent' },
    { key: 'recovered', label: t('Orders after the email'), align: 'right', format: 'number' },
    { key: 'order_rate', label: t('Order rate'), align: 'right', format: 'percent' },
])

const stepRows = computed(() => (automation.value?.steps ?? []).map((step, index) => ({
    ...step,
    step: `${automation.value.flows.length > 1 ? (automation.value.flows.find((flow) => flow.id === step.flow_id)?.name ?? '') + ' · ' : ''}${t('Email')} ${index + 1}`,
})))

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
        { group: t('With an account, no reminder email'), ...current.without_reminder },
        ...(current.no_account ? [{ group: t('Without an account (cannot get the email)'), ...current.no_account }] : []),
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
        const response = await cachedGet(`/nova-vendor/nova-ai-report/sales?${params}`)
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
