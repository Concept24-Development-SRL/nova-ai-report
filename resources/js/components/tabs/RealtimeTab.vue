<template>
    <div class="space-y-6">
        <div v-if="loading && !data" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error && !data" class="rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 px-4 py-3 nar-text-bad text-sm">
            {{ error }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />

        <template v-else-if="data">
            <div class="flex items-center justify-between gap-3">
                <h3 class="nar-section-title" style="margin-bottom: 0">{{ t('Last 30 minutes') }}</h3>
                <span class="nar-live"><span class="nar-live__dot" aria-hidden="true" />{{ t('Updated :time, refreshes every 30 s', { time: updatedAt }) }}</span>
            </div>

            <div class="nar-kpi-grid">
                <KpiCard :label="t('Active users now')" :value="data.active_now" :previous="null" icon="fas fa-user-clock" />
                <KpiCard :label="t('Users in the last 30 minutes')" :value="data.active_30" :previous="null" icon="fas fa-users" />
            </div>

            <Card class="p-5">
                <p class="nar-card-title mb-1">{{ t('Page views per minute') }}</p>
                <p class="nar-note mb-4">{{ t('Each bar is one minute, the most recent on the right.') }}</p>
                <KpiTrendChart :series="data.per_minute" :metrics="[{ key: 'page_views', label: t('Page views'), color: '#3b82f6' }]" type="bar" :height="220" />
            </Card>

            <div class="nar-grid-2">
                <Card class="p-5">
                    <p class="nar-card-title mb-4">{{ t('Sources') }}</p>
                    <DataTable :columns="sourceColumns" :rows="data.sources" :empty="t('No active sessions.')" />
                </Card>
                <Card class="p-5">
                    <p class="nar-card-title mb-4">{{ t('Devices') }}</p>
                    <KpiPartitionChart :data="deviceData" :height="220" />
                </Card>
            </div>

            <div class="nar-grid-2">
                <Card class="p-5">
                    <p class="nar-card-title mb-4">{{ t('Top events') }}</p>
                    <DataTable :columns="eventColumns" :rows="eventRows" :empty="t('No events in the last 30 minutes.')" />
                </Card>
                <Card class="p-5">
                    <p class="nar-card-title mb-4">{{ t('Pages viewed now') }}</p>
                    <DataTable :columns="pageColumns" :rows="data.pages" :empty="t('No page views in the last 30 minutes.')">
                        <template #cell-title="{ row }">
                            <div>{{ row.title || row.page_url }}</div>
                            <div v-if="row.title" class="nar-page-path">{{ row.page_url }}</div>
                        </template>
                    </DataTable>
                </Card>
            </div>
        </template>
    </div>
</template>

<script setup>
import axios from 'axios'
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import KpiUnavailable from '../KpiUnavailable.vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'
import DataTable from '../DataTable.vue'
import { t } from '../../utils/i18n.js'
import { labelEvent } from '../../utils/labels'

const REFRESH_MS = 30000

const props = defineProps({
    dateRange: { type: Object, default: () => ({}) },
})

const loading = ref(false)
const error = ref(null)
const data = ref(null)
const updatedAt = ref('')
let timer = null

const sourceColumns = computed(() => [
    { key: 'source', label: t('Source') },
    { key: 'medium', label: t('Medium') },
    { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
])
const eventColumns = computed(() => [
    { key: 'event_label', label: t('Event') },
    { key: 'occurrences', label: t('Times'), align: 'right', format: 'number' },
])
const pageColumns = computed(() => [
    { key: 'title', label: t('Page') },
    { key: 'views', label: t('Page views'), align: 'right', format: 'number' },
    { key: 'active_now', label: t('Active now'), align: 'right', format: 'number' },
])
const eventRows = computed(() => (data.value?.top_events ?? []).map((row) => ({ ...row, event_label: labelEvent(row.event_name) })))
const deviceData = computed(() => (data.value?.devices ?? []).map((row) => ({ label: deviceLabel(row.device_type), value: row.sessions })))

function deviceLabel(type) {
    return { desktop: t('Desktop'), mobile: t('Mobile'), tablet: t('Tablet') }[type] ?? t('Unknown')
}

async function fetchData() {
    const first = data.value === null
    loading.value = first
    error.value = null

    try {
        const client = typeof Nova !== 'undefined' ? Nova.request() : axios
        const response = await client.get('/nova-vendor/nova-ai-report/realtime')
        data.value = response.data ?? {}
        updatedAt.value = new Date().toLocaleTimeString()
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
    } finally {
        loading.value = false
    }
}

function tick() {
    if (document.visibilityState === 'visible') {
        fetchData()
    }
}

watch(() => props.dateRange?.segment, fetchData)

onMounted(() => {
    fetchData()
    timer = setInterval(tick, REFRESH_MS)
    document.addEventListener('visibilitychange', tick)
})

onBeforeUnmount(() => {
    clearInterval(timer)
    document.removeEventListener('visibilitychange', tick)
})
</script>
