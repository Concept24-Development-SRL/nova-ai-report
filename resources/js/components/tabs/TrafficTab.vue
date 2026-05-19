import axios from 'axios'
<template>
    <div class="space-y-6">
        <!-- Loading -->
        <div v-if="loading" class="text-gray-500 py-8 text-center">Loading...</div>

        <!-- Error -->
        <div v-else-if="error" class="rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 px-4 py-3 text-red-700 dark:text-red-400 text-sm">
            {{ error }}
        </div>

        <!-- Data -->
        <template v-else>
            <!-- KPI Cards Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <KpiCard
                    label="Sessions"
                    :value="kpi.sessions"
                    :previous="prev.sessions"
                    icon="fas fa-chart-line"
                />
                <KpiCard
                    label="Unique Users"
                    :value="kpi.unique_users"
                    :previous="prev.unique_users"
                    icon="fas fa-users"
                />
                <KpiCard
                    label="Page Views"
                    :value="kpi.page_views"
                    :previous="prev.page_views"
                    icon="fas fa-eye"
                />
                <KpiCard
                    label="Bounce Rate"
                    :value="kpi.bounce_rate"
                    :previous="prev.bounce_rate"
                    format="percent"
                    :inverse="true"
                    icon="fas fa-arrow-right-from-bracket"
                />
                <KpiCard
                    label="Avg. Session Duration"
                    :value="kpi.avg_session_duration_sec"
                    :previous="prev.avg_session_duration_sec"
                    format="duration"
                    icon="fas fa-clock"
                />
                <KpiCard
                    label="Pages / Session"
                    :value="kpi.pages_per_session"
                    :previous="prev.pages_per_session"
                    icon="fas fa-layer-group"
                />
                <KpiCard
                    label="Conversions"
                    :value="kpi.conversions"
                    :previous="prev.conversions"
                    icon="fas fa-shopping-cart"
                />
                <KpiCard
                    label="Revenue"
                    :value="kpi.revenue"
                    :previous="prev.revenue"
                    format="currency"
                    icon="fas fa-coins"
                />
            </div>

            <!-- Sessions + Users trend -->
            <Card class="p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                    Sessions &amp; Users — Daily Trend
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
            <Card v-if="hasBounceRateSeries" class="p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                    Bounce Rate — Daily Trend
                </p>
                <KpiTrendChart
                    :series="series"
                    :metrics="[{ key: 'bounce_rate', label: 'Bounce Rate (%)', color: '#ef4444' }]"
                    type="line"
                    :height="200"
                />
            </Card>

            <!-- Breakdowns: Source + Medium -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Card class="p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                        Top Sources
                    </p>
                    <KpiPartitionChart :data="sourceData" :height="280" />
                </Card>
                <Card class="p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                        Top Mediums
                    </p>
                    <KpiPartitionChart :data="mediumData" :height="280" />
                </Card>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'

const props = defineProps({
    dateRange: {
        type: Object,
        required: true,
    },
})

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
    const kpis = data.value?.kpis ?? {}
    return Object.fromEntries(Object.entries(kpis).map(([k, v]) => [k, (v !== null && typeof v === 'object') ? (v?.previous ?? 0) : v]))
})
const series = computed(() => data.value?.series ?? [])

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
        const client = typeof Nova !== 'undefined'
            ? Nova.request()
            : axios

        const response = await client.get('/nova-vendor/nova-ai-report/traffic', { params })
        data.value = response.data ?? {}
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? 'Unknown error'
        data.value  = null
    } finally {
        loading.value = false
    }
}

// ─── Lifecycle ────────────────────────────────────────────────────────────────

onMounted(fetchData)

watch(() => props.dateRange, fetchData, { deep: true })
</script>
