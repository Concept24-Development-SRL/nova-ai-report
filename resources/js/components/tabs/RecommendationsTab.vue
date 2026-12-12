<template>
    <div>
        <div v-if="loading && !data" class="nar-text-muted py-8 text-center text-sm">Se încarcă…</div>
        <div v-else-if="error" class="nar-k-error">Nu am putut încărca recomandările: {{ error.message }}</div>
        <template v-else-if="data">
            <!-- 1. Verdictul, în cuvinte simple -->
            <section v-if="experiment && show('verdict')" class="nar-reco-verdict" :class="`nar-reco-verdict--${experiment.verdict.tone}`">
                <div class="nar-reco-verdict__label">Ajută recomandările noi?</div>
                <h3 class="nar-reco-verdict__head">{{ experiment.verdict.headline }}</h3>
                <p class="nar-reco-verdict__detail">{{ experiment.verdict.detail }}</p>
                <p v-if="experiment.period.started_at" class="nar-reco-verdict__meta">
                    Perioada de analiză începe la {{ dateOf(experiment.period.started_at) }}. Control: {{ experiment.period.control_percent }}% din vizitatori.
                    În analiză (urmărirea de {{ experiment.period.window_days }} zile încheiată): {{ nr(experiment.groups.test.visitors) }} vizitatori în test, {{ nr(experiment.groups.control.visitors) }} în control<template v-if="experiment.excluded_mixed">; {{ nr(experiment.excluded_mixed) }} excluși (văzuți în ambele grupuri)</template>.
                </p>
            </section>
            <section v-else-if="show('verdict')" class="nar-reco-verdict nar-reco-verdict--neutral">
                <div class="nar-reco-verdict__label">Ajută recomandările noi?</div>
                <h3 class="nar-reco-verdict__head">Verdictul nu e disponibil pe acest magazin</h3>
                <p class="nar-reco-verdict__detail">Aplicația nu oferă calculul experimentului (test față de control). Mai jos rămân doar cifrele măsurate pe blocuri.</p>
            </section>

            <!-- 2. Alarma de alocare (SRM) -->
            <section v-if="experiment?.srm?.alarm && show('verdict')" class="nar-reco-alarm" role="alert">
                <strong>Alocarea nu e echilibrată, rezultatele nu sunt de încredere.</strong>
                Ar trebui să avem {{ experiment.srm.expected_control_percent }}% din vizitatori în control, dar avem {{ decimal(experiment.srm.observed_control_percent, 1) }}%
                ({{ nr(experiment.srm.n_control) }} din {{ nr(experiment.srm.n_control + experiment.srm.n_test) }}). Probabilitatea ca o asemenea abatere să apară întâmplător e {{ pValue(experiment.srm.p_value) }}.
                Verificați cookie-urile, cache-ul și dacă blocurile se încarcă la fel în ambele grupuri, înainte de a citi cifrele de mai jos.
            </section>
            <p v-else-if="experiment?.srm && show('verdict')" class="nar-reco-ok">
                Alocarea e echilibrată: {{ decimal(experiment.srm.observed_control_percent, 1) }}% în control față de {{ experiment.srm.expected_control_percent }}% configurat (verificare SRM, p = {{ pValue(experiment.srm.p_value) }}).
            </p>

            <!-- 3. Metricile primare -->
            <template v-if="experiment?.primary && show('primary')">
                <SectionHeading
                    title="Ce comparăm (metricile principale)"
                    note="Doar vizitatorii cărora li s-a afișat un bloc de recomandări, urmăriți 7 zile de la prima expunere, fiecare o singură dată. Un vizitator de test e comparat cu unul de control, nu cu o perioadă anterioară: așa nu ne păcălesc sezonul sau campaniile."
                />
                <div class="nar-grid-2">
                    <MetricCard
                        v-for="item in primaryItems"
                        :key="item.key"
                        :item="item"
                    />
                </div>

                <SectionHeading
                    title="Rezultate secundare (de citit cu prudență)"
                    note="Comenzile sunt rare față de adăugările în coș, deci cifrele sar mai mult și diferențele rămân mai des nesigure. Venitul e tăiat la percentila 99 a comenzilor, ca o singură comandă mare să nu decidă singură rezultatul."
                />
                <div class="nar-grid-2">
                    <MetricCard
                        v-for="item in secondaryItems"
                        :key="item.key"
                        :item="item"
                    />
                </div>
            </template>

            <!-- 4. Pâlnia măsurată (atribuită) -->
            <template v-if="data.rollup_available">
                <SectionHeading
                    v-if="show('attributed')"
                    title="Ce aduc blocurile (atribuit clickului)"
                    :note="`Perioada aleasă sus: ${data.period.from} – ${data.period.to}. Adăugările în coș, comenzile și venitul de aici sunt atribuite ultimului click pe recomandare din ultimele 7 zile, pe același produs: „atribuit, nu incremental”. Includ și clienți care ar fi cumpărat oricum, deci nu spun cât câștigăm datorită recomandărilor. Pentru asta, citiți comparația test față de control de mai sus.`"
                />
                <div v-if="show('attributed')" class="nar-tile-grid">
                    <KpiCard tile label="Expuneri (sesiuni) · test" :value="data.totals?.test.exposures ?? 0" format="number" />
                    <KpiCard tile label="Clickuri pe recomandări" :value="(data.totals?.test.clicks ?? 0) + (data.totals?.control.clicks ?? 0)" format="number" />
                    <KpiCard tile label="În coș, atribuit" :value="(data.totals?.test.add_to_carts ?? 0) + (data.totals?.control.add_to_carts ?? 0)" format="number" />
                    <KpiCard tile label="Comenzi, atribuit" :value="(data.totals?.test.orders ?? 0) + (data.totals?.control.orders ?? 0)" format="number" />
                    <KpiCard tile label="Venit, atribuit" :value="(data.totals?.test.revenue ?? 0) + (data.totals?.control.revenue ?? 0)" format="currency" />
                </div>

                <Card v-if="show('trend')" class="nar-panel">
                    <h3 class="nar-card-title mb-3">Pe zile</h3>
                    <KpiTrendChart :series="data.trend" :metrics="trendMetrics" :height="260" />
                </Card>

                <Card v-for="table in shownTables" :key="table.key" class="nar-panel">
                    <h3 class="nar-card-title mb-1">{{ table.title }}</h3>
                    <p class="nar-note mb-3">{{ table.note }}</p>
                    <DataTable :columns="columns" :rows="table.rows" empty="Nicio măsurătoare în perioada aleasă.">
                        <template #cell-group="{ row }">
                            <span class="nar-reco-group" :class="`nar-reco-group--${row.variant}`">{{ row.variant === 'test' ? 'Test' : 'Control' }}</span>
                        </template>
                    </DataTable>
                </Card>
            </template>
            <p v-else class="nar-note">Tabelul de măsurare a recomandărilor nu există încă pe acest magazin (se creează la migrarea modulului KPI).</p>

            <!-- 5. Cum citim -->
            <Card v-if="show('help')" class="nar-panel">
                <h3 class="nar-card-title mb-2">Cum citim cifrele</h3>
                <ul class="nar-reco-help">
                    <li><strong>Test și control.</strong> Fiecare vizitator e pus la întâmplare (după cookie-ul anonim) într-un grup. Controlul vede comportamentul vechi al magazinului, testul vede recomandările noi. Vizitatorii fără acord pentru statistici nu intră în experiment.</li>
                    <li><strong>Intervalul de încredere.</strong> E plaja în care se află, cu 95% siguranță, diferența reală. Dacă plaja include zero, nu putem spune că există o diferență.</li>
                    <li><strong>Diferența minimă vizibilă.</strong> Cu câți vizitatori avem acum, o diferență mai mică decât aceasta ar rămâne ascunsă în zgomot. O diferență „nesigură” poate însemna „nu există” sau „e prea mică pentru volumul nostru”.</li>
                    <li><strong>Alarma de alocare.</strong> Dacă numărul de vizitatori din test și control nu respectă procentul configurat, ceva strică împărțirea și nu avem voie să ne încredem în rezultate.</li>
                    <li><strong>Ce nu măsurăm.</strong> Safari șterge cookie-urile setate din pagină după 7 zile: un vizitator care revine după aceea poate fi realocat. Se numără doar cohortele încheiate, deci rezultatele apar cu 7 zile întârziere.</li>
                </ul>
            </Card>
        </template>
    </div>
</template>

<script setup>
import { ref, watch, onMounted, computed, h } from 'vue'
import KpiCard from '../KpiCard.vue'
import KpiTrendChart from '../KpiTrendChart.vue'
import SectionHeading from '../SectionHeading.vue'
import DataTable from '../DataTable.vue'
import { decimal, formatValue } from '../../utils/format.js'
import { blockFilter, blockValues, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: { type: Object, default: null },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

const loading = ref(false)
const error = ref(null)
const data = ref(null)

const experiment = computed(() => data.value?.experiment ?? null)

const nr = (value) => decimal(Number(value ?? 0), 0)
const pct = (fraction, digits = 1) => (fraction === null || fraction === undefined ? '—' : `${decimal(fraction * 100, digits)}%`)
const pts = (diff) => (diff === null || diff === undefined ? '—' : `${diff >= 0 ? '+' : '−'}${decimal(Math.abs(diff) * 100, 2)} puncte procentuale`)
const dateOf = (iso) => (iso ? new Date(iso).toLocaleDateString('ro-RO') : '')
const pValue = (p) => (p === null || p === undefined ? '—' : p < 0.0001 ? 'sub 0,01%' : `${decimal(p * 100, 2)}%`)

/** Un card de metrică: valorile grupurilor, diferența, intervalul și diferența minimă vizibilă, în cuvinte simple. */
const MetricCard = {
    props: { item: { type: Object, required: true } },
    setup(cardProps) {
        return () => {
            const { item } = cardProps
            const metric = item.metric
            const money = item.format === 'money'
            const show = (value) => {
                if (value === null || value === undefined) { return '—' }
                return money ? `${decimal(value, 2)} RON` : pct(value, item.digits ?? 1)
            }
            const diffText = (value) => {
                if (value === null || value === undefined) { return '—' }
                return money ? `${value >= 0 ? '+' : '−'}${decimal(Math.abs(value), 2)} RON` : pts(value)
            }

            const comparable = metric && metric.diff !== null && metric.diff !== undefined
            const tone = !comparable ? 'neutral' : metric.diff_ci[0] > 0 ? 'good' : metric.diff_ci[1] < 0 ? 'bad' : 'neutral'
            const status = !comparable ? item.unavailable : metric.diff_ci[0] > 0 ? 'Diferență sigură, în favoarea testului' : metric.diff_ci[1] < 0 ? 'Diferență sigură, în defavoarea testului' : 'Nicio diferență sigură'

            return h('div', { class: ['nar-reco-metric', `nar-reco-metric--${tone}`] }, [
                h('div', { class: 'nar-reco-metric__title' }, item.title),
                h('p', { class: 'nar-reco-metric__what' }, item.what),
                h('div', { class: 'nar-reco-metric__pair' }, [
                    h('div', [h('span', { class: 'nar-reco-metric__who' }, 'Test'), h('strong', { class: 'nar-reco-metric__num' }, show(metric?.test?.value)), h('span', { class: 'nar-reco-metric__n' }, metric?.test ? `${nr(metric.test.n)} vizitatori` : '')]),
                    h('div', [h('span', { class: 'nar-reco-metric__who' }, 'Control'), h('strong', { class: 'nar-reco-metric__num' }, show(metric?.control?.value)), h('span', { class: 'nar-reco-metric__n' }, metric?.control ? `${nr(metric.control.n)} vizitatori` : '')]),
                ]),
                h('div', { class: 'nar-reco-metric__status' }, status),
                comparable ? h('div', { class: 'nar-reco-metric__rows' }, [
                    h('div', [h('span', 'Diferență'), h('strong', `${diffText(metric.diff)}${metric.relative_diff !== null && metric.relative_diff !== undefined ? ` (${metric.relative_diff >= 0 ? '+' : '−'}${decimal(Math.abs(metric.relative_diff) * 100, 1)}% relativ)` : ''}`)]),
                    h('div', [h('span', 'Interval 95%'), h('strong', `${diffText(metric.diff_ci[0])} … ${diffText(metric.diff_ci[1])}`)]),
                    metric.mde ? h('div', [h('span', 'Cea mai mică diferență pe care o vedem acum'), h('strong', diffText(metric.mde.absolute).replace('+', ''))]) : null,
                    metric.cap !== undefined && metric.cap !== null ? h('div', [h('span', 'Comenzi tăiate la'), h('strong', `${decimal(metric.cap, 2)} RON`)]) : null,
                ]) : null,
            ])
        }
    },
}

const primaryItems = computed(() => [
    {
        key: 'atc',
        title: 'Adăugare în coș',
        what: 'Din 100 de vizitatori, câți au pus cel puțin un produs în coș în 7 zile de la prima expunere (orice produs, nu doar cele recomandate).',
        metric: experiment.value?.primary?.add_to_cart_rate,
        format: 'rate',
    },
    {
        key: 'ctr',
        title: 'Rata de click pe recomandări (CTR)',
        what: 'Din produsele recomandate afișate unui vizitator, pe ce parte a dat click, în medie pe vizitator. Controlului i se afișează blocurile vechi sau nimic, deci compararea e posibilă doar când ambele grupuri au afișări.',
        metric: experiment.value?.primary?.ctr,
        format: 'rate',
        digits: 2,
        unavailable: 'CTR-ul nu se poate compara: unuia dintre grupuri nu i s-au afișat produse recomandate.',
    },
])

const secondaryItems = computed(() => [
    {
        key: 'order',
        title: 'Rata de comandă',
        what: 'Din 100 de vizitatori, câți au plasat o comandă în 7 zile. Atribuit vizitatorului, nu clickului pe recomandare.',
        metric: experiment.value?.secondary?.order_rate,
        format: 'rate',
        digits: 2,
    },
    {
        key: 'revenue',
        title: 'Venit per vizitator',
        what: 'Cât aduce în medie un vizitator în 7 zile, cu comenzile mari tăiate la percentila 99. Cifra e un indiciu, nu o dovadă.',
        metric: experiment.value?.secondary?.revenue_per_visitor,
        format: 'money',
        unavailable: 'Prea puțini vizitatori pentru a compara venitul.',
    },
])

const STRATEGIES = {
    similar: 'Produse similare',
    complementary: 'Produse complementare',
    top_sellers: 'Cele mai vândute',
    legacy_random: 'Aleatoriu din categorie (vechi)',
    legacy_bestsellers: 'Cele mai vândute (vechi)',
    none: 'Nimic (control)',
    bought_together: 'Cumpărate împreună',
    viewed_together: 'Văzute împreună',
    trending: 'În trend',
    top_viewed: 'Cele mai văzute',
    top_carted: 'Cele mai puse în coș',
}
const SOURCES = {
    hybrid: 'Calcul hibrid',
    attributes: 'Atribute și preț',
    curated_up_sell: 'Listă importată: alternative',
    curated_cross_sell: 'Listă importată: accesorii',
    category_complement: 'Complement de categorie',
    manual: 'Fixat de echipă',
    orders: 'Cele mai vândute',
    fallback_legacy: 'Listă veche (rezervă)',
    fallback_newest: 'Cele mai noi',
    legacy: 'Comportament vechi',
    bought_together: 'Cumpărate împreună',
    two_hop: 'Legătură prin alt produs',
    similarity_transfer: 'Seamănă cu ce se cumpără împreună',
    viewed_together: 'Văzute împreună',
    ai_map: 'Hartă de complementaritate',
    trending: 'În trend',
    popular: 'Popular în perioada aleasă',
    unknown: 'Sursă necunoscută',
}

// Etichetele vin din server (experiment.labels): o strategie sau o sursă nouă apare cu numele ei fără o nouă versiune a
// pachetului; dicționarul local rămâne rezervă pentru un server care nu le trimite.
const strategyName = (key) => experiment.value?.labels?.strategies?.[key] ?? STRATEGIES[key]
const sourceName = (key) => experiment.value?.labels?.sources?.[key] ?? SOURCES[key]

const strategyLabel = (key) => {
    const [head, source] = String(key).split('.')
    const base = strategyName(head) ?? strategyName(key) ?? key

    return source ? `${base} · ${sourceName(source) ?? source}` : base
}

const columns = [
    { key: 'name', label: 'Nume' },
    { key: 'group', label: 'Grup' },
    { key: 'exposures', label: 'Expuneri', align: 'right', format: 'number' },
    { key: 'impressions', label: 'Impresii', align: 'right', format: 'number' },
    { key: 'clicks', label: 'Clickuri', align: 'right', format: 'number' },
    { key: 'ctr', label: 'CTR', align: 'right' },
    { key: 'add_to_carts', label: 'În coș*', align: 'right', format: 'number' },
    { key: 'orders', label: 'Comenzi*', align: 'right', format: 'number' },
    { key: 'revenue', label: 'Venit*', align: 'right', format: 'currency' },
]

function rowsOf(entries, nameOf) {
    const rows = []

    for (const entry of entries ?? []) {
        for (const variant of ['test', 'control']) {
            const values = entry[variant]
            if (!values || (values.exposures + values.impressions + values.clicks + values.add_to_carts) === 0) { continue }

            rows.push({
                name: nameOf(entry),
                variant,
                ...values,
                ctr: values.impressions > 0 ? pct(values.clicks / values.impressions, 2) : '—',
            })
        }
    }

    return rows
}

const tables = computed(() => [
    {
        key: 'block',
        title: 'Pe bloc',
        note: '* atribuit clickului pe recomandare, nu incremental. Expunerile se numără în sesiuni, pe zi.',
        rows: rowsOf(data.value?.by_block, (entry) => entry.label ?? `Bloc #${entry.key}`),
    },
    {
        key: 'strategy',
        title: 'Pe strategie',
        note: 'Ce metodă a ales produsele: similare, complementare, cele mai vândute sau comportamentul vechi al controlului.',
        rows: rowsOf(data.value?.by_strategy, (entry) => strategyLabel(entry.key)),
    },
    {
        key: 'source',
        title: 'Pe sursa produsului',
        note: 'De unde vine fiecare produs afișat (calcul propriu, liste importate, fixat de echipă). Expunerea e a blocului, nu a produsului: aici rămân zero.',
        rows: rowsOf(data.value?.by_source, (entry) => sourceName(entry.key) ?? entry.key),
    },
])

/** În Roluri, doar tabelele cerute („table:block”). */
const shownTables = computed(() => {
    const wanted = blockValues(props, 'table')

    return wanted.length ? tables.value.filter((table) => wanted.includes(table.key)) : props.only ? [] : tables.value
})

const trendMetrics = [
    { key: 'test_exposures', label: 'Expuneri test (sesiuni)' },
    { key: 'control_exposures', label: 'Expuneri control (sesiuni)' },
    { key: 'clicks', label: 'Clickuri pe recomandări' },
    { key: 'add_to_carts', label: 'În coș, atribuit' },
]

let lastKey = null

async function fetchData() {
    if (!props.dateRange?.from) { return }

    const key = JSON.stringify(props.dateRange)
    if (key === lastKey) { return }
    lastKey = key

    loading.value = true
    error.value = null

    const params = new URLSearchParams({ date_from: props.dateRange.from, date_to: props.dateRange.to })

    try {
        const response = await cachedGet(`/nova-vendor/nova-ai-report/recommendations?${params}`)
        data.value = response.data ?? {}
    } catch (err) {
        lastKey = null
        error.value = err
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
