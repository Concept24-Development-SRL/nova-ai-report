import axios from 'axios'
<template>
    <div class="space-y-6">
        <!-- Loading -->
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <!-- Error -->
        <div v-else-if="error" class="rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 px-4 py-3 nar-text-bad text-sm">
            {{ error }}
        </div>

        <!-- Data -->
        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>
            <!-- KPI Cards Grid -->
            <div class="nar-kpi-grid">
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

            <!-- Product tables (tab switcher) -->
            <Card class="p-5">
                <!-- Tab buttons -->
                <div class="flex flex-wrap gap-2 mb-5 border-b border-gray-200 dark:border-gray-700 pb-3">
                    <button
                        v-for="tab in productTabs"
                        :key="tab.key"
                        type="button"
                        class="px-3 py-1.5 rounded-md text-xs font-semibold transition-colors focus:outline-none"
                        :class="activeProductTab === tab.key
                            ? 'bg-primary-500 text-white'
                            : 'nar-ptab'"
                        @click="activeProductTab = tab.key"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Table -->
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                                <th class="text-left px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide w-16">
                                    {{ t('ID') }}
                                </th>
                                <th class="text-left px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                                    {{ t('Product Name') }}
                                </th>
                                <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                                    {{ t('Views') }}
                                </th>
                                <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                                    {{ t('ATC') }}
                                </th>
                                <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                                    {{ t('Purchases') }}
                                </th>
                                <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                                    {{ t('Conversion') }}
                                </th>
                                <th class="text-right px-4 py-2.5 font-semibold nar-text-strong text-xs uppercase tracking-wide">
                                    {{ t('Revenue') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(product, index) in activeProductRows"
                                :key="product.product_id ?? index"
                                class="border-b border-gray-100 dark:border-gray-700/60 last:border-0 hover:bg-gray-50 dark:hover:bg-gray-800/60 transition-colors"
                            >
                                <td class="px-4 py-2.5 nar-text-muted tabular-nums text-xs">
                                    {{ product.product_id ?? '—' }}
                                </td>
                                <td class="px-4 py-2.5 font-medium max-w-xs truncate nar-text-strong">
                                    <a
                                        v-if="product.product_id"
                                        :href="productUrl(product.product_id)"
                                        class="nar-product-link"
                                    >{{ product.product_name ?? `#${product.product_id}` }}</a>
                                    <template v-else>—</template>
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">
                                    {{ formatNumber(product.views) }}
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">
                                    {{ formatNumber(product.add_to_carts) }}
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">
                                    {{ formatNumber(product.purchases) }}
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong">
                                    {{ conversion(product) }}
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums nar-text-strong font-semibold">
                                    {{ formatCurrency(product.revenue) }}
                                </td>
                            </tr>

                            <tr v-if="!activeProductRows.length">
                                <td colspan="7" class="px-4 py-6 text-center nar-text-muted text-sm italic">
                                    {{ t('No data available') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import { t } from '../../utils/i18n.js'
import { formatValue } from '../../utils/format.js'

const props = defineProps({
    dateRange: {
        type: Object,
        required: true,
    },
})

// ─── State ────────────────────────────────────────────────────────────────────

const loading        = ref(false)
const error          = ref(null)
const data           = ref(null)
const activeProductTab = ref('top_viewed')

// ─── Product tab definitions ──────────────────────────────────────────────────

const productTabs = [
    { key: 'top_viewed',     label: t('Top Viewed') },
    { key: 'top_revenue',    label: t('Top Revenue') },
    { key: 'top_wishlisted', label: t('Top Wishlisted') },
    { key: 'low_performers', label: t('Low Performers') },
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

const activeProductRows = computed(() => {
    return data.value?.[activeProductTab.value] ?? []
})

// ─── Formatting helpers ───────────────────────────────────────────────────────

function formatNumber(value) {
    return formatValue(value, 'number')
}

function formatCurrency(value) {
    return formatValue(value, 'currency')
}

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
        const client = typeof Nova !== 'undefined'
            ? Nova.request()
            : axios

        const response = await client.get('/nova-vendor/nova-ai-report/products', { params })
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
