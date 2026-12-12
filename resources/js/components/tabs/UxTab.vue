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
                    :label="t('Total Events')"
                    :value="kpi.total_events"
                    :previous="prev.total_events"
                    icon="fas fa-bolt"
                />
                <KpiCard
                    :label="t('Unique Sessions')"
                    :value="kpi.unique_sessions"
                    :previous="prev.unique_sessions"
                    icon="fas fa-users"
                />
                <KpiCard
                    :label="t('Scroll Depth')"
                    :value="kpi.scroll_depth_reached_pct"
                    :previous="prev.scroll_depth_reached_pct"
                    format="percent"
                    icon="fas fa-arrow-down"
                />
                <KpiCard
                    :label="t('Rage Clicks')"
                    :value="kpi.rage_clicks"
                    :previous="prev.rage_clicks"
                    :inverse="true"
                    icon="fas fa-hand-pointer"
                />
                <KpiCard
                    :label="t('Menu Opens')"
                    :value="kpi.menu_opens"
                    :previous="prev.menu_opens"
                    icon="fas fa-bars"
                />
            </div>

            <!-- Events + Sessions trend -->
            <Card v-if="show('trend')" class="nar-panel">
                <p class="nar-card-title mb-4">
                    {{ t('Events & Sessions — Daily Trend') }}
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
            <div v-if="show('breakdowns')" class="nar-grid-2">
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">
                    {{ t('Top Events') }}
                </p>
                    <KpiPartitionChart :data="eventsData" :height="280" />
                </Card>
                <Card class="nar-panel">
                    <p class="nar-card-title mb-4">
                    {{ t('Page Types') }}
                </p>
                    <KpiPartitionChart :data="pageTypesData" :height="280" />
                </Card>
            </div>

            <!-- Behaviour (raw events): hidden when the Kpi module is off -->
            <template v-if="behavior">
                <h3 v-if="!only" class="nar-section-title">{{ t('Page behavior') }}</h3>

                <Card v-if="show('scroll')" class="nar-panel">
                    <p class="nar-card-title mb-1">{{ t('Scrolling by page type') }}</p>
                    <p class="nar-note mb-4">{{ t('Share of page views whose visitor scrolled to at least 50%, 75% and 100% of the page.') }}</p>
                    <DataTable :columns="scrollColumns" :rows="behavior.scroll" :empty="t('No data in this period.')">
                        <template #cell-page_type="{ value }">{{ labelPageType(value) }}</template>
                    </DataTable>
                </Card>

                <Card v-if="show('rage')" class="nar-panel">
                    <p class="nar-card-title mb-1">{{ t('Repeated clicks') }}</p>
                    <p class="nar-note mb-4">{{ t('Elements clicked many times in a row, a sign the visitor expected something to happen.') }}</p>
                    <DataTable :columns="rageColumns" :rows="behavior.rage" :empty="t('No repeated clicks in this period.')">
                        <template #cell-page_type="{ value }">{{ labelPageType(value) }}</template>
                    </DataTable>
                </Card>

                <!-- Șase coloane: pe toată lățimea, una sub alta (pe jumătate de lățime ultima coloană ieșea din card). -->
                <div v-if="show('bands')" class="space-y-6">
                    <Card v-for="list in bandLists" :key="list.title" class="nar-panel">
                        <p class="nar-card-title" :class="list.note ? 'mb-1' : 'mb-4'">{{ list.title }}</p>
                        <p v-if="list.note" class="nar-note mb-4">{{ list.note }}</p>
                        <DataTable :columns="bandColumns" :rows="list.rows" :empty="t('No band views in this period.')">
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
                </div>

                <div v-if="show('filters')" class="nar-grid-2">
                    <Card class="nar-panel">
                        <p class="nar-card-title mb-4">{{ t('Filters used') }}</p>
                        <DataTable :columns="filterColumns" :rows="behavior.filters" :empty="t('No filters used in this period.')">
                            <template #cell-filter="{ row }">
                                <div v-if="row.attribute" class="nar-stack">
                                    <a :href="novaUrl(`/resources/attributes/${row.attribute.id}`)" class="nar-product-link">{{ row.attribute.name }}</a>
                                    <span class="nar-stack__sub nar-text-muted">#{{ row.attribute.id }}</span>
                                </div>
                                <span v-else>{{ filterLabels[row.filter] || row.filter }}</span>
                            </template>
                        </DataTable>
                    </Card>
                    <Card class="nar-panel">
                        <p class="nar-card-title mb-1">{{ t('Pagination depth') }}</p>
                        <p class="nar-note mb-4">{{ t('Furthest listing page reached per session.') }}</p>
                        <DataTable :columns="paginationColumns" :rows="behavior.pagination" :empty="t('No pagination in this period.')" />
                    </Card>
                </div>

                <section v-if="behavior.menu && show('menu')">
                    <SectionHeading
                        :title="t('Navigation from the menu')"
                        :note="t('Clicks on the links of the main menu (desktop bar, mega menu and mobile menu). Visits that used the menu = visits with at least one click on a menu link, out of all visits.')"
                    />
                    <Card class="nar-panel">
                        <div class="nar-tile-grid">
                            <KpiCard tile :label="t('Menu clicks')" :value="behavior.menu.clicks" format="number" icon="fas fa-bars" />
                            <KpiCard tile :label="t('Visits that used the menu')" :value="behavior.menu.visits_with_menu" format="number" icon="fas fa-users" />
                            <KpiCard tile :label="t('Share of visits using the menu')" :value="behavior.menu.usage_rate" format="percent" icon="fas fa-percent" />
                        </div>
                    </Card>
                    <Card class="nar-panel">
                        <SectionHeading level="group" :title="t('Most used menu links')" />
                        <DataTable :columns="menuColumns" :rows="behavior.menu.top_links" :empty="t('No menu clicks in this period.')" />
                    </Card>
                    <Card class="nar-panel">
                        <SectionHeading level="group" :title="t('Desktop and mobile menu')" />
                        <DataTable :columns="menuDeviceColumns" :rows="behavior.menu.by_device" :empty="t('No menu clicks in this period.')">
                            <template #cell-menu="{ value }">{{ value === 'mobile' ? t('Mobile menu') : t('Desktop menu') }}</template>
                        </DataTable>
                    </Card>
                </section>
            </template>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import { t } from '../../utils/i18n.js'
import KpiTrendChart from '../KpiTrendChart.vue'
import KpiPartitionChart from '../KpiPartitionChart.vue'
import DataTable from '../DataTable.vue'
import { labelEvent, labelPageType } from '../../utils/labels'
import { blockFilter, cachedGet } from '../../utils/blocks.js'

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
const behavior = computed(() => data.value?.behavior ?? null)

const scrollColumns = computed(() => [
    { key: 'page_type', label: t('Page type') },
    { key: 'page_views', label: t('Page views'), align: 'right', format: 'number' },
    { key: 'reach_50', label: t('Reach 50%'), align: 'right', format: 'percent' },
    { key: 'reach_75', label: t('Reach 75%'), align: 'right', format: 'percent' },
    { key: 'reach_100', label: t('Reach 100%'), align: 'right', format: 'percent' },
])
const rageColumns = computed(() => [
    { key: 'element', label: t('Element') },
    { key: 'page_type', label: t('Page type') },
    { key: 'page_url', label: t('Page') },
    { key: 'clicks', label: t('Times'), align: 'right', format: 'number' },
])
const bandColumns = computed(() => [
    { key: 'block_id', label: t('Band') },
    { key: 'layout', label: t('Layout') },
    { key: 'page_url', label: t('Page') },
    { key: 'views', label: t('Views'), align: 'right', format: 'number' },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
    { key: 'click_rate', label: t('Click rate'), align: 'right', format: 'percent' },
])
const filterColumns = computed(() => [
    { key: 'filter', label: t('Filter') },
    { key: 'uses', label: t('Times'), align: 'right', format: 'number' },
    { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
])
const paginationColumns = computed(() => [
    { key: 'page', label: t('Page reached'), format: 'number' },
    { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
])

const menuColumns = computed(() => [
    { key: 'label', label: t('Menu link') },
    { key: 'path', label: t('Link address') },
    { key: 'level', label: t('Menu level'), align: 'right', format: 'number' },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
    { key: 'visits', label: t('Visits'), align: 'right', format: 'number' },
])
const menuDeviceColumns = computed(() => [
    { key: 'menu', label: t('Menu type') },
    { key: 'clicks', label: t('Clicks'), align: 'right', format: 'number' },
    { key: 'visits', label: t('Visits'), align: 'right', format: 'number' },
])

function novaUrl(path) {
    return typeof Nova !== 'undefined' && typeof Nova.url === 'function' ? Nova.url(path) : `/nova${path}`
}

const bandLists = computed(() => [
    { title: t('Most viewed content bands'), rows: behavior.value?.bands_top },
    { title: t('Seen but ignored bands'), note: t('Many views, low click rate (at least 5 views, under 2% clicks).'), rows: behavior.value?.bands_ignored },
])

/** Filtrele care nu sunt atribute (cheile din TracksKpiListing). */
const filterLabels = computed(() => ({ brand: t('Brand'), price: t('Price'), in_stock: t('In stock'), in_promo: t('On sale'), is_new: t('New products') }))

/** Top 10 events by occurrence count */
const eventsData = computed(() => {
    const breakdown = data.value?.breakdown_events ?? []
    return breakdown
        .slice(0, 10)
        .map((item) => ({ label: labelEvent(item.event_name ?? item.event ?? item.label), value: item.occurrences ?? item.value ?? 0 }))
})

/** Page type distribution */
const pageTypesData = computed(() => {
    const breakdown = data.value?.breakdown_page_types ?? []
    return breakdown
        .slice(0, 10)
        .map((item) => ({ label: labelPageType(item.page_type ?? item.label), value: item.occurrences ?? item.value ?? 0 }))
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
        const response = await cachedGet('/nova-vendor/nova-ai-report/ux', { params })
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
