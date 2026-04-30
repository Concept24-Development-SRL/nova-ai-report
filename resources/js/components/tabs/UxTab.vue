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
            <div class="kpi-grid">
                <KpiCard
                    label="Total Events"
                    :value="kpi('total_events')"
                    :previous="prev('total_events')"
                    icon="fas fa-bolt"
                />
                <KpiCard
                    label="Unique Sessions"
                    :value="kpi('unique_sessions')"
                    :previous="prev('unique_sessions')"
                    icon="fas fa-users"
                />
                <KpiCard
                    label="Scroll Depth"
                    :value="kpi('scroll_depth_reached_pct')"
                    :previous="prev('scroll_depth_reached_pct')"
                    format="percent"
                    icon="fas fa-arrow-down"
                />
                <KpiCard
                    label="Rage Clicks"
                    :value="kpi('rage_clicks')"
                    :previous="prev('rage_clicks')"
                    :inverse="true"
                    icon="fas fa-hand-pointer"
                />
                <KpiCard
                    label="Menu Opens"
                    :value="kpi('menu_opens')"
                    :previous="prev('menu_opens')"
                    icon="fas fa-bars"
                />
            </div>

            <!-- Events + Sessions trend -->
            <Card class="p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                    Events &amp; Sessions — Daily Trend
                </p>
                <KpiTrendChart
                    :series="series"
                    :metrics="[
                        { key: 'total_events', label: 'Total Events', color: '#8b5cf6' },
                        { key: 'unique_sessions', label: 'Unique Sessions', color: '#06b6d4' },
                    ]"
                    type="area"
                    :height="280"
                />
            </Card>

            <!-- Breakdowns: Event Types + Page Types -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Card class="p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                        Top Events
                    </p>
                    <KpiPartitionChart :data="eventsData" :height="280" />
                </Card>
                <Card class="p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-4">
                        Page Types
                    </p>
                    <KpiPartitionChart :data="pageTypesData" :height="280" />
                </Card>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import axios from 'axios'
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

function kpi(key) {
    const v = data.value?.kpis?.[key]
    if (v === null || v === undefined) {
        return 0
    }
    if (typeof v === 'object') {
        return v.current ?? 0
    }
    return v
}

function prev(key) {
    const v = data.value?.kpis?.[key]
    if (v && typeof v === 'object') {
        return v.previous ?? null
    }
    return null
}

const series = computed(() => data.value?.series ?? [])

/** Top 10 events by occurrence count */
const eventsData = computed(() => {
    const breakdown = data.value?.breakdown_events ?? []
    return breakdown
        .slice(0, 10)
        .map((item) => ({ label: item.event ?? item.label ?? '(unknown)', value: item.occurrences ?? item.value ?? 0 }))
})

/** Page type distribution */
const pageTypesData = computed(() => {
    const breakdown = data.value?.breakdown_page_types ?? []
    return breakdown
        .slice(0, 10)
        .map((item) => ({ label: item.page_type ?? item.label ?? '(other)', value: item.occurrences ?? item.value ?? 0 }))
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
        const client = typeof Nova !== 'undefined' ? Nova.request() : axios

        const response = await client.get('/nova-vendor/nova-ai-report/ux', { params })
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
