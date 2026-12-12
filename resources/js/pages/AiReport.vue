<template>
    <div class="nova-ai-report-wrap">
        <!-- Top header bar (AI Studio style) -->
        <div class="nar-header">
            <div class="nar-header__title">{{ __('AI Report') }}</div>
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

        <!-- Cele trei vederi: Analytics (filele pe surse de date), Roluri (aceleași cifre pe rolurile echipei), Chat BI -->
        <div class="nar-sections" role="tablist">
            <button
                v-for="item in sections"
                :key="item.key"
                type="button"
                role="tab"
                class="nar-section"
                :class="{ 'is-active': section === item.key }"
                :aria-selected="section === item.key"
                @click="openSection(item.key)"
            >{{ item.label }}</button>
        </div>

        <!-- Filele Analytics -->
        <div v-if="section === 'analytics'" class="nar-tabs">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                class="nar-tab"
                :class="{ 'is-active': activeTab === tab.key }"
                @click="openTab(tab.key)"
            >
                <span class="nar-tab__icon" v-html="tab.icon" />
                <span>{{ t(tab.label) }}</span>
            </button>
        </div>

        <!-- Rolurile, ca filele Analytics -->
        <div v-if="section === 'roles'" class="nar-tabs">
            <button
                v-for="item in ROLES"
                :key="item.key"
                class="nar-tab"
                :class="{ 'is-active': roleKey === item.key }"
                @click="openRole(item.key)"
            >{{ item.name }}</button>
        </div>

        <!-- Active tab content -->
        <div style="padding: 15px 0 0">
            <KpiTabFrame
                v-if="section === 'roles'"
                :eyebrow="`${currentRole.number} · ${currentRole.eyebrow}`"
                :title="currentRole.headline"
                :subtitle="currentRole.subline"
            >
                <template #filters>
                    <DateRangePicker v-model="dateRange" />
                </template>

                <RolesTab
                    :date-range="effectiveRange"
                    :role-key="roleKey"
                    @open-role="openRole"
                    @open-prompt="openPrompt"
                />
            </KpiTabFrame>

            <BiAgentTab v-else-if="section === 'chat'" :date-range="effectiveRange" :initial-sub-tab="chatSubTab" />

            <KpiTabFrame
                v-else-if="frameMeta"
                :eyebrow="frameMeta.eyebrow"
                :title="frameMeta.title"
                :subtitle="frameMeta.subtitle"
            >
                <template v-if="showDateRange || showSegments" #filters>
                    <DateRangePicker v-if="showDateRange" v-model="dateRange" />
                    <SegmentBar v-if="showSegments" :date-range="dateRange" />
                </template>

                <component :is="currentTabComponent" :date-range="effectiveRange" />
            </KpiTabFrame>

            <!-- Fila Interese nu are cadru: selectorul de perioadă intră în antetul sferei (slotul `period`). -->
            <component v-else :is="currentTabComponent" :date-range="effectiveRange">
                <template #period><DateRangePicker v-model="dateRange" :compare="false" /></template>
            </component>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import dayjs from 'dayjs'
import { t } from '../utils/i18n.js'
import DateRangePicker from '../components/DateRangePicker.vue'
import SegmentBar from '../components/SegmentBar.vue'
import KpiTabFrame from '../components/KpiTabFrame.vue'
import { scope, segment, segmentKey, installSegmentInterceptor, removeSegmentInterceptor } from '../utils/segment.js'
import OverviewTab from '../components/tabs/OverviewTab.vue'
import SalesTab from '../components/tabs/SalesTab.vue'
import TrafficTab from '../components/tabs/TrafficTab.vue'
import AcquisitionTab from '../components/tabs/AcquisitionTab.vue'
import SearchTab from '../components/tabs/SearchTab.vue'
import UxTab from '../components/tabs/UxTab.vue'
import ProductsTab from '../components/tabs/ProductsTab.vue'
import RealtimeTab from '../components/tabs/RealtimeTab.vue'
import PagesTab from '../components/tabs/PagesTab.vue'
import EventsTab from '../components/tabs/EventsTab.vue'
import FunnelsTab from '../components/tabs/FunnelsTab.vue'
import RetentionTab from '../components/tabs/RetentionTab.vue'
import InterestsTab from '../components/tabs/InterestsTab.vue'
import RecommendationsTab from '../components/tabs/RecommendationsTab.vue'
import BiAgentTab from '../components/tabs/BiAgentTab.vue'
import RolesTab from '../components/tabs/RolesTab.vue'
import { ROLES, roleByKey } from '../utils/roles.js'
import { pendingPrompt } from '../utils/chatBridge.js'

const today = dayjs()
const dateRange = ref({
    from:        today.subtract(29, 'day').format('YYYY-MM-DD'),
    to:          today.format('YYYY-MM-DD'),
    compareFrom: today.subtract(59, 'day').format('YYYY-MM-DD'),
    compareTo:   today.subtract(30, 'day').format('YYYY-MM-DD'),
})

const KPI_TABS = new Set(['overview', 'realtime', 'sales', 'traffic', 'acquisition', 'pages', 'ux', 'events', 'products', 'search', 'funnels', 'interests', 'recommendations'])

const allTabs = [
    { key: 'overview',  label: 'Overview',  icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>' },
    { key: 'realtime', label: 'Realtime', icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>' },
    { key: 'sales',     label: 'Sales',     icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>' },
    { key: 'traffic',   label: 'Traffic',   icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 17 9 11 13 15 21 7"/><polyline points="14 7 21 7 21 14"/></svg>' },
    { key: 'acquisition', label: 'Acquisition', icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>' },
    { key: 'pages',     label: 'Pages',    icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>' },
    { key: 'ux',        label: 'Behavior',        icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>' },
    { key: 'events',    label: 'Events',    icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>' },
    { key: 'products',  label: 'Products',  icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>' },
    { key: 'search',    label: 'Search analytics',    icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>' },
    { key: 'interests', label: 'Interese', icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>' },
    { key: 'recommendations', label: 'Recomandări', icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>' },
    { key: 'retention', label: 'Retention', icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>' },
    { key: 'funnels',   label: 'Funnels',   icon: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>' },
]

const hasKpiTables = ref(true)
const tabs = computed(() => hasKpiTables.value ? allTabs : allTabs.filter(t => !KPI_TABS.has(t.key)))

/*
 * Trei vederi; fără tabelele KPI rămâne doar Chat BI. Linkurile vechi `?tab=<fila>` (alerte, cardul „Sfera interesului”,
 * Atlas) deschid fila din Analytics; `?tab=bi-agent` și `?tab=prompts` deschid Chat BI; `?tab=roles&role=<cod>` un rol.
 */
const sections = computed(() => [
    ...(hasKpiTables.value ? [{ key: 'analytics', label: 'Analytics' }, { key: 'roles', label: 'Roluri' }] : []),
    { key: 'chat', label: t('Chat BI') },
])

const query = new URLSearchParams(window.location.search)
const initialTab = query.get('tab')
const section = ref(initialTab === 'roles' ? 'roles' : ['bi-agent', 'prompts'].includes(initialTab) ? 'chat' : 'analytics')
const activeTab = ref(allTabs.some(t => t.key === initialTab) ? initialTab : 'overview')
const roleKey = ref(roleByKey(query.get('role')) ? query.get('role') : ROLES[0].key)
const chatSubTab = ref(initialTab === 'prompts' ? 'prompts' : 'chat')
const currentRole = computed(() => roleByKey(roleKey.value))

/** Adresa urmărește vederea, ca un link copiat sau „Înapoi” să deschidă același loc. */
function syncUrl() {
    const params = new URLSearchParams(window.location.search)
    params.set('tab', section.value === 'analytics' ? activeTab.value : section.value === 'roles' ? 'roles' : 'bi-agent')
    section.value === 'roles' ? params.set('role', roleKey.value) : params.delete('role')
    window.history.replaceState(window.history.state, '', `${window.location.pathname}?${params}`)
}

function openSection(key) {
    section.value = key
    if (key === 'chat') { chatSubTab.value = 'chat' }
    syncUrl()
}

function openTab(key) {
    section.value = 'analytics'
    activeTab.value = key
    syncUrl()
}

function openRole(key) {
    section.value = 'roles'
    roleKey.value = key
    syncUrl()
    window.scrollTo({ top: 0 })
}

/** Un raport din pagina rolului: Chat BI se deschide cu întrebarea completată, netrimisă. */
function openPrompt(content) {
    pendingPrompt.value = content
    chatSubTab.value = 'chat'
    openSection('chat')
}

const tabComponents = {
    overview: OverviewTab,
    realtime: RealtimeTab,
    pages: PagesTab,
    sales: SalesTab,
    traffic: TrafficTab,
    acquisition: AcquisitionTab,
    ux: UxTab,
    events: EventsTab,
    products: ProductsTab,
    search: SearchTab,
    retention: RetentionTab,
    funnels: FunnelsTab,
    interests: InterestsTab,
    recommendations: RecommendationsTab,
}


/** Antetul fiecărui tab KPI (Interese își are propriul antet): eticheta din eyebrow, titlul și ce întreabă tab-ul. */
const FRAME_META = {
    overview: { eyebrow: 'Prezentare', title: 'Prezentare generală', subtitle: 'Cum merge magazinul acum: vânzări, trafic, conversie și canalele prin care vin comenzile.' },
    realtime: { eyebrow: 'Timp real', title: 'Ce se întâmplă acum', subtitle: 'Cine este pe site în acest moment, ce pagini vede și ce a făcut în ultimele minute.' },
    sales: { eyebrow: 'Vânzări', title: 'Vânzări', subtitle: 'Cât s-a vândut, din câte comenzi și la ce valoare medie, față de perioada anterioară.' },
    traffic: { eyebrow: 'Trafic', title: 'Trafic', subtitle: 'Câți vizitatori vin pe site, de pe ce dispozitive și cât de bine rămân.' },
    acquisition: { eyebrow: 'Achiziție', title: 'De unde vin clienții', subtitle: 'Ce surse și campanii aduc vizitatori și comenzi, și care merită mai mult efort.' },
    pages: { eyebrow: 'Pagini', title: 'Paginile site-ului', subtitle: 'Ce pagini sunt cele mai vizitate, pe care intră vizitatorii și de unde pleacă.' },
    ux: { eyebrow: 'Comportament', title: 'Cum se poartă vizitatorii', subtitle: 'Cum folosesc vizitatorii meniul, pagina și site-ul, și unde se blochează.' },
    events: { eyebrow: 'Evenimente', title: 'Evenimente măsurate', subtitle: 'Ce acțiuni fac vizitatorii pe site (clicuri, adăugări în coș, plăți) și cât de des.' },
    products: { eyebrow: 'Produse', title: 'Produsele din listări', subtitle: 'Ce produse se afișează, pe care se dă click, care atrag atenția fără să convingă și cum stau cu stocul.' },
    search: { eyebrow: 'Căutare', title: 'Căutarea pe site', subtitle: 'Ce caută vizitatorii, ce nu găsesc și cum își reformulează căutările.' },
    retention: { eyebrow: 'Retenție', title: 'Clienți care se întorc', subtitle: 'Câți clienți și vizitatori revin după prima vizită sau comandă, pe luni.' },
    recommendations: { eyebrow: 'Recomandări', title: 'Ajută recomandările de produse?', subtitle: 'Vizitatorii cu recomandările noi față de cei cu comportamentul vechi: adăugări în coș, clickuri și cât de sigure sunt cifrele.' },
    funnels: { eyebrow: 'Pâlnii', title: 'Unde se pierd clienții', subtitle: 'Pașii de la vizită la comandă și locul unde pleacă cei mai mulți.' },
}
const frameMeta = computed(() => FRAME_META[activeTab.value] ?? null)

const currentTabComponent = computed(() => tabComponents[activeTab.value])
/** Perioada + cheia segmentului: tab-urile o urmăresc și reîncarcă datele când se schimbă segmentul. */
let lastEffectiveRange = null
/*
 * Același conținut = aceeași referință: selectorul de perioadă emite valoarea inițială la montare, iar un obiect nou
 * cu aceleași date ar face tab-urile (onMounted + watch) să ceară de două ori același lucru.
 */
const effectiveRange = computed(() => {
    const next = { ...dateRange.value, segment: segmentKey.value }

    if (lastEffectiveRange !== null && JSON.stringify(lastEffectiveRange) === JSON.stringify(next)) {
        return lastEffectiveRange
    }

    lastEffectiveRange = next

    return next
})
// Bara apare doar pe tab-urile unde segmentele chiar filtrează datele (owner: fără bară dezactivată pe rest).
const showSegments = computed(() => scope.value !== 'none')
watch([section, activeTab], () => { segment.tab = section.value === 'analytics' ? activeTab.value : section.value }, { immediate: true })
const showDateRange = computed(() => !['realtime', 'interests'].includes(activeTab.value))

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
        if (j.has_kpi_tables === false) {
            hasKpiTables.value = false
            section.value = 'chat'
        }
    } catch (e) { /* silent */ }
}

// Înainte de prima randare: tab-urile își cer datele din onMounted, înaintea celui al părintelui.
installSegmentInterceptor()
onBeforeUnmount(removeSegmentInterceptor)

onMounted(() => {
    fetchCredits(false)
    fetchConfig()
})
</script>
