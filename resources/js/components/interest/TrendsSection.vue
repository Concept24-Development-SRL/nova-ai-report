<template>
    <section class="isf-sec" aria-label="Tendințe">
        <header class="isf-sec__head">
            <h3 class="isf-h3">Tendințe</h3>
            <p class="isf-small">Cota interesului în perioadă față de perioada anterioară de aceeași lungime (zile încheiate).</p>
        </header>
        <p v-if="!overview.trend_ok" class="isf-note">
            Nu arătăm tendințe: {{ overview.totals.previous.sessions < overview.min_sessions
                ? `perioada anterioară are ${fmtInt(overview.totals.previous.sessions)} sesiuni, sub pragul de ${fmtInt(overview.min_sessions)}`
                : `perioada are sub ${fmtInt(overview.min_sessions)} sesiuni` }}.
        </p>
        <div class="isf-lists" :class="{ 'is-busy': busy }">
            <section class="isf-card" aria-label="Interes în creștere">
                <h4 class="isf-h4">Urcă</h4>
                <p v-if="!rising.length" class="isf-small">Nicio creștere notabilă în perioada aleasă.</p>
                <ul v-else class="isf-trendlist">
                    <li v-for="r in rising" :key="r.id">
                        <button type="button" class="isf-trendrow" @click="$emit('select', r.id)">
                            <span class="isf-trendrow__l">{{ r.label }}</span>
                            <svg viewBox="0 0 80 24" width="80" height="24" aria-hidden="true"><path :d="sparkPath(r.weekly, 80, 24)" fill="none" stroke="var(--isf-up)" stroke-width="1.6" /></svg>
                            <span class="isf-trend is-up">{{ fmtSigned(r.trend) }}</span>
                        </button>
                    </li>
                </ul>
            </section>
            <section class="isf-card" aria-label="Interes în scădere">
                <h4 class="isf-h4">Coboară</h4>
                <p v-if="!falling.length" class="isf-small">Nicio scădere notabilă în perioada aleasă.</p>
                <ul v-else class="isf-trendlist">
                    <li v-for="r in falling" :key="r.id">
                        <button type="button" class="isf-trendrow" :disabled="r.dropped && !hasNode(r.id)" @click="$emit('select', r.id)">
                            <span class="isf-trendrow__l">{{ r.label }}<small v-if="r.dropped"> · a ieșit din top</small></span>
                            <svg viewBox="0 0 80 24" width="80" height="24" aria-hidden="true"><path :d="sparkPath(r.weekly, 80, 24)" fill="none" stroke="var(--isf-down)" stroke-width="1.6" /></svg>
                            <span class="isf-trend is-down">{{ fmtSigned(r.trend) }}</span>
                        </button>
                    </li>
                </ul>
            </section>
            <section v-if="!compact" class="isf-card" aria-label="Interese noi">
                <h4 class="isf-h4">Nou</h4>
                <p v-if="!fresh.length" class="isf-small">{{ overview.trend_ok ? 'Niciun interes nou în top față de perioada anterioară.' : 'Apare când ambele perioade depășesc pragul de sesiuni.' }}</p>
                <ul v-else class="isf-trendlist">
                    <li v-for="n in fresh" :key="n.id">
                        <button type="button" class="isf-trendrow" @click="$emit('select', n.id)">
                            <span class="isf-trendrow__l">{{ n.label }}</span>
                            <span class="isf-mono">{{ dimLabel(n.dimension) }} · interes {{ n.interest }}</span>
                        </button>
                    </li>
                </ul>
            </section>
            <section v-if="!compact" class="isf-card" aria-label="Interes stins">
                <h4 class="isf-h4">Interes stins</h4>
                <p v-if="!overview.faded.length" class="isf-small">{{ overview.trend_ok ? 'Niciun interes din topul perioadei anterioare nu a ieșit din top.' : 'Apare când ambele perioade depășesc pragul de sesiuni.' }}</p>
                <ul v-else class="isf-trendlist">
                    <li v-for="n in overview.faded" :key="n.id" class="isf-fadedrow">
                        <span class="isf-trendrow__l">{{ n.label }}</span>
                        <span class="isf-mono">{{ dimLabel(n.dimension) }} · cota {{ fmtPct(n.previous_share) }} → {{ fmtSigned(n.trend) }}</span>
                    </li>
                </ul>
            </section>
        </div>

        <section v-if="!compact" class="isf-card" aria-label="Sezonier">
            <h4 class="isf-h4">Sezonier</h4>
            <p v-if="streaks.length" class="isf-small">Cresc de mai multe săptămâni la rând:</p>
            <div v-if="streaks.length" class="isf-rel__list">
                <button v-for="n in streaks" :key="n.id" type="button" class="isf-chip isf-chip--sm" @click="$emit('select', n.id)">{{ n.label }} · {{ n.rising_weeks }} săpt.</button>
            </div>
            <p v-else class="isf-small">Niciun interes nu crește de 3 săptămâni la rând.</p>
            <p class="isf-small">
                <template v-if="overview.seasonal.ready">Comparația cu aceeași perioadă de acum un an apare ca linie punctată în graficul fiecărui interes.</template>
                <template v-else>Comparația cu anul trecut: date insuficiente. Trebuie cel puțin 12 luni de istoric; acum sunt {{ overview.seasonal.history_days }} de zile.</template>
            </p>
        </section>
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { fmtInt, fmtPct, fmtSigned, dimLabel, sparkPath } from './format.js'

const props = defineProps({ overview: { type: Object, required: true }, busy: Boolean, compact: Boolean })
defineEmits(['select'])

const lim = computed(() => (props.compact ? 3 : 5))
const rising = computed(() => (props.overview.rising ?? []).slice(0, lim.value))
const falling = computed(() => (props.overview.falling ?? []).slice(0, lim.value))
const fresh = computed(() => (props.overview.trend_ok ? props.overview.nodes.filter(n => n.trend_status === 'new') : []).slice(0, 8))
const streaks = computed(() => props.overview.nodes.filter(n => n.rising_weeks >= 3).sort((a, b) => b.rising_weeks - a.rising_weeks).slice(0, 8))
const hasNode = id => props.overview.nodes.some(n => n.id === id)
</script>
