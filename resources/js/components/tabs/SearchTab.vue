<template>
    <div class="space-y-6">
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <div v-else-if="error" class="nar-k-error">
            {{ error }}
        </div>

        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>

            <div v-if="show('kpis')" class="nar-kpi-grid">
                <KpiCard :label="t('Searches')" :value="kpi.searches" :previous="prev.searches" icon="fas fa-search" />
                <KpiCard :label="t('Sessions with search')" :value="kpi.sessions" :previous="prev.sessions" icon="fas fa-users" />
                <KpiCard :label="t('Zero-result rate')" :value="kpi.no_results_rate" :previous="prev.no_results_rate" :inverse="true" format="percent" icon="fas fa-ban" />
                <KpiCard :label="t('Result click rate')" :value="kpi.click_rate" :previous="prev.click_rate" format="percent" icon="fas fa-hand-pointer" />
            </div>

            <Card v-if="show('trend')" class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Searches — Daily Trend') }}</p>
                <KpiTrendChart
                    v-if="series.length"
                    :series="series"
                    :metrics="[
                        { key: 'searches', label: t('Searches'), color: '#8b5cf6' },
                        { key: 'no_results', label: t('Searches with no results'), color: '#ef4444' },
                    ]"
                    type="area"
                    :height="260"
                />
                <p v-else class="nar-text-muted py-6 text-center text-xs">{{ t('No searches in this period.') }}</p>
            </Card>

            <Card v-if="show('terms')" class="nar-panel">
                <p class="nar-card-title mb-4">{{ t('Top terms') }}</p>
                <DataTable :columns="topColumns" :rows="data?.top_terms ?? []" :empty="t('No searches in this period.')" />
            </Card>

            <Card v-if="show('zero')" class="nar-panel">
                <p class="nar-card-title mb-1">{{ t('Searches with no results') }}</p>
                <p class="nar-note mb-4">{{ t('Terms customers looked for and found nothing: candidates for new products, synonyms or redirects.') }}</p>
                <DataTable :columns="zeroColumns" :rows="data?.zero_results ?? []" :empty="t('No searches without results in this period.')">
                    <template #cell-last_at="{ value }">{{ shortDate(value) }}</template>
                </DataTable>
            </Card>

            <section v-if="reform && show('reform')">
                <SectionHeading
                    :title="t('Reworded searches')"
                    :note="t('A search followed within 5 minutes, in the same visit, by a different term: the visitor did not find what they wanted at first. Continuing to type the same word does not count. A click on a result after the new search means the rewording worked.')"
                />
                <Card class="nar-panel">
                    <div class="nar-tile-grid">
                        <KpiCard tile :label="t('Visits with search')" :value="reform.visits_with_search" format="number" icon="fas fa-search" />
                        <KpiCard tile :label="t('Visits that reworded')" :value="reform.visits_reformulated" format="number" icon="fas fa-pen" />
                        <KpiCard tile :label="t('Rewording rate')" :value="reform.rate" :previous="props.dateRange?.compareFrom ? reform.previous_rate : undefined" :inverse="true" format="percent" icon="fas fa-percent" />
                        <KpiCard tile :label="t('Rewordings that led to a click')" :value="reform.clicked_rate" format="percent" icon="fas fa-hand-pointer" />
                    </div>
                </Card>
                <Card class="nar-panel">
                    <SectionHeading level="group" :title="t('Most frequent rewordings')" :note="t('First term, then the term searched next.')" />
                    <DataTable :columns="reformColumns" :rows="reform.top_pairs" :empty="t('No reworded searches in this period.')">
                        <template #cell-pair="{ row }">{{ row.term }} → {{ row.next_term }}</template>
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
import KpiTrendChart from '../KpiTrendChart.vue'
import DataTable from '../DataTable.vue'
import { t } from '../../utils/i18n.js'
import { blockFilter, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: { type: Object, required: true },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

const loading = ref(false)
const error = ref(null)
const data = ref(null)

const unwrap = (key) => Object.fromEntries(Object.entries(data.value?.kpis ?? {}).map(([k, v]) => [k, v?.[key] ?? 0]))
const kpi = computed(() => unwrap('current'))
const prev = computed(() => (props.dateRange?.compareFrom ? unwrap('previous') : {}))
const series = computed(() => data.value?.series ?? [])

const topColumns = computed(() => [
    { key: 'term', label: t('Term') },
    { key: 'searches', label: t('Searches'), align: 'right', format: 'number' },
    { key: 'sessions', label: t('Sessions'), align: 'right', format: 'number' },
    { key: 'clicks', label: t('Result clicks (same session)'), align: 'right', format: 'number' },
    { key: 'click_rate', label: t('Click rate'), align: 'right', format: 'percent' },
    { key: 'avg_results', label: t('Avg. results'), align: 'right', format: 'number' },
])

const reform = computed(() => data.value?.reformulations ?? null)
const reformColumns = computed(() => [
    { key: 'pair', label: t('Term → next term') },
    { key: 'count', label: t('Times'), align: 'right', format: 'number' },
    { key: 'clicked', label: t('Led to a click'), align: 'right', format: 'number' },
])

const zeroColumns = computed(() => [
    { key: 'term', label: t('Term') },
    { key: 'count', label: t('Times'), align: 'right', format: 'number' },
    { key: 'last_at', label: t('Last time'), align: 'right' },
])

function shortDate(value) {
    return value ? String(value).slice(0, 16).replace('T', ' ') : '—'
}

async function fetchData() {
    if (!props.dateRange?.from) { return }

    loading.value = true
    error.value = null

    const params = {
        date_from: props.dateRange.from,
        date_to: props.dateRange.to,
        compare_from: props.dateRange.compareFrom,
        compare_to: props.dateRange.compareTo,
    }

    try {
        const response = await cachedGet('/nova-vendor/nova-ai-report/search', { params })
        data.value = response.data ?? {}
    } catch (e) {
        error.value = e?.response?.data?.message ?? e.message ?? t('Unknown error')
        data.value = null
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
