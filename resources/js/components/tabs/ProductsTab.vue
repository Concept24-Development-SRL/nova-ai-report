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
                    :label="t('Product Views')"
                    :value="kpi.total_views"
                    :previous="prev.total_views"
                    icon="fas fa-eye"
                />
                <KpiCard
                    :label="t('Add to Cart')"
                    :value="kpi.total_add_to_carts"
                    :previous="prev.total_add_to_carts"
                    icon="fas fa-cart-plus"
                />
                <KpiCard
                    :label="t('Purchases')"
                    :value="kpi.total_purchases"
                    :previous="prev.total_purchases"
                    icon="fas fa-bag-shopping"
                />
                <KpiCard
                    :label="t('Revenue')"
                    :value="kpi.total_revenue"
                    :previous="prev.total_revenue"
                    format="currency"
                    icon="fas fa-coins"
                />
                <KpiCard
                    :label="t('Avg. Conversion Rate')"
                    :value="kpi.avg_conversion_rate"
                    :previous="prev.avg_conversion_rate"
                    format="percent"
                    icon="fas fa-percent"
                />
            </div>

            <!-- Rata de click în liste: „afișat” = cardul a fost cel puțin pe jumătate vizibil o secundă -->
            <section v-if="listPerf && listPerf.available && show('list')">
                <SectionHeading
                    :title="t('Click rate in lists')"
                    :note="t('A product counts as seen when at least half of its card was on screen for one second, in a category, in search results or in a content band. Click rate = clicks on the product out of the times it was seen. Position = place in the list (1 = first).')"
                />
                <p v-if="isActive" class="nar-note nar-segment-note">{{ t('Segments apply only to this block; the rest of the tab shows all visitors.') }}</p>

                <Card class="nar-panel">
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Products seen in lists')" :value="listKpi.impressions" :previous="listPrev.impressions" format="number" icon="fas fa-eye" />
                        <KpiCard tile :label="t('Clicks from lists')" :value="listKpi.clicks" :previous="listPrev.clicks" format="number" icon="fas fa-hand-pointer" />
                        <KpiCard tile :label="t('Click rate')" :value="listKpi.click_rate" :previous="listPrev.click_rate" format="percent" icon="fas fa-percent" />
                    </div>
                </Card>

                <Card class="nar-panel">
                    <SectionHeading level="group" :title="t('By type of list')" :note="t('Where the products were seen and where they were clicked.')" />
                    <DataTable :columns="listTypeColumns" :rows="listPerf.by_list ?? []" :empty="t('No products seen in lists in this period.')">
                        <template #cell-list="{ value }">{{ listLabel(value) }}</template>
                    </DataTable>
                </Card>

                <Card class="nar-panel">
                    <SectionHeading level="group" :title="t('Seen a lot, clicked little')" :note="t('Products seen at least 10 times in lists with a click rate under 2%: candidates for a better photo, title or price.')" />
                    <DataTable :columns="listColumns" :rows="listPerf.ignored ?? []" :empty="t('No products seen in lists in this period.')">
                        <template #cell-product_name="{ row }"><a :href="productUrl(row.product_id)" class="nar-product-link">{{ row.product_name ?? `#${row.product_id}` }}</a></template>
                    </DataTable>
                </Card>

                <Card class="nar-panel">
                    <SectionHeading level="group" :title="t('Most seen in lists')" />
                    <DataTable :columns="listColumns" :rows="listPerf.products ?? []" :empty="t('No products seen in lists in this period.')">
                        <template #cell-product_name="{ row }"><a :href="productUrl(row.product_id)" class="nar-product-link">{{ row.product_name ?? `#${row.product_id}` }}</a></template>
                    </DataTable>
                </Card>
            </section>

            <!-- Clasamentele de produse: același DataTable ca tabelele de mai sus -->
            <section v-if="show('ranking')">
                <SectionHeading
                    :title="t('Product rankings')"
                    :note="t('Favorites = additions in the selected period. Stock alerts = customers waiting now for the product to be back in stock. Stock = units in stock now, all variants. The export lists every product with activity in the period, with stock or with stock alerts.')"
                />

                <Card class="nar-panel">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div v-if="!only" class="nar-subtabs" style="margin: 0">
                            <button
                                v-for="tab in productTabs"
                                :key="tab.key"
                                type="button"
                                class="nar-subtab"
                                :class="{ 'is-active': activeProductTab === tab.key }"
                                @click="activeProductTab = tab.key"
                            >{{ tab.label }}</button>
                        </div>
                        <button type="button" class="nar-btn" :disabled="exporting" @click="exportCsv">
                            {{ exporting ? t('Loading...') : t('Export CSV') }}
                        </button>
                    </div>

                    <DataTable :columns="productColumns" :rows="activeProductRows" :empty="t('No data available')">
                        <template #cell-product_name="{ row }"><a :href="productUrl(row.product_id)" class="nar-product-link">{{ row.product_name ?? `#${row.product_id}` }}</a></template>
                        <template #cell-conversion="{ row }">{{ conversion(row) }}</template>
                    </DataTable>
                </Card>
            </section>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import DataTable from '../DataTable.vue'
import { isActive } from '../../utils/segment.js'
import { t } from '../../utils/i18n.js'
import { formatValue } from '../../utils/format.js'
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

const loading        = ref(false)
const error          = ref(null)
const data           = ref(null)
/** În Roluri, clasamentul e fixat de rând („ranking:awaited”) și butoanele clasamentelor nu apar. */
const activeProductTab = ref(blockValues(props, 'ranking')[0] ?? 'top_viewed')
const exporting      = ref(false)

// ─── Product tab definitions ──────────────────────────────────────────────────

const productTabs = [
    { key: 'top_viewed',     label: t('Top Viewed') },
    { key: 'top_revenue',    label: t('Top Revenue') },
    { key: 'top_wishlisted', label: t('Top Wishlisted') },
    { key: 'low_performers', label: t('Low Performers') },
    { key: 'awaited',        label: t('Most awaited in stock') },
]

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

const listPerf = computed(() => data.value?.list_performance ?? null)
const unwrapList = (key) => Object.fromEntries(Object.entries(listPerf.value?.kpis ?? {}).map(([k, v]) => [k, v?.[key] ?? 0]))
const listKpi = computed(() => unwrapList('current'))
const listPrev = computed(() => (props.dateRange?.compareFrom ? unwrapList('previous') : {}))

const listColumns = computed(() => [
    { key: 'product_name', label: t('Product Name') },
    { key: 'impressions', label: t('Times seen'), align: 'right', format: 'number' },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
    { key: 'click_rate', label: t('Click rate'), align: 'right', format: 'percent' },
    { key: 'avg_position', label: t('Avg. position'), align: 'right', format: 'number' },
])
const productColumns = computed(() => [
    { key: 'product_name', label: t('Product Name') },
    { key: 'views', label: t('Views'), align: 'right', format: 'number' },
    { key: 'add_to_carts', label: t('ATC'), align: 'right', format: 'number' },
    { key: 'add_to_wishlist', label: t('Favorites'), align: 'right', format: 'number' },
    { key: 'purchases', label: t('Purchases'), align: 'right', format: 'number' },
    { key: 'conversion', label: t('Conversion'), align: 'right' },
    { key: 'revenue', label: t('Revenue'), align: 'right', format: 'currency' },
    { key: 'stock_alerts', label: t('Stock alerts'), align: 'right', format: 'number' },
    { key: 'stock', label: t('Stock'), align: 'right', format: 'number' },
])
const listTypeColumns = computed(() => [
    { key: 'list', label: t('Type of list') },
    { key: 'impressions', label: t('Products seen'), align: 'right', format: 'number' },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
    { key: 'click_rate', label: t('Click rate'), align: 'right', format: 'percent' },
])

function listLabel(list) {
    return { category: t('Category'), search: t('Search results'), band: t('Content bands') }[list] ?? list
}

const activeProductRows = computed(() => {
    return data.value?.[activeProductTab.value] ?? []
})

// ─── Formatting helpers ───────────────────────────────────────────────────────

/** Purchases / views, shown only when the product has views. */
function conversion(product) {
    const views = Number(product.views ?? 0)

    return views > 0 ? formatValue((Number(product.purchases ?? 0) / views) * 100, 'percent') : '—'
}

/** Nova resource page of the product (uriKey `products`). */
function productUrl(id) {
    const path = `/resources/products/${id}`

    return typeof Nova !== 'undefined' && typeof Nova.url === 'function' ? Nova.url(path) : `/nova${path}`
}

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
        const response = await cachedGet('/nova-vendor/nova-ai-report/products', { params })
        data.value = response.data ?? {}
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
        data.value  = null
    } finally {
        loading.value = false
    }
}

/** CSV cu toate produsele din perioada aleasă (vânzări, favorite, stoc, alerte), ca exportul intereselor. */
async function exportCsv() {
    exporting.value = true
    try {
        const r = await Nova.request().get('/nova-vendor/nova-ai-report/products/export', {
            params: { date_from: props.dateRange.from, date_to: props.dateRange.to }, responseType: 'blob',
        })
        const url = URL.createObjectURL(r.data)
        const a = document.createElement('a')
        a.href = url
        a.download = `produse-${props.dateRange.from}-${props.dateRange.to}.csv`
        document.body.appendChild(a)
        a.click()
        a.remove()
        URL.revokeObjectURL(url)
    } catch (e) { /* ignorat: butonul rămâne disponibil */ }
    exporting.value = false
}

// ─── Lifecycle ────────────────────────────────────────────────────────────────

onMounted(fetchData)

watch(() => props.dateRange, fetchData, { deep: true })
</script>
