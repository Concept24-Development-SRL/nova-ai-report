<template>
    <section class="isf-sec" aria-label="De făcut acum">
        <header class="isf-sec__head">
            <h3 class="isf-h3">De făcut acum</h3>
            <p class="isf-small">Ce a observat Atlas, interesele fără stoc și produsele dorite, dar necumpărate.</p>
        </header>

        <div class="isf-insights">
            <h4 class="isf-h4">Atlas a observat</h4>
            <p v-if="!visible.length" class="isf-small">Nicio constatare deschisă acum. Constatările apar când o regulă a asistentului găsește ceva (un interes care crește fără stoc, o căutare fără rezultat în creștere etc.).</p>
            <article v-for="i in visible" :key="i.id ?? i.title" class="isf-insight">
                <div class="isf-insight__top">
                    <strong>{{ i.title }}</strong>
                    <span v-if="i.tag" :class="['isf-tag', 'isf-tag--' + (i.tone || 'info')]">{{ i.tag }}</span>
                </div>
                <p>{{ i.detail }}</p>
                <div class="isf-insight__act">
                    <button v-if="canAsk && i.prompt" type="button" class="isf-btn" @click="askAtlas(i.prompt)">Întreabă Atlas</button>
                    <a v-else-if="i.url" :href="i.url" class="isf-btn isf-btn--link">Deschide în CMS</a>
                    <a v-if="canAsk && i.url" :href="i.url" class="isf-link">Deschide în CMS</a>
                    <button v-if="i.id" type="button" class="isf-btn isf-btn--ghost" :disabled="busyId === i.id" @click="dismiss(i)">Ascunde</button>
                </div>
            </article>
        </div>

        <div class="isf-grid-2 isf-split">
            <div class="isf-card">
                <h4 class="isf-h4">Interes fără stoc</h4>
                <p class="isf-small">Interese cu produse active, ordonate după riscul de a pierde vânzări. Zilele de stoc se arată doar cu cel puțin 5 vânzări în ultimele 30 de zile; „Vizualiz. epuizate” = ponderea vizualizărilor pe produse fără stoc; „Alerte” = cereri „anunță-mă când revine”.</p>
                <LazySection2 section="work" :params="params" :eager="true" v-slot="{ data }">
                    <template v-if="data">
                        <p v-if="!stockRows(data).length" class="isf-small">Niciun interes afișat nu are produse fără stoc sau stoc pe terminate.</p>
                        <div v-else class="isf-tablewrap">
                            <table class="isf-table isf-table--wrap">
                                <thead><tr><th>Interes</th><th class="is-num">Fără stoc</th><th class="is-num">Zile stoc</th><th class="is-num">Vizualiz. epuizate</th><th class="is-num">Alerte</th></tr></thead>
                                <tbody>
                                    <tr v-for="r in stockRows(data)" :key="r.id" class="isf-clickrow" @click="$emit('select', r.id)">
                                        <td>{{ r.label }}</td>
                                        <td class="is-num" :class="{ 'is-down-bad': r.zero_stock > 0 }">{{ r.zero_stock }} / {{ r.products }}</td>
                                        <td class="is-num">{{ r.days_of_stock === null ? '–' : (r.days_of_stock > 365 ? 'peste un an' : r.days_of_stock) }}</td>
                                        <td class="is-num">{{ r.views_out_share === null ? '–' : fmtShare(r.views_out_share) }}</td>
                                        <td class="is-num">{{ fmtInt(r.stock_alerts) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </LazySection2>
            </div>

            <div class="isf-card">
                <h4 class="isf-h4">Dorite, necumpărate</h4>
                <p class="isf-small">Produse cu cel puțin {{ minViews }} vizualizări, puse în coș, la dorințe sau cu alertă, dar fără nicio comandă în perioadă.</p>
                <LazySection2 section="products" :params="params" :eager="true" v-slot="{ data }" @loaded="d => minViews = d?.min_views ?? minViews">
                    <template v-if="data">
                        <p v-if="!data.wanted.length" class="isf-small">Niciun produs nu îndeplinește condițiile în perioadă.</p>
                        <div v-else class="isf-tablewrap">
                            <table class="isf-table">
                                <thead><tr><th>Produs</th><th class="is-num">Vizualiz.</th><th class="is-num">Coș</th><th class="is-num">Dorințe</th><th class="is-num">Scos din coș</th><th class="is-num">Alerte</th><th class="is-num">Stoc</th></tr></thead>
                                <tbody>
                                    <tr v-for="p in data.wanted" :key="p.id">
                                        <td><a v-if="p.url" :href="p.url">{{ p.title }}</a><template v-else>{{ p.title }}</template></td>
                                        <td class="is-num">{{ fmtInt(p.views) }}</td><td class="is-num">{{ fmtInt(p.carts) }}</td><td class="is-num">{{ fmtInt(p.wishlist) }}</td>
                                        <td class="is-num">{{ fmtInt(p.removals) }}</td><td class="is-num">{{ fmtInt(p.price_alerts + p.stock_alerts) }}</td>
                                        <td class="is-num" :class="{ 'is-down-bad': p.stock !== null && p.stock <= 0 }">{{ p.stock === null ? '–' : fmtInt(p.stock) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </LazySection2>
            </div>
        </div>

        <div class="isf-card">
            <h4 class="isf-h4">Performanța în liste</h4>
            <p class="isf-small">Afișări, clicuri și poziția medie în listele de produse (categorii, căutare), pentru produsele cu cel puțin {{ minImpressions }} afișări. CTR-ul mediu al magazinului: {{ avgCtr }}.</p>
            <LazySection2 section="products" :params="params" :eager="true" v-slot="{ data }" @loaded="d => { minImpressions = d?.min_impressions ?? minImpressions; avgCtr = d?.average_ctr == null ? '–' : fmtPct(d.average_ctr) }">
                <template v-if="data">
                    <p v-if="!data.listing.length" class="isf-small">Prea puține afișări în liste pentru a compara produsele.</p>
                    <div v-else class="isf-tablewrap">
                        <table class="isf-table">
                            <thead><tr><th>Produs</th><th class="is-num">Afișări</th><th class="is-num">Clicuri</th><th class="is-num">CTR</th><th class="is-num">Poziție medie</th></tr></thead>
                            <tbody>
                                <tr v-for="p in data.listing" :key="p.id">
                                    <td><a v-if="p.url" :href="p.url">{{ p.title }}</a><template v-else>{{ p.title }}</template></td>
                                    <td class="is-num">{{ fmtInt(p.impressions) }}</td><td class="is-num">{{ fmtInt(p.clicks) }}</td>
                                    <td class="is-num" :class="{ 'is-down-bad': data.average_ctr && p.ctr !== null && p.ctr < data.average_ctr * 0.5 }">{{ fmtPct(p.ctr) }}</td>
                                    <td class="is-num">{{ p.position === null ? '–' : fmtNum(p.position) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </LazySection2>
        </div>
    </section>
</template>

<script setup>
import { ref, computed, watch, defineComponent, h } from 'vue'
import { fmtInt, fmtNum, fmtPct, fmtShare, askAtlas, fetchDetail } from './format.js'

const props = defineProps({
    insights: { type: Array, default: () => [] },
    params: { type: Object, required: true },
    canAsk: { type: Boolean, default: false },
})
defineEmits(['select'])

const minViews = ref(20)
const minImpressions = ref(50)
const avgCtr = ref('–')
const hidden = ref([])
const busyId = ref(null)
const visible = computed(() => props.insights.filter(i => !hidden.value.includes(i.id ?? i.title)))
const stockRows = data => (data.items ?? []).filter(r => r.zero_stock > 0 || (r.days_of_stock !== null && r.days_of_stock < 14)).slice(0, 10)

async function dismiss(i) {
    busyId.value = i.id
    try {
        await Nova.request().post('/nova-vendor/nova-ai-report/kpi/interests/dismiss', { id: i.id })
        hidden.value.push(i.id)
    } catch (e) { /* rămâne vizibilă */ }
    busyId.value = null
}

/* Mini-wrapper fără antet: aceeași încărcare ca LazySection, pentru cardurile din interiorul secțiunii. */
const LazySection2 = defineComponent({
    props: { section: String, params: Object, eager: Boolean },
    emits: ['loaded'],
    setup(p, { slots, emit }) {
        const data = ref(null), state = ref('loading')
        let req = 0
        const load = async () => {
            const id = ++req
            state.value = 'loading'
            const r = await fetchDetail(p.section, p.params)
            if (id !== req) return
            data.value = r
            state.value = r ? 'ok' : 'fail'
            emit('loaded', r)
        }
        watch(() => [p.params.days, p.params.from, p.params.device, p.params.visitor], load, { immediate: true })
        return () => state.value === 'loading' && !data.value ? h('div', { class: 'isf-skel__line' })
            : (state.value === 'fail' ? h('p', { class: 'isf-small' }, 'Datele nu au putut fi încărcate acum.') : slots.default?.({ data: data.value }))
    },
})
</script>
