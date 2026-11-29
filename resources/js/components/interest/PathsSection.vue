<template>
    <section class="isf-sec" aria-label="Drumuri și perechi">
        <header class="isf-sec__head">
            <h3 class="isf-h3">Drumuri și perechi</h3>
            <p class="isf-small">Ce urmează după un interes, ce se cumpără împreună și ce rămâne în coșuri neterminate.</p>
        </header>

        <LazySection title="Drumuri între categorii" hint="Din sesiunile cu categoria din stânga, cota care trece apoi la categoria din dreapta (în ordinea primei vizite)." section="paths" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.items.length" class="isf-small">Niciun drum cu cel puțin {{ data.min_sessions }} sesiuni pe pereche în perioadă.</p>
                    <div v-else class="isf-paths">
                        <div v-for="p in data.items" :key="p.id" class="isf-path">
                            <button type="button" class="isf-chip isf-chip--sm" @click="$emit('select', p.id)">{{ p.label }}</button>
                            <span class="isf-path__arrow" aria-hidden="true">→</span>
                            <span class="isf-path__next"><span v-for="n in p.next" :key="n.id" class="isf-path__pair">{{ n.label }} <b>{{ fmtShare(n.share) }}</b></span></span>
                            <span class="isf-small">din {{ fmtInt(p.sessions) }} sesiuni</span>
                        </div>
                    </div>
                    <h4 class="isf-h4">După ce cumpără dintr-o categorie, cumpără din alta</h4>
                    <p v-if="!data.bought_after.items.length" class="isf-small">Nicio pereche cu cel puțin {{ data.bought_after.min_buyers }} cumpărători (comenzi succesive ale aceluiași cont, ultimele 12 luni).</p>
                    <ul v-else class="isf-nr">
                        <li v-for="(b, i) in data.bought_after.items" :key="i"><span>{{ b.a }} → {{ b.b }}</span><span class="isf-mono">{{ fmtInt(b.buyers) }} cumpărători</span></li>
                    </ul>
                </template>
            </template>
        </LazySection>

        <LazySection title="Cumpărate împreună" hint="Produse din aceeași comandă, fără perechile structurale (un pachet și produsele din el)." section="together" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.items.length" class="isf-small">Nicio pereche în cel puțin {{ data.min_orders }} comenzi din perioadă.</p>
                    <ul v-else class="isf-nr">
                        <li v-for="(p, i) in data.items" :key="i">
                            <span><a v-if="p.a_url" :href="p.a_url">{{ p.a }}</a><template v-else>{{ p.a }}</template> + <a v-if="p.b_url" :href="p.b_url">{{ p.b }}</a><template v-else>{{ p.b }}</template></span>
                            <span class="isf-mono">{{ fmtInt(p.orders) }} comenzi</span>
                        </li>
                    </ul>
                </template>
            </template>
        </LazySection>

        <LazySection title="Coș început și neterminat" hint="Interesele rămase în coșuri la care sesiunea nu s-a încheiat cu o comandă, cu valoarea estimată a produselor adăugate." section="carts" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.items.length" class="isf-small">Niciun coș început și neterminat în perioadă.</p>
                    <div v-else class="isf-tablewrap">
                        <table class="isf-table">
                            <thead><tr><th>Categorie</th><th class="is-num">Sesiuni cu coș</th><th class="is-num">Rămase neterminate</th><th class="is-num">Cotă</th><th class="is-num">Valoare estimată</th></tr></thead>
                            <tbody>
                                <tr v-for="c in data.items" :key="c.id" class="isf-clickrow" @click="$emit('select', c.id)">
                                    <td>{{ c.label }}</td><td class="is-num">{{ fmtInt(c.carts) }}</td><td class="is-num">{{ fmtInt(c.open) }}</td>
                                    <td class="is-num">{{ fmtShare(c.share) }}</td><td class="is-num">{{ fmtMoney(c.value) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="isf-small">Valoarea e estimativă: suma produselor adăugate în coș, în sesiunile fără comandă.</p>
                </template>
            </template>
        </LazySection>

        <LazySection title="Semnale ale paginilor" hint="Pentru interesele cu atenție mare și conversie mică: indicii din comportamentul pe paginile lor. Sunt indicii, nu verdicte." section="signals" :params="params">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.items.length" class="isf-small">Niciun interes cu atenție mare și conversie sub media magazinului în perioadă.</p>
                    <div v-else class="isf-tablewrap">
                        <table class="isf-table">
                            <thead><tr><th>Interes</th><th class="is-num">Vizualizări de pagină</th><th class="is-num">Clickuri furioase / 100</th><th class="is-num">Defilare 75%</th><th class="is-num">Timp (s)</th><th>Indiciu</th></tr></thead>
                            <tbody>
                                <tr v-for="i in data.items" :key="i.id" class="isf-clickrow" @click="$emit('select', i.id)">
                                    <td>{{ i.label }}</td><td class="is-num">{{ fmtInt(i.views) }}</td>
                                    <template v-if="i.enough">
                                        <td class="is-num">{{ fmtNum(i.metrics.rage_per_100) }}</td><td class="is-num">{{ i.metrics.scroll_rate === null ? '–' : fmtShare(i.metrics.scroll_rate) }}</td><td class="is-num">{{ fmtNum(i.metrics.seconds) }}</td>
                                        <td>{{ i.hints.length ? i.hints.map(h => HINTS[h]).join('; ') : 'nimic ieșit din comun' }}</td>
                                    </template>
                                    <td v-else colspan="4" class="isf-small">Prea puține vizualizări (sub {{ data.min_views }}) pentru un indiciu.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="data.average" class="isf-small">Media paginilor de produs și categorie: {{ fmtNum(data.average.rage_per_100) }} clickuri furioase la 100 de vizualizări, defilare 75% la {{ data.average.scroll_rate === null ? '–' : fmtShare(data.average.scroll_rate) }}, {{ fmtNum(data.average.seconds) }} s pe pagină.</p>
                </template>
            </template>
        </LazySection>
    </section>
</template>

<script setup>
import LazySection from './LazySection.vue'
import { fmtInt, fmtNum, fmtShare, fmtMoney } from './format.js'

defineProps({ params: { type: Object, required: true } })
defineEmits(['select'])

const HINTS = { rage: 'mai multe clickuri furioase decât media', scroll: 'defilare sub medie', time: 'timp petrecut sub medie' }
</script>
