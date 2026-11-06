<template>
    <div class="nova-ai-report-wrap">
        <!-- Top header bar (AI Studio style) -->
        <div class="nar-header">
            <div class="nar-header__title">AI REPORT</div>
            <div class="nar-header__right">
                <template v-if="credits !== null">
                    <span class="nar-header__badge" :class="creditsClass">
                        <svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor">
                            <circle cx="5" cy="5" r="4" />
                        </svg>
                        ${{ creditsFormatted }}
                    </span>
                    <span class="nar-header__sep">·</span>
                    <span class="nar-header__info">Credite</span>
                </template>
                <span v-else-if="creditsError" class="nar-header__info text-red-500">credite indisponibile</span>
                <span v-else class="nar-header__info">…</span>

                <button
                    class="nar-header__refresh"
                    :class="{ 'is-spinning': loadingCredits }"
                    title="Reîncarcă credite"
                    @click="fetchCredits(true)"
                >
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="23 4 23 10 17 10" /><polyline points="1 20 1 14 7 14" />
                        <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Tab strip with icons -->
        <div class="nar-tabs">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                class="nar-tab"
                :class="{ 'is-active': activeTab === tab.key }"
                @click="activeTab = tab.key"
            >
                <span class="nar-tab__icon" v-html="tab.icon" />
                <span>{{ t(tab.label) }}</span>
            </button>
        </div>

        <!-- Active tab content -->
        <div style="padding: 15px 0 0">
            <div v-if="showDateRange" class="flex justify-end mb-4">
                <DateRangePicker v-model="dateRange" />
            </div>

            <component
                :is="currentTabComponent"
                :date-range="dateRange"
            />
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import dayjs from 'dayjs'
import { t } from '../utils/i18n.js'
import DateRangePicker from '../components/DateRangePicker.vue'
import OverviewTab from '../components/tabs/OverviewTab.vue'
import SalesTab from '../components/tabs/SalesTab.vue'
import TrafficTab from '../components/tabs/TrafficTab.vue'
import SearchTab from '../components/tabs/SearchTab.vue'
import UxTab from '../components/tabs/UxTab.vue'
import ProductsTab from '../components/tabs/ProductsTab.vue'
import FunnelsTab from '../components/tabs/FunnelsTab.vue'
import BiAgentTab from '../components/tabs/BiAgentTab.vue'

const today = dayjs()
const dateRange = ref({
    from:        today.subtract(29, 'day').format('YYYY-MM-DD'),
    to:          today.format('YYYY-MM-DD'),
    compareFrom: today.subtract(59, 'day').format('YYYY-MM-DD'),
    compareTo:   today.subtract(30, 'day').format('YYYY-MM-DD'),
})

const KPI_TABS = new Set(['overview', 'sales', 'traffic', 'ux', 'products', 'search', 'funnels'])

const allTabs = [
    { key: 'bi-agent',  label: 'BI Agent',  icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>' },
    { key: 'overview',  label: 'Overview',  icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>' },
    { key: 'sales',     label: 'Sales',     icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>' },
    { key: 'traffic',   label: 'Traffic',   icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 17 9 11 13 15 21 7"/><polyline points="14 7 21 7 21 14"/></svg>' },
    { key: 'ux',        label: 'Behavior',        icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>' },
    { key: 'products',  label: 'Products',  icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>' },
    { key: 'search',    label: 'Search analytics',    icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>' },
    { key: 'funnels',   label: 'Funnels',   icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>' },
]

const hasKpiTables = ref(true)
const tabs = computed(() => hasKpiTables.value ? allTabs : allTabs.filter(t => !KPI_TABS.has(t.key)))

const activeTab = ref('bi-agent')

const tabComponents = {
    'bi-agent': BiAgentTab,
    overview: OverviewTab,
    sales: SalesTab,
    traffic: TrafficTab,
    ux: UxTab,
    products: ProductsTab,
    search: SearchTab,
    funnels: FunnelsTab,
}

const currentTabComponent = computed(() => tabComponents[activeTab.value])
const showDateRange = computed(() => activeTab.value !== 'bi-agent')
const activeTabLabel = computed(() => tabs.find(t => t.key === activeTab.value)?.label ?? '')

// ─── OpenRouter credits ──────────────────────────────────────────────────────
const credits = ref(null)
const loadingCredits = ref(false)
const creditsError = ref(false)

const creditsFormatted = computed(() => {
    const n = Number(credits.value)
    return isFinite(n) ? n.toFixed(4) : '–'
})

const creditsClass = computed(() => {
    const n = Number(credits.value)
    if (!isFinite(n)) return 'is-neutral'
    if (n < 0.5) return 'is-danger'
    if (n < 5) return 'is-warning'
    return 'is-success'
})

async function fetchCredits(force = false) {
    loadingCredits.value = true
    creditsError.value = false
    try {
        const url = '/nova-vendor/nova-ai-report/bi-agent/credits' + (force ? '?refresh=1' : '')
        const r = await fetch(url)
        const j = await r.json()
        if (j.success) {
            credits.value = j.credits
        } else {
            creditsError.value = true
        }
    } catch (e) {
        creditsError.value = true
    } finally {
        loadingCredits.value = false
    }
}

async function fetchConfig() {
    try {
        const r = await fetch('/nova-vendor/nova-ai-report/bi-agent/config')
        const j = await r.json()
        if (j.has_kpi_tables === false) hasKpiTables.value = false
    } catch (e) { /* silent */ }
}

onMounted(() => {
    fetchCredits(false)
    fetchConfig()
})
</script>
