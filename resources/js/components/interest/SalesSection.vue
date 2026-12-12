<template>
    <section class="isf-sec" aria-label="Interes față de vânzări">
        <header class="isf-sec__head">
            <h3 class="isf-h3">Interes față de vânzări</h3>
            <p class="isf-small">Unde atenția nu se transformă în comenzi, și cât din interes ajunge în venit.</p>
        </header>

        <div v-if="quad.dots.length" class="isf-card isf-matrix" aria-label="Interes față de conversie">
            <h4 class="isf-h4">Interes față de conversie</h4>
            <div class="isf-quad">
                <span class="isf-q isf-q--tl">Nișă eficientă: interes mic, conversie mare</span>
                <span class="isf-q isf-q--tr">Vedete</span>
                <span class="isf-q isf-q--bl">De revizuit</span>
                <span class="isf-q isf-q--br">Oportunitate: interes mare, conversie mică</span>
                <i class="isf-axis isf-axis--v" :style="{ left: quad.cx + '%' }" />
                <i class="isf-axis isf-axis--h" :style="{ top: quad.cy + '%' }" />
                <button
                    v-for="d in quad.dots" :key="d.id" type="button" class="isf-qdot"
                    :class="{ 'is-sel': d.id === selectedId }" :style="{ left: d.x + '%', top: d.y + '%', background: d.color }"
                    :aria-label="d.aria" @click="$emit('select', d.id)"
                    @mouseenter="tip = d" @mouseleave="tip = null" @focus="tip = d" @blur="tip = null"
                />
                <span v-for="d in quad.labelled" :key="'l' + d.id" class="isf-qlabel" :class="{ 'is-left': d.x > 70 }" :style="{ left: d.x + '%', top: d.y + '%' }">{{ d.label }}</span>
                <span v-if="tip" class="isf-qtip" :class="{ 'is-left': tip.x > 70, 'is-below': tip.y < 22 }" :style="{ left: tip.x + '%', top: tip.y + '%' }" aria-hidden="true">
                    <strong>{{ tip.label }}</strong>
                    <span>interes {{ tip.interest }} · conversie {{ tip.conv }}</span>
                </span>
                <span class="isf-quad__x">interes →</span>
                <span class="isf-quad__y">conversie →</span>
            </div>
            <div class="isf-opps">
                <h5 class="isf-h5">Oportunitate: interes mare, conversie sub media magazinului ({{ fmtPct(overview.totals.conversion) }})</h5>
                <p v-if="!opps.length" class="isf-small">Nicio categorie nu e în această situație.</p>
                <ul v-else class="isf-nr">
                    <li v-for="o in opps" :key="o.id" class="isf-clickrow" @click="$emit('select', o.id)"><span>{{ o.label }}</span><span class="isf-mono">interes {{ o.interest }} · conversie {{ fmtPct(o.conversion) }}</span></li>
                </ul>
            </div>
        </div>
        <p v-else class="isf-small">Matricea apare când există categorii cu interes măsurat în perioadă.</p>

        <LazySection title="Cota de interes față de cota de venit" hint="Interesul (scorul) față de venitul din comenzi, pe categorii și branduri. O cotă de interes mult peste cea de venit înseamnă atenție care nu aduce vânzări." section="revenue" :params="params" :eager="true">
            <template #default="{ data }">
                <div v-if="data" class="isf-grid-2">
                    <div v-for="dim in ['category', 'brand']" :key="dim" class="isf-card">
                        <h4 class="isf-h4">{{ dim === 'category' ? 'Categorii' : 'Branduri' }}</h4>
                        <p v-if="!data[dim].length" class="isf-small">Fără date în perioadă.</p>
                        <div v-for="r in data[dim]" :key="r.id" class="isf-duo">
                            <span class="isf-duo__l">{{ r.label }}</span>
                            <span class="isf-duo__bars">
                                <span class="isf-duo__bar"><i class="is-interest" :style="{ width: Math.max(1, r.interest_share * 100) + '%' }" /><b>{{ fmtShare(r.interest_share) }}</b></span>
                                <span class="isf-duo__bar"><i class="is-revenue" :style="{ width: Math.max(1, r.revenue_share * 100) + '%' }" /><b>{{ fmtShare(r.revenue_share) }}</b></span>
                            </span>
                        </div>
                        <p v-if="data[dim].length" class="isf-small isf-legend2"><i class="is-interest" /> interes <i class="is-revenue" /> venit</p>
                    </div>
                </div>
            </template>
        </LazySection>

        <section class="isf-sec" aria-label="Segmente de preț">
            <header class="isf-sec__head">
                <h4 class="isf-h4">Segmente de preț</h4>
                <p class="isf-small">Prețurile actuale ale categoriei, împărțite în patru grupe egale (cvartile): cine se uită și cine cumpără în fiecare.</p>
            </header>
            <label class="isf-selectlabel">Categoria
                <select v-model="bandNode" class="nar-k-input">
                    <option :value="null">{{ firstLabel }}</option>
                    <option v-for="o in categoryNodes" :key="o.id" :value="o.id">{{ o.label }}</option>
                </select>
            </label>
            <LazySection2 :params="params" :node="bandNode">
                <template #default="{ data }">
                    <template v-if="data">
                        <p v-if="data.too_few !== undefined" class="isf-small">Prea puține produse cu preț în această categorie ({{ data.too_few }}, trebuie cel puțin 8) pentru segmente.</p>
                        <p v-else-if="!data.bands.length" class="isf-small">Nicio categorie cu interes în perioadă.</p>
                        <div v-else class="isf-tablewrap">
                            <table class="isf-table">
                                <thead><tr><th>Segment</th><th class="is-num">Produse</th><th class="is-num">Cota de vizualizări</th><th class="is-num">Cota de unități vândute</th><th class="is-num">Venit</th></tr></thead>
                                <tbody>
                                    <tr v-for="(b, i) in data.bands" :key="i">
                                        <td>{{ fmtMoney(b.from) }} – {{ fmtMoney(b.to) }}</td><td class="is-num">{{ b.products }}</td>
                                        <td class="is-num">{{ fmtShare(b.views_share) }}</td><td class="is-num">{{ fmtShare(b.units_share) }}</td><td class="is-num">{{ fmtMoney(b.revenue) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </template>
            </LazySection2>
        </section>
    </section>
</template>

<script setup>
import { ref, computed, watch, defineComponent, h } from 'vue'
import LazySection from './LazySection.vue'
import { fmtPct, fmtShare, fmtMoney, fetchDetail } from './format.js'

const props = defineProps({
    overview: { type: Object, required: true },
    params: { type: Object, required: true },
    selectedId: { type: String, default: null },
    colorOf: { type: Function, required: true },
})
defineEmits(['select'])

const tip = ref(null)
const bandNode = ref(null)
const categoryNodes = computed(() => props.overview.nodes.filter(n => n.dimension === 'category'))
const firstLabel = computed(() => categoryNodes.value[0]?.label ?? 'Prima categorie')
const opps = computed(() => props.overview.matrix.filter(m => m.opportunity).sort((a, b) => b.interest - a.interest))

const quad = computed(() => {
    const m = props.overview.matrix ?? []
    if (!m.length) return { dots: [], labelled: [], cx: 50, cy: 50 }
    const ix = m.map(d => d.interest), cv = m.map(d => d.conversion ?? 0)
    const [x0, x1] = [Math.min(...ix), Math.max(...ix)], [y0, y1] = [Math.min(...cv), Math.max(...cv)]
    const sx = v => 8 + (x1 === x0 ? 0.5 : (v - x0) / (x1 - x0)) * 84
    const sy = v => 84 - (y1 === y0 ? 0.5 : (v - y0) / (y1 - y0)) * 70
    const avg = props.overview.totals.conversion
    const dots = m.map(d => ({
        id: d.id, x: sx(d.interest), y: sy(d.conversion ?? 0), label: d.label, interest: d.interest, conv: fmtPct(d.conversion),
        color: props.colorOf(d.id), aria: `${d.label}: interes ${d.interest}, conversie ${fmtPct(d.conversion)}`,
        weight: d.interest + (d.opportunity ? 100 : 0),
    }))
    return {
        dots, cx: sx((x0 + x1) / 2), cy: sy(typeof avg === 'number' && avg >= y0 && avg <= y1 ? avg : (y0 + y1) / 2),
        labelled: [...dots].sort((a, b) => b.weight - a.weight).slice(0, 4),
    }
})

const LazySection2 = defineComponent({
    props: { params: Object, node: { type: String, default: null } },
    setup(p, { slots }) {
        const data = ref(null), state = ref('loading')
        let req = 0
        const load = async () => {
            const id = ++req
            state.value = 'loading'
            const r = await fetchDetail('pricebands', p.params, p.node)
            if (id !== req) return
            data.value = r
            state.value = r ? 'ok' : 'fail'
        }
        watch(() => [p.params.days, p.params.from, p.params.device, p.params.visitor, p.node], load, { immediate: true })
        return () => state.value === 'loading' && !data.value ? h('div', { class: 'isf-skel__line' })
            : (state.value === 'fail' ? h('p', { class: 'isf-small' }, 'Datele nu au putut fi încărcate acum.') : slots.default?.({ data: data.value }))
    },
})
</script>
