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
                <KpiCard :label="t('Conversion Rate')" :value="kpi('conversion_rate')" :previous="prev('conversion_rate')" format="percent" icon="fas fa-percent" />
                <KpiCard :label="t('Sessions')" :value="kpi('sessions')" :previous="prev('sessions')" format="number" icon="fas fa-users" />
                <KpiCard :label="t('Avg. Order Value')" :value="kpi('aov')" :previous="prev('aov')" format="currency" icon="fas fa-receipt" />
                <KpiCard :label="t('Unique Users')" :value="kpi('unique_users')" :previous="prev('unique_users')" format="number" icon="fas fa-user" />
                <KpiCard :label="t('Cart Abandonment')" :value="kpi('cart_abandonment_rate')" :previous="prev('cart_abandonment_rate')" format="percent" icon="fas fa-shopping-basket" :inverse="true" />
            </div>

            <!-- Sales channels: hidden when the Kpi module is off (API returns null) -->
            <section v-if="channels" class="mb-6">
                <SectionHeading
                    :title="t('Sales channels')"
                    :note="t('What the shop sells through its own AI assistant and through visitors sent by external AI assistants.')"
                />

                <Card class="nar-panel">
                    <SectionHeading
                        level="group"
                        :title="t('In-store AI assistant')"
                        :note="t('An order is attributed to the assistant when the purchased product was clicked from the assistant in the same session, before the purchase. Value = the product lines only.')"
                    />
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Clicks on recommended products')" :value="assistant.current.clicks" :previous="assistant.previous.clicks" format="number" icon="fas fa-hand-pointer" />
                        <KpiCard tile :label="t('Attributed orders')" :value="assistant.current.orders" :previous="assistant.previous.orders" format="number" icon="fas fa-shopping-bag" />
                        <KpiCard tile :label="t('Attributed value')" :value="assistant.current.revenue" :previous="assistant.previous.revenue" format="currency" icon="fas fa-coins" />
                    </div>
                </Card>

                <Card class="nar-panel">
                    <SectionHeading
                        level="group"
                        :title="t('Traffic from AI assistants')"
                        :note="t('Visits that arrive from ChatGPT, Perplexity, Gemini, Copilot, Claude and similar assistants (medium &quot;ai&quot;). Orders and value = visits that ended with a purchase.')"
                    />
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Visits')" :value="aiTraffic.current.sessions" :previous="aiTraffic.previous.sessions" format="number" icon="fas fa-robot" />
                        <KpiCard tile :label="t('Orders')" :value="aiTraffic.current.conversions" :previous="aiTraffic.previous.conversions" format="number" icon="fas fa-shopping-bag" />
                        <KpiCard tile :label="t('Value')" :value="aiTraffic.current.revenue" :previous="aiTraffic.previous.revenue" format="currency" icon="fas fa-coins" />
                        <div class="nar-kpi-card nar-kpi-card--tile">
                            <span class="nar-kpi-card__label">{{ t('Sources') }}</span>
                            <ul v-if="aiTraffic.current.by_source.length" class="nar-source-list">
                                <li v-for="row in aiTraffic.current.by_source" :key="row.source">
                                    <span class="truncate">{{ row.source }}</span>
                                    <span class="tabular-nums font-semibold">{{ formatValue(row.sessions, 'number') }}</span>
                                </li>
                            </ul>
                            <span v-else class="nar-text-muted text-xs">{{ t('No visits from AI assistants in this period.') }}</span>
                        </div>
                    </div>
                </Card>
            </section>

            <Card class="nar-panel mb-6">
                <h3 class="nar-card-title mb-4">{{ t('Revenue & Orders Trend') }}</h3>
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

            <Card class="nar-panel" v-if="breakdownData.length > 0">
                <h3 class="nar-card-title mb-4">{{ t('Revenue by Traffic Source') }}</h3>
                <div class="max-w-sm mx-auto">
                    <KpiPartitionChart :data="breakdownData" :height="280" />
                </div>
            </Card>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, watch, onMounted, computed } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'
import { t } from '../../utils/i18n.js'
import { formatValue } from '../../utils/format.js'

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

const compareOn = computed(() => Boolean(props.dateRange?.compareFrom))

function prev(key) {
    return compareOn.value ? (data.value?.kpis?.[key]?.previous ?? null) : null
}

const breakdownData = computed(() => data.value?.breakdown ?? [])

const channels = computed(() => data.value?.channels ?? null)

const emptyAssistant = { clicks: 0, orders: 0, revenue: 0 }
const emptyAiTraffic = { sessions: 0, conversions: 0, revenue: 0, by_source: [] }

const nullified = (empty) => Object.fromEntries(Object.keys(empty).map((k) => [k, null]))

const assistant = computed(() => ({
    current:  { ...emptyAssistant, ...(channels.value?.assistant?.current ?? {}) },
    previous: compareOn.value ? { ...emptyAssistant, ...(channels.value?.assistant?.previous ?? {}) } : nullified(emptyAssistant),
}))

const aiTraffic = computed(() => ({
    current:  { ...emptyAiTraffic, ...(channels.value?.ai_traffic?.current ?? {}) },
    previous: compareOn.value ? { ...emptyAiTraffic, ...(channels.value?.ai_traffic?.previous ?? {}) } : nullified(emptyAiTraffic),
}))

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
