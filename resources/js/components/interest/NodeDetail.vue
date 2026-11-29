<template>
    <div class="isf-card isf-node">
        <div class="isf-row">
            <h3 class="isf-h2">{{ sel.label }}</h3>
            <span :class="['isf-trend', trendClass(sel)]">{{ fmtTrend(sel) }}</span>
        </div>
        <span class="isf-mono">{{ capital(dimLabel(sel.dimension)) }}<template v-if="sel.group"> · {{ sel.group }}</template> · ultimele {{ params.days }} zile</span>
        <p v-if="sel.rising_weeks >= 3" class="isf-tag isf-tag--warn">crește de {{ sel.rising_weeks }} săptămâni la rând</p>

        <p class="isf-interp">{{ interpretation }}</p>

        <LineChart
            :values="sel.series" :second="showLy ? sel.series_ly : null" :labels="chartLabels"
            :color="`rgb(${color})`" :label="`Evoluția interesului pe ultimele ${params.days} zile`"
        />
        <p class="isf-small">
            {{ overview.seasonal.bucket === 'week' ? 'Scor pe săptămâni' : 'Scor pe zile' }}.
            <template v-if="overview.seasonal.ready">Linia punctată: aceeași perioadă acum un an.</template>
            <template v-else>Comparația cu anul trecut: date insuficiente (trebuie cel puțin 12 luni de istoric, acum sunt {{ overview.seasonal.history_days }} de zile).</template>
        </p>

        <div class="isf-stats isf-stats--4">
            <div><span>Scor</span><b>{{ fmtNum(sel.score) }}</b></div>
            <div><span>Vizualizări</span><b>{{ fmtInt(sel.views) }}</b></div>
            <div><span>Coșuri</span><b>{{ fmtInt(sel.carts) }}</b></div>
            <div><span>Dorințe</span><b>{{ fmtInt(sel.wishlist) }}</b></div>
            <div><span>Comenzi</span><b>{{ fmtInt(sel.purchases) }}</b></div>
            <div><span>Sesiuni</span><b>{{ fmtInt(sel.sessions) }}</b></div>
            <div><span>Vizitatori</span><b>{{ fmtInt(sel.visitors) }}</b></div>
            <div><span>Conversie</span><b>{{ fmtPct(sel.conversion) }}</b></div>
        </div>

        <div v-if="!compact">
            <h4 class="isf-h4">Parcursul interesului</h4>
            <div class="isf-funnel">
                <div v-for="s in funnel" :key="s.step" class="isf-funnel__row">
                    <span class="isf-funnel__l">{{ stepLabel[s.step] }}</span>
                    <span class="isf-funnel__bar"><i :style="{ width: barWidth(s.value) + '%' }" /></span>
                    <b>{{ fmtInt(s.value) }}</b>
                    <span class="isf-small isf-funnel__r">{{ s.rate === null ? '' : fmtShare(s.rate) + ' din pasul dinainte' }}</span>
                </div>
            </div>
            <p class="isf-small">Dorințe, alături de parcurs (nu sunt un pas între coș și comandă): {{ fmtInt(sel.wishlist) }}.</p>
            <p class="isf-small">Cifre pentru ultimele {{ params.days }} zile, aceleași ca în indicatorii de mai sus. Pașii numără evenimente, nu aceleași sesiuni: un vizitator poate adăuga în coș un produs văzut mai devreme, deci procentele sunt orientative.</p>
        </div>

        <div v-if="!compact">
            <h4 class="isf-h4">Produsele care alimentează acest interes</h4>
            <div v-if="products.length" class="isf-tablewrap">
                <table class="isf-table">
                    <thead><tr><th>Produs</th><th class="is-num">Vizualiz.</th><th class="is-num isf-hide-md">Coșuri</th><th class="is-num">Comenzi</th><th class="is-num">Stoc</th><th class="is-num">Preț</th></tr></thead>
                    <tbody>
                        <tr v-for="p in products" :key="p.id">
                            <td><a v-if="p.url" :href="p.url">{{ p.title }}</a><template v-else>{{ p.title }}</template></td>
                            <td class="is-num">{{ fmtInt(p.views) }}</td><td class="is-num isf-hide-md">{{ fmtInt(p.carts) }}</td><td class="is-num">{{ fmtInt(p.orders) }}</td>
                            <td class="is-num" :class="{ 'is-down-bad': p.stock !== null && p.stock <= 0 }">{{ p.stock === null ? '–' : fmtInt(p.stock) }}</td>
                            <td class="is-num">{{ p.price === null ? '–' : fmtMoney(p.price) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="isf-small">{{ loadingDetail ? 'Se încarcă…' : 'Niciun produs măsurat pentru acest interes în perioadă (căutările și paginile de categorie nu au produs).' }}</p>
        </div>

        <div v-if="related.length" class="isf-rel">
            <span class="isf-small">Apare împreună cu</span>
            <div class="isf-rel__list">
                <button v-for="r in related" :key="r.id" type="button" class="isf-chip isf-chip--sm" @click="$emit('select', r.id)">{{ r.label }}</button>
            </div>
        </div>
        <a v-if="sel.url" :href="sel.url" class="isf-link">Deschide în CMS</a>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import LineChart from './LineChart.vue'
import { fmtInt, fmtNum, fmtPct, fmtShare, fmtMoney, fmtTrend, trendClass, dimLabel, capital, fmtDay, fetchDetail } from './format.js'

const props = defineProps({
    sel: { type: Object, required: true },
    overview: { type: Object, required: true },
    params: { type: Object, required: true },
    related: { type: Array, default: () => [] },
    workItem: { type: Object, default: null },
    color: { type: String, default: '100,116,139' },
    compact: { type: Boolean, default: false },
})
defineEmits(['select'])

const stepLabel = { views: 'Vizualizări', carts: 'Adăugări în coș', purchases: 'Comenzi' }
const products = ref([])
const loadingDetail = ref(false)
let req = 0

async function load() {
    if (props.compact) return
    const id = ++req
    loadingDetail.value = true
    const r = await fetchDetail('node', props.params, props.sel.id)
    if (id !== req) return
    products.value = r?.products ?? []
    loadingDetail.value = false
}
watch(() => [props.sel.id, props.params.days, props.params.device, props.params.visitor], load, { immediate: true })

/** Pâlnia vine din aceleași cifre ca indicatorii de deasupra (nodul din prezentarea generală), ca să nu difere. */
const funnel = computed(() => {
    const steps = [['views', props.sel.views], ['carts', props.sel.carts], ['purchases', props.sel.purchases]]
    let before = null
    return steps.map(([step, value]) => { const row = { step, value, rate: before !== null && before > 0 && value <= before ? Math.round(value / before * 10000) / 10000 : null }; before = value; return row })
})
const maxStep = computed(() => Math.max(1, ...funnel.value.map(s => s.value)))
const barWidth = v => Math.max(v > 0 ? 2 : 0, Math.round(v / maxStep.value * 100))

const chartLabels = computed(() => {
    const labels = props.overview.seasonal.labels ?? []
    return labels.map(l => (props.overview.seasonal.bucket === 'week' ? 'săpt. din ' : '') + fmtDay(l))
})
const showLy = computed(() => props.overview.seasonal.ready && props.sel.series_ly)

/** Interpretarea într-o frază, din reguli: tendință × conversia față de magazin × stoc (când se știe). */
const interpretation = computed(() => {
    const n = props.sel, o = props.overview
    const shop = o.totals.conversion
    if (!o.trend_ok) {
        const why = o.totals.previous.sessions < o.min_sessions
            ? `perioada anterioară are doar ${fmtInt(o.totals.previous.sessions)} sesiuni, sub pragul de ${fmtInt(o.min_sessions)}`
            : `perioada are sub ${fmtInt(o.min_sessions)} sesiuni`
        return `Nu arătăm o tendință: ${why}. Conversia interesului: ${fmtPct(n.conversion)}.`
    }
    const low = shop > 0 && n.conversion < shop * 0.8
    const high = shop > 0 && n.conversion >= shop
    let s
    if (n.trend_status === 'new') s = 'Interes nou: nu apărea în topul perioadei anterioare.'
    else if (n.trend_status === 'up') s = low ? `Interesul crește (${fmtTrend(n)}), dar conversia (${fmtPct(n.conversion)}) e sub media magazinului (${fmtPct(shop)}): atenție mare, vânzări puține.`
        : (high ? `Interesul crește (${fmtTrend(n)}) și se vinde: conversia (${fmtPct(n.conversion)}) e peste media magazinului (${fmtPct(shop)}).` : `Interesul crește (${fmtTrend(n)}), cu conversie apropiată de media magazinului.`)
    else if (n.trend_status === 'down') s = high ? `Interesul scade (${fmtTrend(n)}), deși convertește bine (${fmtPct(n.conversion)}): merită readus în trafic.`
        : `Interesul scade (${fmtTrend(n)}) și conversia (${fmtPct(n.conversion)}) nu compensează.`
    else s = low ? `Interes stabil, dar conversia (${fmtPct(n.conversion)}) e sub media magazinului (${fmtPct(shop)}).` : `Interes stabil, conversie ${high ? 'peste' : 'apropiată de'} media magazinului.`
    const w = props.workItem
    if (w && w.zero_stock > 0) s += ` ${w.zero_stock} din ${w.products} produse sunt fără stoc.`
    return s
})
</script>
