<template>
    <div class="space-y-6">
        <!-- Loading -->
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <!-- Error -->
        <div v-else-if="error" class="nar-k-error">
            {{ error }}
        </div>

        <!-- Data -->
        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>
            <!-- KPI Cards Grid -->
            <div v-if="show('kpis')" class="nar-kpi-grid">
                <KpiCard
                    :label="t('Sessions')"
                    :value="kpi.sessions"
                    :previous="prev.sessions"
                    icon="fas fa-chart-line"
                />
                <KpiCard
                    :label="t('Unique Users')"
                    :value="kpi.unique_users"
                    :previous="prev.unique_users"
                    icon="fas fa-users"
                />
                <KpiCard
                    :label="t('Page Views')"
                    :value="kpi.page_views"
                    :previous="prev.page_views"
                    icon="fas fa-eye"
                />
                <KpiCard
                    :label="t('Bounce Rate')"
                    :value="kpi.bounce_rate"
                    :previous="prev.bounce_rate"
                    format="percent"
                    :inverse="true"
                    icon="fas fa-arrow-right-from-bracket"
                />
                <KpiCard
                    :label="t('Avg. Session Duration')"
                    :value="kpi.avg_session_duration_sec"
                    :previous="prev.avg_session_duration_sec"
                    format="duration"
                    icon="fas fa-clock"
                />
                <KpiCard
                    :label="t('Pages / Session')"
                    :value="kpi.pages_per_session"
                    :previous="prev.pages_per_session"
                    icon="fas fa-layer-group"
                />
                <KpiCard
                    :label="t('Conversions')"
                    :value="kpi.conversions"
                    :previous="prev.conversions"
                    icon="fas fa-shopping-cart"
                />
                <KpiCard
                    :label="t('Revenue')"
                    :value="kpi.revenue"
                    :previous="prev.revenue"
                    format="currency"
                    icon="fas fa-coins"
                />
            </div>

            <!-- Sessions + Users trend -->
            <Card v-if="show('trend')" class="nar-panel">
                <p class="nar-card-title mb-4">
                    {{ t('Sessions & Users — Daily Trend') }}
                </p>
                <KpiTrendChart
                    :series="series"
                    :metrics="[
                        { key: 'sessions', label: 'Sessions', color: '#3b82f6' },
                        { key: 'unique_users', label: 'Users', color: '#10b981' },
                    ]"
                    type="area"
                    :height="280"
                />
            </Card>

            <!-- Bounce rate trend (best-effort: only shown when data is present) -->
            <Card v-if="hasBounceRateSeries && show('bounce')" class="nar-panel">
                <p class="nar-card-title mb-4">
                    {{ t('Bounce Rate — Daily Trend') }}
                </p>
                <KpiTrendChart
                    :series="series"
                    :metrics="[{ key: 'bounce_rate', label: 'Bounce Rate (%)', color: '#ef4444' }]"
                    type="line"
                    :height="200"
                />
            </Card>

            <!-- Breakdowns: Source + Medium -->
            <div v-if="show('sources')" class="nar-grid-2">
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">
                    {{ t('Top Sources') }}
                </p>
                    <KpiPartitionChart :data="sourceData" :height="280" />
                </Card>
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">
                    {{ t('Top Mediums') }}
                </p>
                    <KpiPartitionChart :data="mediumData" :height="280" />
                </Card>
            </div>

            <!-- Technology and language -->
            <template v-if="technology && show('technology')">
                <h3 v-if="!only" class="nar-section-title">{{ t('Technology and language') }}</h3>
                <div class="nar-grid-2">
                    <Card v-for="block in technologyBlocks" :key="block.key" class="nar-panel">
                        <p class="nar-card-title mb-4">{{ block.title }}</p>
                        <DataTable :columns="technologyColumns(block.label)" :rows="technology[block.key] ?? []" :empty="t('No sessions in this period.')" />
                    </Card>
                </div>
            </template>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import { t } from '../../utils/i18n.js'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'
import DataTable from '../DataTable.vue'
import { blockFilter, blockValues, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: {
        type: Object,
        required: true,
    },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

// ─── State ────────────────────────────────────────────────────────────────────

const loading = ref(false)
const error   = ref(null)
const data    = ref(null)

// ─── Derived ──────────────────────────────────────────────────────────────────

const kpi = computed(() => {
    const kpis = data.value?.kpis ?? {}
    return Object.fromEntries(Object.entries(kpis).map(([k, v]) => [k, (v !== null && typeof v === 'object') ? (v?.current ?? 0) : v]))
})
const prev = computed(() => {
    if (!props.dateRange?.compareFrom) { return {} }

    const kpis = data.value?.kpis ?? {}
    return Object.fromEntries(Object.entries(kpis).map(([k, v]) => [k, (v !== null && typeof v === 'object') ? (v?.previous ?? 0) : v]))
})
const series = computed(() => data.value?.series ?? [])
const technology = computed(() => data.value?.technology ?? null)

const technologyBlocks = computed(() => {
    const blocks = [
        { key: 'browser', title: t('Browser'), label: t('Browser') },
        { key: 'os', title: t('Operating system'), label: t('Operating system') },
        { key: 'screen', title: t('Screen resolution'), label: t('Resolution') },
        { key: 'language', title: t('Browser language'), label: t('Language') },
        { key: 'site_locale', title: t('Site language'), label: t('Language') },
    ]
    const wanted = blockValues(props, 'technology')

    return wanted.length ? blocks.filter((block) => wanted.includes(block.key)) : blocks
})

const technologyColumns = (label) => [
    { key: 'value', label },
    { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
    { key: 'orders', label: t('Orders'), align: 'right', format: 'number' },
    { key: 'conversion_rate', label: t('Conversion'), align: 'right', format: 'percent' },
    { key: 'revenue', label: t('Revenue'), align: 'right', format: 'currency' },
]

const hasBounceRateSeries = computed(
    () => series.value.length > 0 && series.value.some((row) => row.bounce_rate != null),
)

/** Top 10 sources by sessions */
const sourceData = computed(() => {
    const breakdown = data.value?.breakdown_source ?? []
    return breakdown
        .slice(0, 10)
        .map((item) => ({ label: item.source ?? item.label ?? '(direct)', value: item.sessions ?? item.value ?? 0 }))
})

/** Top 10 mediums by sessions */
const mediumData = computed(() => {
    const breakdown = data.value?.breakdown_medium ?? []
    return breakdown
        .slice(0, 10)
        .map((item) => ({ label: item.medium ?? item.label ?? '(none)', value: item.sessions ?? item.value ?? 0 }))
})

// ─── Fetch ────────────────────────────────────────────────────────────────────

async function fetchData() {
    loading.value = true
    error.value   = null

    const params = {
        date_from:    props.dateRange.from,
        date_to:      props.dateRange.to,
        compare_from: props.dateRange.compareFrom,
        compare_to:   props.dateRange.compareTo,
    }

    try {
        const response = await cachedGet('/nova-vendor/nova-ai-report/traffic', { params })
        data.value = response.data ?? {}
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
        data.value  = null
    } finally {
        loading.value = false
    }
}

// ─── Lifecycle ────────────────────────────────────────────────────────────────

onMounted(fetchData)

watch(() => props.dateRange, fetchData, { deep: true })
</script>
