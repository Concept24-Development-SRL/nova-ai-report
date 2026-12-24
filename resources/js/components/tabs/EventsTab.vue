<template>
    <div class="space-y-6">
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-k-error">
            {{ error }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />

        <!-- Detaliul unui eveniment -->
        <template v-else-if="selectedEvent && detail">
            <div>
                <button type="button" class="nar-back" @click="closeDetail">&larr; {{ t('All events') }}</button>
                <h3 class="nar-section-title" style="margin-bottom: 0.125rem">{{ labelEvent(detail.event_name) }}</h3>
                <p class="nar-page-path">{{ detail.event_name }}</p>
            </div>

            <Card class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Daily trend') }}</p>
                <KpiTrendChart
                    :series="detail.series"
                    :metrics="[{ key: 'occurrences', label: t('Times'), color: '#3b82f6' }, { key: 'sessions', label: t('Sessions'), color: '#06b6d4' }]"
                    type="area"
                    :height="240"
                />
            </Card>

            <div class="nar-grid-2">
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">{{ t('By page type') }}</p>
                    <DataTable :columns="pageTypeColumns" :rows="pageTypeRows" :empty="t('No data in this period.')" />
                </Card>
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">{{ t('By source / medium') }}</p>
                    <DataTable :columns="sourceColumns" :rows="detail.sources" :empty="t('No data in this period.')" />
                </Card>
            </div>

            <Card v-if="detail.products.length" class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Top products') }}</p>
                <DataTable :columns="productColumns" :rows="detail.products">
                    <template #cell-product_name="{ row }">
                        <a :href="novaUrl(`/resources/products/${row.product_id}`)" class="nar-product-link">{{ row.product_name ?? `#${row.product_id}` }}</a>
                    </template>
                </DataTable>
            </Card>
        </template>

        <!-- Lista evenimentelor -->
        <template v-else-if="data">
            <div v-if="show('kpis')" class="nar-kpi-grid">
                <KpiCard :label="t('Total Events')" :value="kpi.total_events" :previous="prev.total_events" icon="fas fa-bolt" />
                <KpiCard :label="t('Event types')" :value="kpi.event_types" :previous="prev.event_types" icon="fas fa-list" />
            </div>

            <Card v-if="show('event')" class="nar-panel">
                <SectionHeading level="group" :title="t('Events per day')" />
                <KpiTrendChart :series="data.series" :metrics="plotMetrics" type="line" :height="260" />
            </Card>

            <Card v-if="show('event')" class="nar-panel">
                <SectionHeading level="group" :title="t('All events')" :note="`${t('Tick up to 10 events to compare them in the chart above; click a name for details.')}${data.users_available === false ? ' ' + t('Users and per-user figures are available for periods of up to 3 months.') : ''}${data.calculated_at ? ' ' + t('Today is calculated up to :time (hourly); the details of an event are live.', { time: data.calculated_at }) : ''}`" />

                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                                <th class="px-3 py-2.5 nar-plot-col" scope="col" :title="t('Plot row')" :aria-label="t('Plot row')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 17 9 11 13 15 21 7" /></svg><span>{{ t('In chart') }}</span></th>
                                <th v-for="col in columns" :key="col.key" scope="col" class="px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide" :class="col.align === 'right' ? 'text-right' : 'text-left'">{{ col.label }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in eventRows" :key="row.event_name" class="border-b border-gray-100 dark:border-gray-700 last:border-0 hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer" @click="openDetail(row.event_name)">
                                <td class="px-3 py-2.5" @click.stop>
                                    <input type="checkbox" :checked="selected.includes(row.event_name)" :aria-label="t('Plot row')" @change="togglePlot(row.event_name)">
                                </td>
                                <td class="px-4 py-2.5 nar-text-strong">
                                    <button type="button" class="nar-product-link" @click.stop="openDetail(row.event_name)">{{ labelEvent(row.event_name) }}</button>
                                    <div class="nar-page-path">{{ row.event_name }}</div>
                                </td>
                                <td class="px-4 py-2.5 nar-text-strong">{{ labelDomain(row.event_domain) }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">
                                    <div>{{ formatValue(row.occurrences, 'number') }}</div>
                                    <div class="nar-page-path">{{ share(row) }}<template v-if="deltaLabel(row.delta_pct)"> · <span :class="deltaClass(row.delta_pct)">{{ deltaLabel(row.delta_pct) }}</span></template></div>
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">{{ formatValue(row.sessions, 'number') }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">{{ row.users === null ? '—' : formatValue(row.users, 'number') }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">{{ row.per_user === null ? '—' : formatValue(row.per_user, 'number') }}</td>
                            </tr>
                            <tr v-if="!eventRows.length">
                                <td :colspan="columns.length + 1" class="px-4 py-6 text-center text-xs nar-text-muted">{{ t('No data in this period.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import KpiUnavailable from '../KpiUnavailable.vue'
import SectionHeading from '../SectionHeading.vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import DataTable from '../DataTable.vue'
import { t } from '../../utils/i18n.js'
import { labelEvent, labelDomain, labelPageType } from '../../utils/labels'
import { formatValue, formatDelta } from '../../utils/format.js'
import { blockFilter, blockValues, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: { type: Object, required: true },
    only: { type: Array, default: null },
})

const show = blockFilter(props)
/** În Roluri, doar evenimentele cerute („event:voucher_applied”), în tabel și în grafic. */
const wantedEvents = blockValues(props, 'event')

const PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#84cc16', '#f97316', '#14b8a6']

const loading = ref(false)
const error = ref(null)
const data = ref(null)
const detail = ref(null)
const selectedEvent = ref(null)
const selected = ref(wantedEvents)
const customPlot = ref(wantedEvents.length > 0)

const eventRows = computed(() => (wantedEvents.length ? (data.value?.events ?? []).filter((row) => wantedEvents.includes(row.event_name)) : data.value?.events ?? []))

const kpi = computed(() => Object.fromEntries(Object.entries(data.value?.kpis ?? {}).map(([k, v]) => [k, v?.current ?? 0])))
const prev = computed(() => {
    if (!props.dateRange?.compareFrom) { return {} }

    return Object.fromEntries(Object.entries(data.value?.kpis ?? {}).map(([k, v]) => [k, v?.previous ?? 0]))
})

const columns = computed(() => [
    { key: 'event', label: t('Event') },
    { key: 'domain', label: t('Domain') },
    { key: 'occurrences', label: t('Times'), align: 'right' },
    { key: 'sessions', label: t('Sessions'), align: 'right' },
    { key: 'users', label: t('Users'), align: 'right' },
    { key: 'per_user', label: t('Per user'), align: 'right' },
])
const pageTypeColumns = computed(() => [
    { key: 'label', label: t('Page type') },
    { key: 'occurrences', label: t('Times'), align: 'right', format: 'number' },
])
const sourceColumns = computed(() => [
    { key: 'source', label: t('Source') },
    { key: 'medium', label: t('Medium') },
    { key: 'occurrences', label: t('Times'), align: 'right', format: 'number' },
])
const productColumns = computed(() => [
    { key: 'product_name', label: t('Product') },
    { key: 'occurrences', label: t('Times'), align: 'right', format: 'number' },
])
const pageTypeRows = computed(() => (detail.value?.page_types ?? []).map((row) => ({ ...row, label: row.page_type === '(unknown)' ? t('Unknown') : labelPageType(row.page_type) })))

/** În Roluri, fără linia „Total”: ar turti evenimentele cerute la zero. */
const plotMetrics = computed(() => [
    ...(wantedEvents.length ? [] : [{ key: 'total', label: t('Total'), color: '#6b7280' }]),
    ...(data.value?.plot ?? []).map((line, i) => ({ key: line.key, label: labelEvent(line.event_name), color: PALETTE[i % PALETTE.length] })),
])

function share(row) {
    const total = kpi.value.total_events

    return total > 0 ? `${formatValue((row.occurrences / total) * 100, 'number')}%` : '—'
}

function deltaLabel(value) {
    return value === null || value === undefined ? '' : formatDelta(value)
}

function deltaClass(value) {
    return value === null || value === undefined ? 'nar-text-muted' : (value >= 0 ? 'nar-text-good' : 'nar-text-bad')
}

function novaUrl(path) {
    return typeof Nova !== 'undefined' && typeof Nova.url === 'function' ? Nova.url(path) : `/nova${path}`
}

function rangeParams() {
    return {
        date_from: props.dateRange.from,
        date_to: props.dateRange.to,
        compare_from: props.dateRange.compareFrom,
        compare_to: props.dateRange.compareTo,
    }
}

async function request(path, params) {
    const response = await cachedGet(`/nova-vendor/nova-ai-report/${path}`, { params })

    return response.data ?? {}
}

async function load() {
    loading.value = true
    error.value = null

    try {
        if (selectedEvent.value) {
            detail.value = await request('events/detail', { ...rangeParams(), event: selectedEvent.value })
        } else {
            data.value = await request('events', { ...rangeParams(), plot: customPlot.value ? selected.value : undefined })
            if (!customPlot.value) {
                selected.value = (data.value.plot ?? []).map((line) => line.event_name)
            }
        }
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
    } finally {
        loading.value = false
    }
}

async function togglePlot(name) {
    const next = selected.value.includes(name) ? selected.value.filter((n) => n !== name) : [...selected.value, name].slice(-10)

    selected.value = next
    customPlot.value = true

    try {
        data.value = { ...data.value, ...(await request('events/plot', { ...rangeParams(), names: next })) }
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
    }
}

function openDetail(name) {
    selectedEvent.value = name
    detail.value = null
    load()
}

function closeDetail() {
    selectedEvent.value = null
    detail.value = null
    load()
}

onMounted(load)

watch(() => props.dateRange, load, { deep: true })
</script>
