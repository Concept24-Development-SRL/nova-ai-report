<template>
    <section class="isf-sec" aria-label="Cine și de unde">
        <header class="isf-sec__head">
            <h3 class="isf-h3">Cine și de unde</h3>
            <p class="isf-small">Sursele de trafic, noi față de reveniți, mobil față de desktop, orele, județele și limbile. Totul agregat, fără date pe persoană.</p>
        </header>

        <LazySection title="Sursa traficului și campanii" hint="Sesiuni cu interes pe categorii, după sursă / mediu și campanie. Sesiunile fără sursă cunoscută sunt la „necunoscut”." section="sources" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.sources.length" class="isf-small">Nicio sesiune cu interes în perioadă.</p>
                    <template v-else>
                        <p class="isf-small">Sesiuni cu interes: {{ fmtInt(data.interested_sessions) }} · fără sursă cunoscută: <b>{{ fmtShare(data.unknown_share) }}</b></p>
                        <div class="isf-tablewrap">
                            <table class="isf-table">
                                <thead><tr><th>Sursă / mediu</th><th class="is-num">Sesiuni</th><th class="is-num">Cotă</th><th>Interese principale</th></tr></thead>
                                <tbody>
                                    <tr v-for="s in data.sources" :key="s.source + s.medium">
                                        <td>{{ s.source }}<template v-if="s.medium"> / {{ s.medium }}</template></td>
                                        <td class="is-num">{{ fmtInt(s.sessions) }}</td><td class="is-num">{{ fmtShare(s.share) }}</td>
                                        <td>{{ s.interests.map(i => i.label).join(', ') || '–' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <h4 class="isf-h4">Campanii</h4>
                        <p v-if="!data.campaigns.length" class="isf-small">Nicio campanie cu nume (UTM) în perioadă.</p>
                        <div v-else class="isf-tablewrap">
                            <table class="isf-table">
                                <thead><tr><th>Campanie</th><th class="is-num">Sesiuni cu interes</th><th class="is-num">Cost</th><th class="is-num">Cost pe sesiune</th><th>Interese aduse</th></tr></thead>
                                <tbody>
                                    <tr v-for="c in data.campaigns" :key="c.campaign + c.source">
                                        <td>{{ c.campaign }}<small> · {{ c.source }}</small></td>
                                        <td class="is-num">{{ fmtInt(c.sessions) }}</td>
                                        <td class="is-num">{{ c.cost === null ? '–' : fmtMoney(c.cost) }}</td>
                                        <td class="is-num">{{ c.cost_per_session === null ? '–' : fmtNum(c.cost_per_session) + ' lei' }}</td>
                                        <td>{{ c.interests.map(i => i.label).join(', ') || '–' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-if="!data.has_costs" class="isf-small">Costul pe sesiune apare după ce importi costurile campaniilor.</p>
                    </template>
                </template>
            </template>
        </LazySection>

        <LazySection title="Noi față de reveniți, mobil față de desktop" hint="Cotele din sesiunile cu segment cunoscut, pe cele mai mari categorii." section="audience" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.items.length" class="isf-small">Nicio categorie cu interes în perioadă.</p>
                    <div v-else class="isf-tablewrap">
                        <table class="isf-table">
                            <thead><tr><th>Categorie</th><th class="is-num">Noi</th><th class="is-num">Reveniți</th><th class="is-num">Mobil</th><th class="is-num">Desktop</th><th class="is-num">Tabletă</th></tr></thead>
                            <tbody>
                                <tr class="isf-totalrow"><td>Toate categoriile</td>
                                    <td class="is-num">{{ fmtShare(data.overall.visitor.new) }}</td><td class="is-num">{{ fmtShare(data.overall.visitor.returning) }}</td>
                                    <td class="is-num">{{ fmtShare(data.overall.device.mobile) }}</td><td class="is-num">{{ fmtShare(data.overall.device.desktop) }}</td><td class="is-num">{{ fmtShare(data.overall.device.tablet) }}</td></tr>
                                <tr v-for="r in data.items" :key="r.id">
                                    <td>{{ r.label }}</td>
                                    <td class="is-num">{{ fmtShare(r.visitor.new) }}</td><td class="is-num">{{ fmtShare(r.visitor.returning) }}</td>
                                    <td class="is-num">{{ fmtShare(r.device.mobile) }}</td><td class="is-num">{{ fmtShare(r.device.desktop) }}</td><td class="is-num">{{ fmtShare(r.device.tablet) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </template>
        </LazySection>

        <LazySection title="Ziua săptămânii și ora" hint="Sesiuni cu interes pe zi și oră (pentru perioade de cel puțin 30 de zile). Culoarea mai intensă = mai multe sesiuni; atinge sau trece peste o celulă pentru cifre." section="heatmap" :params="params" :node="node">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="data.too_short" class="isf-small">Harta pe ore are sens de la 30 de zile: alege o perioadă mai lungă.</p>
                    <p v-else-if="!data.cells.length" class="isf-small">Nicio sesiune cu interes în perioadă.</p>
                    <div v-else class="isf-heat" @mouseleave="heatTip = null">
                        <div class="isf-heat__hours" aria-hidden="true"><span v-for="h in 24" :key="h">{{ (h - 1) % 3 === 0 ? h - 1 : '' }}</span></div>
                        <div v-for="(d, di) in DAYS" :key="d" class="isf-heat__row">
                            <span class="isf-heat__d">{{ d.slice(0, 3) }}</span>
                            <button
                                v-for="h in 24" :key="h" type="button" class="isf-heat__c" :style="{ opacity: heatOpacity(data, di, h - 1) }"
                                :aria-label="heatText(data, di, h - 1)"
                                @mouseenter="showTip($event, data, di, h - 1)" @focus="showTip($event, data, di, h - 1)" @click="showTip($event, data, di, h - 1)" @blur="heatTip = null"
                            />
                        </div>
                        <div v-if="heatTip" class="isf-heat__tip" :class="{ 'is-left': heatTip.left, 'is-below': heatTip.below }" :style="{ left: heatTip.x + 'px', top: heatTip.y + 'px' }" role="status">
                            <strong>{{ heatTip.title }}</strong>
                            <span v-for="l in heatTip.lines" :key="l">{{ l }}</span>
                        </div>
                    </div>
                </template>
            </template>
        </LazySection>

        <LazySection title="Județe" hint="Interesul pe județ, după localizarea IP a sesiunii, și unde se livrează comenzile." section="region" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <div class="isf-grid-2">
                        <div class="isf-card">
                            <h4 class="isf-h4">Interes pe județ (localizare IP)</h4>
                            <p v-if="!data.geo" class="isf-small">Localizarea sesiunilor nu e activă încă (țara și județul se măsoară de la activarea ei).</p>
                            <p v-else-if="!data.regions.length" class="isf-small">Nicio sesiune cu județ cunoscut în perioadă. Fără localizare: {{ fmtShare(data.unknown_share) }}.</p>
                            <template v-else>
                                <div v-for="r in data.regions" :key="r.region" class="isf-bar">
                                    <span class="isf-bar__l">{{ r.region }}</span>
                                    <span class="isf-bar__t"><i :style="{ width: Math.max(2, r.share * 100) + '%' }" /></span>
                                    <b>{{ fmtShare(r.share) }}</b>
                                    <span class="isf-small isf-bar__s">{{ r.interests.join(', ') }}</span>
                                </div>
                                <p class="isf-small">Necunoscut: <b>{{ fmtShare(data.unknown_share) }}</b> din sesiunile cu interes.</p>
                                <p class="isf-small">{{ data.attribution }}</p>
                            </template>
                        </div>
                        <div class="isf-card">
                            <h4 class="isf-h4">Unde se livrează</h4>
                            <p v-if="!data.shipping.length" class="isf-small">Nicio comandă cu județ de livrare în perioadă.</p>
                            <div v-for="r in data.shipping" :key="r.region" class="isf-bar">
                                <span class="isf-bar__l">{{ r.region }}</span>
                                <span class="isf-bar__t"><i :style="{ width: Math.max(2, r.share * 100) + '%' }" /></span>
                                <b>{{ fmtShare(r.share) }}</b>
                                <span class="isf-small isf-bar__s">{{ fmtInt(r.orders) }} comenzi</span>
                            </div>
                        </div>
                    </div>
                </template>
            </template>
        </LazySection>


    <LazySection v-if="showLanguage" title="Limba vizitatorilor" hint="Cota sesiunilor cu interes pe limba vizitatorului; apare doar când mai mult de o limbă are date." section="language" :params="params" @loaded="d => showLanguage = d?.show !== false">
        <template #default="{ data }">
            <div v-if="data && data.show" class="isf-grid-2">
                <div class="isf-card">
                    <div v-for="l in data.languages" :key="l.lang" class="isf-bar">
                        <span class="isf-bar__l">{{ langName(l.lang) }}</span>
                        <span class="isf-bar__t"><i :style="{ width: Math.max(2, l.share * 100) + '%' }" /></span>
                        <b>{{ fmtShare(l.share) }}</b>
                    </div>
                </div>
                <div class="isf-card">
                    <div v-for="i in data.interests" :key="i.label" class="isf-nr-row">
                        <span>{{ i.label }}</span>
                        <span class="isf-mono">{{ i.languages.map(x => `${langName(x.lang)} ${fmtShare(x.share)}`).join(' · ') }}</span>
                    </div>
                </div>
            </div>
        </template>
    </LazySection>
    </section>
</template>

<script setup>
import { ref } from 'vue'
import LazySection from './LazySection.vue'
import { fmtInt, fmtNum, fmtShare, fmtMoney, langName, DAYS } from './format.js'

const props = defineProps({ params: { type: Object, required: true }, node: { type: String, default: null }, nodeLabel: { type: String, default: '' } })

const showLanguage = ref(true)
const heatTip = ref(null)
const FULL_DAYS = ['luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă', 'duminică']
const hh = h => String(h).padStart(2, '0') + ':00'
const cap = s => s.charAt(0).toUpperCase() + s.slice(1)
const pct1 = v => (v * 100).toFixed(1).replace('.', ',') + '%'
const totalOf = cells => Math.max(1, cells.reduce((a, c) => a + c.sessions, 0))

const heatCell = (data, d, h) => data.cells.find(c => c.d === d && c.h === h) ?? { sessions: 0, orders: 0 }
const nodeCell = (data, d, h) => (data.node_cells ?? []).find(c => c.d === d && c.h === h) ?? { sessions: 0 }
function heatLines(data, d, h) {
    const c = heatCell(data, d, h)
    const lines = [`${fmtInt(c.sessions)} sesiuni cu interes · ${pct1(c.sessions / totalOf(data.cells))} din săptămână`, `${fmtInt(c.orders)} comenzi`]
    if (data.node_cells && props.nodeLabel) {
        const n = nodeCell(data, d, h)
        lines.push(`${props.nodeLabel}: ${fmtInt(n.sessions)} sesiuni · ${pct1(n.sessions / totalOf(data.node_cells))} din săptămâna lui`)
    }
    return lines
}
const heatText = (data, d, h) => `${cap(FULL_DAYS[d])}, ${hh(h)}–${hh((h + 1) % 24)}: ${heatLines(data, d, h).join('; ')}`
function showTip(e, data, d, h) {
    const el = e.currentTarget
    const box = el.closest('.isf-heat')
    const x = el.offsetLeft + el.offsetWidth / 2
    heatTip.value = {
        title: `${cap(FULL_DAYS[d])}, ${hh(h)}–${hh((h + 1) % 24)}`, lines: heatLines(data, d, h),
        x, y: d < 3 ? el.offsetTop + el.offsetHeight + 6 : el.offsetTop - 6, below: d < 3, left: x > (box?.clientWidth ?? 600) * 0.55,
    }
}
const heatOpacity = (data, d, h) => {
    const max = Math.max(1, ...data.cells.map(c => c.sessions))
    const v = heatCell(data, d, h).sessions
    return v ? (0.15 + 0.85 * v / max).toFixed(2) : 0.06
}
</script>
