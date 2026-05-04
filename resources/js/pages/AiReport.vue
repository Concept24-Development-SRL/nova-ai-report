<template>
    <div class="max-w-screen-2xl mx-auto px-6 py-6">
        <!-- Top bar -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
            <Heading>KPI Reports</Heading>
            <DateRangePicker v-model="dateRange" />
        </div>

        <!-- Tab strip -->
        <div class="flex gap-0 border-b border-gray-200 dark:border-gray-700 mb-6 overflow-x-auto">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                class="px-5 py-2.5 text-sm font-medium whitespace-nowrap transition-colors border-b-2 -mb-px focus:outline-none"
                :class="activeTab === tab.key
                    ? 'border-primary-500 text-primary-600 dark:text-primary-400'
                    : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 hover:border-gray-300 dark:hover:border-gray-600'"
                @click="activeTab = tab.key"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- Active tab content -->
        <component
            :is="currentTabComponent"
            :date-range="dateRange"
        />
    </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import dayjs from 'dayjs'
import DateRangePicker from '../components/DateRangePicker.vue'
import OverviewTab from '../components/tabs/OverviewTab.vue'
import SalesTab from '../components/tabs/SalesTab.vue'
import TrafficTab from '../components/tabs/TrafficTab.vue'
import UxTab from '../components/tabs/UxTab.vue'
import ProductsTab from '../components/tabs/ProductsTab.vue'
import FunnelsTab from '../components/tabs/FunnelsTab.vue'
import BiAgentTab from '../components/tabs/BiAgentTab.vue'

// ─── Date range default: last 30 days + prior 30 days ────────────────────────

const today = dayjs()
const from = today.subtract(29, 'day').format('YYYY-MM-DD')
const to = today.format('YYYY-MM-DD')
const compareFrom = today.subtract(59, 'day').format('YYYY-MM-DD')
const compareTo = today.subtract(30, 'day').format('YYYY-MM-DD')

const dateRange = ref({
    from,
    to,
    compareFrom,
    compareTo,
})

// ─── Tabs ─────────────────────────────────────────────────────────────────────

const tabs = [
    { key: 'overview',  label: 'Overview' },
    { key: 'sales',     label: 'Sales' },
    { key: 'traffic',   label: 'Traffic' },
    { key: 'ux',        label: 'UX' },
    { key: 'products',  label: 'Products' },
    { key: 'funnels',   label: 'Funnels' },
    { key: 'ai',        label: 'AI Chat' },
]

const activeTab = ref('overview')

// ─── Tab components ───────────────────────────────────────────────────────────

const tabComponents = {
    overview: OverviewTab,
    sales:    SalesTab,
    traffic:  TrafficTab,
    ux:       UxTab,
    products: ProductsTab,
    funnels:  FunnelsTab,
    ai:       BiAgentTab,
}

const currentTabComponent = computed(() => tabComponents[activeTab.value])
</script>
