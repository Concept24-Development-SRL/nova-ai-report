<template>
    <div class="space-y-6">
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-k-error">
            {{ error }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />

        <!-- Detaliul unei pagini -->
        <template v-else-if="selectedPage && detail">
            <div v-if="!page">
                <button type="button" class="nar-back" @click="closeDetail">&larr; {{ t('All pages') }}</button>
                <h3 class="nar-section-title" style="margin-bottom: 0.125rem">{{ detail.page.title || detail.page.page_url }}</h3>
                <p class="nar-page-path">{{ detail.page.page_url }}</p>
            </div>

            <div v-if="show('kpis')" class="nar-kpi-grid">
                <KpiCard :label="t('Page views')" :value="detail.page.views" :previous="null" icon="fas fa-eye" />
                <KpiCard :label="t('Unique Sessions')" :value="detail.page.sessions" :previous="null" icon="fas fa-users" />
                <KpiCard :label="t('Entrances')" :value="detail.page.entrances" :previous="null" icon="fas fa-sign-in-alt" />
                <KpiCard :label="t('Entrance bounce rate')" :value="detail.page.bounce_rate" :previous="null" format="percent" :inverse="true" icon="fas fa-undo" />
                <KpiCard :label="t('Cart rate')" :value="detail.conversion.cart_rate" :previous="null" format="percent" icon="fas fa-shopping-cart" />
                <KpiCard :label="t('Conversion from page')" :value="detail.conversion.conversion_rate" :previous="null" format="percent" icon="fas fa-receipt" />
            </div>

            <Card v-if="show('trend')" class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Page views — daily trend') }}</p>
                <KpiTrendChart
                    :series="detail.series"
                    :metrics="[{ key: 'page_views', label: t('Page views'), color: '#3b82f6' }, { key: 'sessions', label: t('Unique Sessions'), color: '#06b6d4' }]"
                    type="area"
                    :height="240"
                />
            </Card>

            <div v-if="show('scroll')" class="nar-grid-2">
                <Card class="nar-panel">
                    <p class="nar-card-title mb-1">{{ t('Scroll depth') }}</p>
                    <p class="nar-note mb-4">{{ t('Share of page views whose visitor reached each scroll mark.') }}</p>
                    <DataTable :columns="scrollColumns" :rows="scrollRows" :empty="t('No data in this period.')" />
                </Card>
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">{{ t('Clicks by type') }}</p>
                    <DataTable :columns="clickColumns" :rows="clickRows" :empty="t('No data in this period.')" />
                </Card>
            </div>

            <Card v-if="show('bands')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Content bands on the page') }}</p>
                <p class="nar-note mb-4">{{ t('In page order: how many visitors saw each band and how many clicked it.') }}</p>
                <DataTable :columns="bandColumns" :rows="detail.bands" :empty="t('No band views in this period.')">
                    <template #cell-block_id="{ row }">
                        <div class="nar-stack">
                            <a v-if="row.owner" :href="novaUrl(row.owner_url)" class="nar-product-link">{{ row.owner }}</a>
                            <span v-if="row.title" class="nar-text-strong">{{ row.title }}</span>
                            <a :href="novaUrl(`/resources/block-texts/${row.block_id}`)" class="nar-product-link nar-stack__sub">#{{ row.block_id }}</a>
                        </div>
                    </template>
                    <template #cell-layout="{ row }">
                        <div class="nar-stack">
                            <span v-if="row.layout_name">{{ row.layout_name }}</span>
                            <span class="nar-stack__sub nar-text-muted">{{ row.layout }}</span>
                        </div>
                    </template>
                </DataTable>
            </Card>

            <div v-if="show('products')" class="nar-grid-2">
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">{{ t('Most clicked products') }}</p>
                    <DataTable :columns="productColumns" :rows="detail.products" :empty="t('No product clicks in this period.')">
                        <template #cell-product_name="{ row }">
                            <a :href="novaUrl(`/resources/products/${row.product_id}`)" class="nar-product-link">{{ row.product_name ?? `#${row.product_id}` }}</a>
                        </template>
                    </DataTable>
                </Card>
                <Card class="nar-panel">
                    <p class="nar-card-title mb-1">{{ t('Conversion from this page') }}</p>
                    <p class="nar-note mb-4">{{ t('Sessions that viewed the page and what they did on the site in the same period.') }}</p>
                    <DataTable :columns="conversionColumns" :rows="conversionRows" />
                </Card>
            </div>
        </template>

        <!-- Lista paginilor -->
        <template v-else-if="data">
            <div class="nar-kpi-grid">
                <KpiCard :label="t('Page views')" :value="kpi.views" :previous="prev.views" icon="fas fa-eye" />
                <KpiCard :label="t('Users')" :value="kpi.users" :previous="prev.users" icon="fas fa-users" />
                <KpiCard :label="t('Avg. engagement time')" :value="kpi.avg_engagement" :previous="prev.avg_engagement" format="duration" icon="fas fa-clock" />
                <KpiCard :label="t('Key events')" :value="kpi.key_events" :previous="prev.key_events" icon="fas fa-bullseye" />
                <KpiCard :label="t('Entrance bounce rate')" :value="kpi.bounce_rate" :previous="prev.bounce_rate" format="percent" :inverse="true" icon="fas fa-undo" />
            </div>

            <Card class="nar-panel">
                <SectionHeading level="group" :title="mode === 'entrances' ? t('Entrances per day') : t('Page views per day')" />
                <KpiTrendChart :series="data.series" :metrics="plotMetrics" type="line" :height="260" />
            </Card>

            <Card class="nar-panel">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div class="nar-subtabs" style="margin: 0">
                        <button type="button" class="nar-subtab" :class="{ 'is-active': mode === 'viewed' }" @click="setMode('viewed')">{{ t('Viewed pages') }}</button>
                        <button type="button" class="nar-subtab" :class="{ 'is-active': mode === 'entrances' }" @click="setMode('entrances')">{{ t('Landing pages') }}</button>
                    </div>
                    <input v-model="search" type="search" class="nar-search" style="width: 16rem" :placeholder="t('Search by path or title')" :aria-label="t('Search by path or title')">
                </div>
                <p class="nar-note mb-4">{{ t('Tick up to 10 pages to compare them in the chart above; click a name for the page detail. Users are distinct over the period; those columns are not sortable.') }}</p>

                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                                <th class="px-3 py-2.5 nar-plot-col" scope="col" :title="t('Plot row')" :aria-label="t('Plot row')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 17 9 11 13 15 21 7" /></svg><span>{{ t('In chart') }}</span></th>
                                <th
                                    v-for="col in columns"
                                    :key="col.key"
                                    scope="col"
                                    :aria-sort="sortState.column === col.key ? (sortState.dir === 'asc' ? 'ascending' : 'descending') : 'none'"
                                    class="px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide"
                                    :class="col.key === 'page' ? 'text-left' : 'text-right'"
                                >
                                    <template v-if="col.sortable === false || col.key === 'page'">{{ col.label }}</template>
                                    <button v-else type="button" class="nar-sort" @click="sortBy(col.key)">
                                        {{ col.label }}<span v-if="sortState.column === col.key" aria-hidden="true">{{ sortState.dir === 'asc' ? ' ▲' : ' ▼' }}</span>
                                    </button>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in data.pages" :key="row.page_url" class="border-b border-gray-100 dark:border-gray-700 last:border-0 hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer" @click="openDetail(row.page_url)">
                                <td class="px-3 py-2.5" @click.stop>
                                    <input type="checkbox" :checked="selected.includes(row.page_url)" :aria-label="t('Plot row')" @change="togglePlot(row.page_url)">
                                </td>
                                <td v-for="col in columns" :key="col.key" class="px-4 py-2.5 nar-text-strong" :class="col.key === 'page' ? 'text-left' : 'text-right tabular-nums'">
                                    <template v-if="col.key === 'page'">
                                        <button type="button" class="nar-product-link" @click.stop="openDetail(row.page_url)">{{ row.title || row.page_url }}</button>
                                        <div v-if="row.title" class="nar-page-path">{{ row.page_url }}</div>
                                    </template>
                                    <template v-else>
                                        <div>{{ cellValue(row, col) }}</div>
                                        <div v-if="col.share" class="nar-page-path">{{ share(row, col.key) }}</div>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="!data.pages.length">
                                <td :colspan="columns.length + 1" class="px-4 py-6 text-center text-xs nar-text-muted">{{ t('No data in this period.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="data.pagination.last_page > 1" class="flex items-center justify-between gap-3 mt-4 text-xs nar-text-muted">
                    <span>{{ t('Page :page of :last', { page: data.pagination.page, last: data.pagination.last_page }) }} · {{ formatValue(data.pagination.total, 'number') }} {{ t('Pages').toLowerCase() }}</span>
                    <span class="flex gap-2">
                        <button type="button" class="nar-back" :disabled="page <= 1" @click="goTo(page - 1)">&larr; {{ t('Previous') }}</button>
                        <button type="button" class="nar-back" :disabled="page >= data.pagination.last_page" @click="goTo(page + 1)">{{ t('Next') }} &rarr;</button>
                    </span>
                </div>
            </Card>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import KpiUnavailable from '../KpiUnavailable.vue'
import SectionHeading from '../SectionHeading.vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import DataTable from '../DataTable.vue'
import { t } from '../../utils/i18n.js'
import { labelEvent } from '../../utils/labels'
import { formatValue } from '../../utils/format.js'
import { blockFilter, cachedGet } from '../../utils/blocks.js'

/** `page`: în Roluri, fila se deschide direct pe detaliul unei pagini („/” = prima pagină), fără lista paginilor. */
const props = defineProps({
    dateRange: { type: Object, required: true },
    only: { type: Array, default: null },
    page: { type: String, default: null },
})

const show = blockFilter(props)

const loading = ref(false)
const error = ref(null)
const data = ref(null)
const detail = ref(null)
const selectedPage = ref(props.page)

const kpi = computed(() => Object.fromEntries(Object.entries(data.value?.kpis ?? {}).map(([k, v]) => [k, v?.current ?? 0])))
const prev = computed(() => {
    if (!props.dateRange?.compareFrom) { return {} }

    return Object.fromEntries(Object.entries(data.value?.kpis ?? {}).map(([k, v]) => [k, v?.previous ?? 0]))
})

const PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#84cc16', '#f97316', '#14b8a6']

const mode = ref('viewed')
const search = ref('')
const page = ref(1)
const sortState = ref({ column: 'views', dir: 'desc' })
const selected = ref([])
const customPlot = ref(false)
let searchTimer = null

const columns = computed(() => mode.value === 'entrances'
    ? [
        { key: 'page', label: t('Landing page') },
        { key: 'entrances', label: t('Entrances'), share: true },
        { key: 'bounce_rate', label: t('Entrance bounce rate'), format: 'percent' },
        { key: 'key_event_rate', label: t('Key event rate'), format: 'percent' },
        { key: 'purchases', label: t('Orders'), share: true },
        { key: 'revenue', label: t('Revenue'), format: 'currency', share: true },
    ]
    : [
        { key: 'page', label: t('Page') },
        { key: 'views', label: t('Page views'), share: true },
        { key: 'users', label: t('Users'), sortable: false, share: true },
        { key: 'views_per_user', label: t('Views per user'), sortable: false, format: 'decimal' },
        { key: 'avg_engagement', label: t('Avg. engagement time'), sortable: false, format: 'duration' },
        { key: 'scroll_75', label: t('Reach 75%'), format: 'percent' },
        { key: 'clicks', label: t('Clicks'), share: true },
        { key: 'key_events', label: t('Key events'), share: true },
    ])

const plotMetrics = computed(() => [
    { key: 'total', label: t('Total'), color: '#6b7280' },
    ...(data.value?.plot ?? []).map((line, i) => ({ key: line.key, label: line.title || line.page_url, color: PALETTE[i % PALETTE.length] })),
])

function cellValue(row, col) {
    const value = row[col.key]

    if (value === null || value === undefined) { return '—' }
    if (col.format === 'duration') { return durationLabel(value) }
    if (col.format === 'decimal') { return formatValue(value, 'number') }

    return formatValue(value, col.format ?? 'number')
}

function durationLabel(seconds) {
    const total = Math.round(Number(seconds) || 0)
    const m = Math.floor(total / 60)
    const s = total % 60

    return m > 0 ? `${m}m ${String(s).padStart(2, '0')}s` : `${s}s`
}

function share(row, key) {
    const total = Number(data.value?.totals?.[key] ?? 0)

    return total > 0 ? `${formatValue((Number(row[key]) / total) * 100, 'number')}%` : '—'
}

const scrollColumns = computed(() => [
    { key: 'mark', label: t('Scroll mark') },
    { key: 'views', label: t('Views'), align: 'right', format: 'number' },
    { key: 'pct', label: t('Share of views'), align: 'right', format: 'percent' },
])
const clickColumns = computed(() => [
    { key: 'label', label: t('Click type') },
    { key: 'clicks', label: t('Times'), align: 'right', format: 'number' },
])
const bandColumns = computed(() => [
    { key: 'position', label: t('Position'), format: 'number' },
    { key: 'block_id', label: t('Band') },
    { key: 'layout', label: t('Layout') },
    { key: 'views', label: t('Views'), align: 'right', format: 'number' },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
    { key: 'click_rate', label: t('Click rate'), align: 'right', format: 'percent' },
])
const productColumns = computed(() => [
    { key: 'product_name', label: t('Product') },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
])
const conversionColumns = computed(() => [
    { key: 'label', label: t('Metric') },
    { key: 'value', label: t('Value'), align: 'right' },
])

const scrollRows = computed(() => (detail.value?.scroll ?? []).map((row) => ({ ...row, mark: `${row.depth}%` })))
const clickRows = computed(() => (detail.value?.clicks ?? []).map((row) => ({ ...row, label: labelEvent(row.event_name) })))
const conversionRows = computed(() => {
    const c = detail.value?.conversion

    if (!c) { return [] }

    const pct = (v) => (v === null || v === undefined ? '—' : `${v}%`)

    return [
        { label: t('Sessions that viewed the page'), value: c.sessions },
        { label: t('Sessions with add to cart'), value: c.cart_sessions },
        { label: t('Add to cart (all pages)'), value: c.add_to_cart },
        { label: t('Add to cart on this page'), value: c.add_to_cart_on_page },
        { label: t('Orders'), value: c.orders },
        { label: t('Order value'), value: c.revenue },
        { label: t('Cart rate'), value: pct(c.cart_rate) },
        { label: t('Conversion from page'), value: pct(c.conversion_rate) },
    ]
})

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
        if (selectedPage.value) {
            detail.value = await request('pages/detail', { ...rangeParams(), path: selectedPage.value })
        } else {
            data.value = await request('pages', {
                ...rangeParams(),
                mode: mode.value,
                sort: sortState.value.column,
                dir: sortState.value.dir,
                search: search.value || undefined,
                page: page.value,
                plot: customPlot.value ? selected.value : undefined,
            })
            if (!customPlot.value) {
                selected.value = (data.value.plot ?? []).map((line) => line.page_url)
            }
        }
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
    } finally {
        loading.value = false
    }
}

function setMode(value) {
    mode.value = value
    sortState.value = { column: value === 'entrances' ? 'entrances' : 'views', dir: 'desc' }
    customPlot.value = false
    page.value = 1
    load()
}

function sortBy(column) {
    if (column === 'page') { return }

    sortState.value = { column, dir: sortState.value.column === column && sortState.value.dir === 'desc' ? 'asc' : 'desc' }
    page.value = 1
    load()
}

function goTo(target) {
    page.value = target
    load()
}

async function togglePlot(path) {
    const next = selected.value.includes(path) ? selected.value.filter((p) => p !== path) : [...selected.value, path].slice(-10)

    selected.value = next
    customPlot.value = true

    try {
        const plot = await request('pages/plot', { ...rangeParams(), mode: mode.value, paths: next })
        data.value = { ...data.value, ...plot }
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
    }
}

function openDetail(path) {
    selectedPage.value = path
    detail.value = null
    load()
}

function closeDetail() {
    selectedPage.value = null
    detail.value = null
    load()
}

watch(search, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => {
        page.value = 1
        if (!selectedPage.value) { load() }
    }, 300)
})

onBeforeUnmount(() => clearTimeout(searchTimer))

onMounted(load)

watch(() => props.dateRange, load, { deep: true })
</script>
