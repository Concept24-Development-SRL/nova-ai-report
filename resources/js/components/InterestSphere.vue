<template>
    <div class="isf" :class="{ 'isf--compact': compact }">
        <KpiUnavailable v-if="unavailable" />
        <template v-else>
            <header class="isf-head">
                <div class="isf-head__title">
                    <span class="isf-eyebrow"><span class="isf-dot" />Analist BI · Interese</span>
                    <h2 v-if="!compact" class="isf-h1">Sfera interesului</h2>
                    <p v-if="!compact" class="isf-sub">Ce îi atrage pe vizitatori acum, ce crește, ce scade și ce propune Atlas să faci.</p>
                </div>
                <div class="isf-filters">
                    <div class="isf-seg" role="group" aria-label="Perioada">
                        <button
                            v-for="p in periods" :key="p" type="button" class="isf-pill"
                            :aria-pressed="String(days === p)" :class="{ 'is-on': days === p }" @click="days = p"
                        >{{ p }} zile</button>
                    </div>
                    <div class="isf-chips" role="group" aria-label="Segment">
                        <button
                            v-for="s in segments" :key="s.key" type="button" class="isf-chip"
                            :aria-pressed="String(segment === s.key)" :class="{ 'is-on': segment === s.key }" @click="segment = s.key"
                        >{{ s.label }}</button>
                    </div>
                </div>
            </header>

            <form v-if="canAsk && !compact" class="isf-ask" @submit.prevent="submitAsk">
                <span class="isf-orb" aria-hidden="true" />
                <label for="isf-ask-input" class="isf-sr">Întreabă Atlas despre interese</label>
                <input id="isf-ask-input" v-model="question" type="text" placeholder="Întreabă Atlas: ce interese cresc pe mobil săptămâna asta?">
                <button type="submit" class="isf-btn">Întreabă</button>
            </form>

            <div v-if="error" class="isf-state isf-state--error" role="alert">
                <p>Nu am putut încărca interesele. {{ error }}</p>
                <button type="button" class="isf-btn" @click="load">Încearcă din nou</button>
            </div>

            <div v-else-if="loading && !data" class="isf-skel" aria-busy="true" aria-label="Se încarcă">
                <div class="isf-skel__tiles"><span v-for="i in 4" :key="i" /></div>
                <div class="isf-skel__sphere" />
            </div>

            <div v-else-if="data && !data.enough_data" class="isf-state" role="status">
                <span class="isf-orb isf-orb--lg" aria-hidden="true" />
                <p>Sfera se umple când există cel puțin 20 de sesiuni în perioadă; datele vin din evenimentele măsurate pe site, agregate zilnic.</p>
            </div>

            <template v-else-if="data">
                <section class="isf-tiles" aria-label="Indicatori" :class="{ 'is-busy': loading }">
                    <div v-for="k in tiles" :key="k.label" class="isf-tile">
                        <span class="isf-tile__l">{{ k.label }}</span>
                        <span class="isf-tile__v">{{ k.value }}</span>
                    </div>
                </section>

                <div class="isf-main" :class="{ 'is-busy': loading }">
                    <section class="isf-stage" aria-label="Sfera interesului" ref="stage">
                        <div class="isf-stage__top">
                            <span class="isf-mono">Trage ca s-o rotești · click pe un interes</span>
                            <div class="isf-legend">
                                <span><i class="isf-lg-up" />în creștere</span>
                                <span><i class="isf-lg-flat" />stabil</span>
                                <span><i class="isf-lg-down" />în scădere</span>
                                <span><i class="isf-ring" />nou</span>
                                <span><i class="isf-size" />mărime = interes</span>
                            </div>
                        </div>
                        <canvas
                            ref="canvas" class="isf-canvas" role="img"
                            aria-label="Sfera intereselor: categorii, atribute și branduri; mărimea arată interesul, culoarea tendința"
                            @pointerdown="onDown" @pointermove="onMove" @pointerup="onUp" @pointercancel="onLeave" @pointerleave="onLeave"
                        />
                        <div v-if="tip" class="isf-tip" :style="{ left: tip.x + 14 + 'px', top: tip.y + 14 + 'px' }">
                            <strong>{{ tip.node.label }}</strong>
                            <span>{{ dimLabel(tip.node.dimension) }} · interes {{ tip.node.interest }} · <b :class="trendClass(tip.node)">{{ fmtTrend(tip.node) }}</b></span>
                        </div>
                        <div class="isf-stage__bottom">
                            <span>● mari: categorii</span><span>● medii: atribute</span><span>● mici: branduri</span><span>arce: interese care apar împreună</span>
                        </div>
                        <ul class="isf-sr" aria-label="Lista intereselor">
                            <li v-for="n in nodes" :key="n.id">{{ n.label }}, {{ dimLabel(n.dimension) }}, {{ fmtTrend(n) }}</li>
                        </ul>
                    </section>

                    <aside class="isf-side" aria-label="Detaliu și Atlas">
                        <div v-if="sel" class="isf-card">
                            <div class="isf-row">
                                <h3 class="isf-h2">{{ sel.label }}</h3>
                                <span :class="['isf-trend', trendClass(sel)]">{{ fmtTrend(sel) }}</span>
                            </div>
                            <span class="isf-mono">{{ capital(dimLabel(sel.dimension)) }} · ultimele {{ days }} zile</span>
                            <svg viewBox="0 0 300 64" width="100%" height="64" role="img" aria-label="Evoluția interesului pe ultimele 12 săptămâni" preserveAspectRatio="none">
                                <path :d="sparkPath(sel.weekly, 300, 64, true)" :fill="rgba(sel, 0.12)" stroke="none" />
                                <path :d="sparkPath(sel.weekly, 300, 64)" fill="none" :stroke="rgba(sel, 1)" stroke-width="2" stroke-linejoin="round" />
                            </svg>
                            <div class="isf-stats">
                                <div><span>Sesiuni</span><b>{{ fmtInt(sel.sessions) }}</b></div>
                                <div><span>Vizitatori</span><b>{{ fmtInt(sel.visitors) }}</b></div>
                                <div><span>Conversie</span><b>{{ fmtPct(sel.conversion) }}</b></div>
                            </div>
                            <div v-if="related.length" class="isf-rel">
                                <span class="isf-small">Apare împreună cu</span>
                                <div class="isf-rel__list">
                                    <button v-for="r in related" :key="r.id" type="button" class="isf-chip isf-chip--sm" @click="select(r.id)">{{ r.label }}</button>
                                </div>
                            </div>
                            <a v-if="sel.url" :href="sel.url" class="isf-link">Deschide în CMS</a>
                        </div>

                        <div v-if="insights.length" class="isf-insights">
                            <h3 class="isf-h3">Atlas a observat</h3>
                            <article v-for="(i, ix) in insights" :key="ix" class="isf-insight">
                                <strong>{{ i.title }}</strong>
                                <p>{{ i.detail }}</p>
                                <div class="isf-insight__act">
                                    <button v-if="canAsk && i.prompt" type="button" class="isf-btn" @click="ask(i.prompt)">Întreabă Atlas</button>
                                    <a v-if="i.url" :href="i.url" class="isf-link">Deschide în CMS</a>
                                </div>
                            </article>
                        </div>
                    </aside>
                </div>

                <div class="isf-lists" :class="{ 'is-busy': loading }">
                    <section class="isf-card" aria-label="Interes în creștere">
                        <h3 class="isf-h3">Interes în creștere</h3>
                        <p v-if="!rising.length" class="isf-small">Nicio creștere notabilă în perioada aleasă.</p>
                        <ul v-else class="isf-trendlist">
                            <li v-for="r in rising" :key="r.id">
                                <button type="button" class="isf-trendrow" @click="select(r.id)">
                                    <span class="isf-trendrow__l">{{ r.label }}</span>
                                    <svg viewBox="0 0 80 24" width="80" height="24" aria-hidden="true"><path :d="sparkPath(r.weekly, 80, 24)" fill="none" :stroke="`rgb(${pal.up.join(',')})`" stroke-width="1.6" /></svg>
                                    <span class="isf-trend is-up">{{ fmtSigned(r.trend) }}</span>
                                </button>
                            </li>
                        </ul>
                    </section>
                    <section class="isf-card" aria-label="Interes în scădere">
                        <h3 class="isf-h3">Interes în scădere</h3>
                        <p v-if="!falling.length" class="isf-small">Nicio scădere notabilă în perioada aleasă.</p>
                        <ul v-else class="isf-trendlist">
                            <li v-for="r in falling" :key="r.id">
                                <button type="button" class="isf-trendrow" @click="select(r.id)">
                                    <span class="isf-trendrow__l">{{ r.label }}</span>
                                    <svg viewBox="0 0 80 24" width="80" height="24" aria-hidden="true"><path :d="sparkPath(r.weekly, 80, 24)" fill="none" :stroke="`rgb(${pal.down.join(',')})`" stroke-width="1.6" /></svg>
                                    <span class="isf-trend is-down">{{ fmtSigned(r.trend) }}</span>
                                </button>
                            </li>
                        </ul>
                    </section>
                    <section v-if="!compact" class="isf-card" aria-label="Căutări fără rezultat">
                        <h3 class="isf-h3">Căutări fără rezultat</h3>
                        <p v-if="!noResults.length" class="isf-small">Nicio căutare fără rezultat în perioadă.</p>
                        <ul v-else class="isf-nr">
                            <li v-for="n in noResults" :key="n.term">
                                <span>{{ n.term }}</span>
                                <span class="isf-mono">{{ fmtInt(n.searches) }} căutări<template v-if="n.trend !== null && n.trend !== undefined"> · <b :class="n.trend >= 10 ? 'is-up' : (n.trend <= -10 ? 'is-down' : '')">{{ fmtSigned(n.trend) }}</b></template></span>
                            </li>
                        </ul>
                    </section>
                </div>

                <section v-if="!compact && quad.dots.length" class="isf-card isf-matrix" aria-label="Interes față de conversie">
                    <h3 class="isf-h3">Interes față de conversie</h3>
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
                            :aria-label="d.aria" @click="select(d.id)"
                            @mouseenter="quadTip = d" @mouseleave="quadTip = null" @focus="quadTip = d" @blur="quadTip = null"
                        />
                        <span v-if="quadTip" class="isf-qtip" :class="{ 'is-left': quadTip.x > 70, 'is-below': quadTip.y < 22 }" :style="{ left: quadTip.x + '%', top: quadTip.y + '%' }" aria-hidden="true">
                            <strong>{{ quadTip.label }}</strong>
                            <span>interes {{ quadTip.interest }} · conversie {{ quadTip.conv }}</span>
                        </span>
                        <span class="isf-quad__x">interes →</span>
                        <span class="isf-quad__y">conversie →</span>
                    </div>
                </section>
            </template>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import KpiUnavailable from './KpiUnavailable.vue'

const props = defineProps({ compact: { type: Boolean, default: false } })

const periods = [7, 30, 90]
const segments = [
    { key: 'all', label: 'Toate', device: 'all', visitor: 'all' },
    { key: 'mobile', label: 'Mobil', device: 'mobile', visitor: 'all' },
    { key: 'new', label: 'Noi', device: 'all', visitor: 'new' },
    { key: 'returning', label: 'Reveniți', device: 'all', visitor: 'returning' },
]

const days = ref(30)
const segment = ref('all')
const data = ref(null)
const loading = ref(true)
const error = ref('')
const unavailable = ref(false)
const selectedId = ref(null)
const hoverId = ref(null)
const tip = ref(null)
const question = ref('')
const canvas = ref(null)
const stage = ref(null)

const hasAtlas = () => typeof window !== 'undefined' && !!window.C24VoiceAssistant && typeof window.C24VoiceAssistant.ask === 'function'
const canAsk = ref(hasAtlas())

const nodes = computed(() => data.value?.nodes ?? [])
const insights = computed(() => (data.value?.insights ?? []).slice(0, props.compact ? 2 : 6))
const rising = computed(() => (data.value?.rising ?? []).slice(0, 5))
const falling = computed(() => (data.value?.falling ?? []).slice(0, 5))
const noResults = computed(() => (data.value?.no_results ?? []).slice(0, 8))
const byId = computed(() => Object.fromEntries(nodes.value.map(n => [n.id, n])))
const sel = computed(() => byId.value[selectedId.value] ?? null)
const related = computed(() => {
    if (!sel.value) return []
    const out = []
    ;(data.value?.links ?? []).forEach(l => {
        const other = l.a === sel.value.id ? l.b : (l.b === sel.value.id ? l.a : null)
        if (other && byId.value[other]) out.push({ ...byId.value[other], w: l.sessions })
    })
    return out.sort((a, b) => b.w - a.w).slice(0, 8)
})

const tiles = computed(() => {
    const t = data.value?.totals ?? {}
    return [
        { label: 'SESIUNI', value: fmtInt(t.sessions) },
        { label: 'VIZITATORI', value: fmtInt(t.visitors) },
        { label: 'CONVERSIE', value: fmtPct(t.conversion) },
        { label: 'CĂUTĂRI FĂRĂ REZULTAT', value: fmtInt(t.no_results) },
    ]
})

/* ---------- formatting ---------- */
const nf = new Intl.NumberFormat('ro-RO')
const fmtInt = v => (v === null || v === undefined ? '–' : nf.format(Math.round(v)))
const fmtPct = v => (v === null || v === undefined ? '–' : (v * 100).toFixed(2).replace('.', ',') + '%')
const fmtSigned = v => (v === null || v === undefined ? '–' : (v > 0 ? '+' : (v < 0 ? '−' : '')) + Math.abs(Math.round(v)) + '%')
const fmtTrend = n => (n.trend_status === 'new' ? 'nou' : fmtSigned(n.trend))
const dimLabel = d => ({ category: 'categorie', attribute_value: 'atribut', brand: 'brand' }[d] ?? d)
const capital = s => s.charAt(0).toUpperCase() + s.slice(1)
const trendClass = n => ({ up: 'is-up', down: 'is-down' }[n.trend_status] ?? '')
/* Paleta temei Nova (clasa `dark` pe <html>): nodurile, arcele și etichetele de pe canvas urmează tema, ca restul cardului. */
const PALETTES = {
    light: { up: [217, 119, 6], down: [37, 99, 235], flat: [100, 116, 139], halo: [37, 99, 235], dust: [71, 85, 105], dustMax: 0.32, ground: [37, 99, 235],
        link: [100, 116, 139], linkOn: [217, 119, 6], ring: [51, 65, 85], sel: '#0F172A', label: [15, 23, 42], labelHalo: 'rgba(255,255,255,0.9)' },
    dark: { up: [245, 165, 36], down: [78, 168, 255], flat: [201, 214, 234], halo: [78, 168, 255], dust: [140, 180, 255], dustMax: 0.28, ground: [78, 168, 255],
        link: [120, 160, 230], linkOn: [245, 197, 107], ring: [230, 237, 247], sel: '#F2F6FC', label: [230, 237, 247], labelHalo: 'rgba(7,12,23,0.85)' },
}
const isDark = () => document.documentElement.classList.contains('dark')
const dark = ref(typeof document !== 'undefined' && isDark())
const pal = computed(() => (dark.value ? PALETTES.dark : PALETTES.light))
let themeObserver = null
const rgbOf = n => ({ up: pal.value.up, down: pal.value.down }[n.trend_status] ?? pal.value.flat)
const rgba = (n, a) => `rgba(${rgbOf(n).join(',')},${a})`

function sparkPath(arr, w, h, area = false) {
    const pts = (arr && arr.length > 1 ? arr : [0, 0]).map(Number)
    const mn = Math.min(...pts), mx = Math.max(...pts), sp = mx - mn || 1
    const d = pts.map((v, i) => `${i ? 'L' : 'M'}${(i * w / (pts.length - 1)).toFixed(1)} ${(h - 3 - (v - mn) / sp * (h - 6)).toFixed(1)}`).join(' ')
    return area ? `${d} L${w} ${h} L0 ${h} Z` : d
}

/* ---------- data ---------- */
let reqId = 0
async function load() {
    const id = ++reqId
    loading.value = true
    error.value = ''
    const seg = segments.find(s => s.key === segment.value)
    try {
        const r = await Nova.request().get('/nova-vendor/nova-ai-report/kpi/interests', {
            params: { days: days.value, device: seg.device, visitor: seg.visitor },
        })
        if (id !== reqId) return
        if (r.data?.available === false) { unavailable.value = true; return }
        data.value = r.data
        layout()
        if (!selectedId.value || !byId.value[selectedId.value]) selectedId.value = nodes.value[0]?.id ?? null
    } catch (e) {
        if (id !== reqId) return
        const st = e?.response?.status
        if (st === 404 || st === 503) { unavailable.value = true } else { error.value = e?.response?.data?.message ?? '' }
    } finally {
        if (id === reqId) loading.value = false
    }
}
watch([days, segment], load)

function select(id) { selectedId.value = id }

/* ---------- Atlas ---------- */
function ask(q) { if (hasAtlas() && q) window.C24VoiceAssistant.ask(q) }
function submitAsk() { const q = question.value.trim(); if (q) { ask(q); question.value = '' } }

/* ---------- quadrant ---------- */
const quadTip = ref(null)
const quad = computed(() => {
    const m = data.value?.matrix ?? []
    if (!m.length) return { dots: [], cx: 50, cy: 50 }
    const ix = m.map(d => d.interest), cv = m.map(d => d.conversion ?? 0)
    const [x0, x1] = [Math.min(...ix), Math.max(...ix)], [y0, y1] = [Math.min(...cv), Math.max(...cv)]
    // margini lăsate pentru etichetele colțurilor (sus și jos), ca punctele extreme să nu le acopere
    const sx = v => 8 + (x1 === x0 ? 0.5 : (v - x0) / (x1 - x0)) * 84
    const sy = v => 84 - (y1 === y0 ? 0.5 : (v - y0) / (y1 - y0)) * 70
    const avgConv = data.value?.totals?.conversion
    const cx = sx((x0 + x1) / 2)
    const cy = sy(typeof avgConv === 'number' && avgConv >= y0 && avgConv <= y1 ? avgConv : (y0 + y1) / 2)
    return {
        cx, cy,
        dots: m.map(d => {
            const n = byId.value[d.id]
            return {
                id: d.id, x: sx(d.interest), y: sy(d.conversion ?? 0), label: d.label, interest: d.interest, conv: fmtPct(d.conversion),
                color: n ? rgba(n, 1) : `rgb(${pal.value.flat.join(',')})`,
                aria: `${d.label}: interes ${d.interest}, conversie ${fmtPct(d.conversion)}`,
            }
        }),
    }
})

/* ---------- sphere layout ---------- */
const GOLDEN = Math.PI * (3 - Math.sqrt(5))
function layout() {
    let seed = 7
    const rnd = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647 }
    const norm = c => { const l = Math.hypot(c[0], c[1], c[2]) || 1; return [c[0] / l, c[1] / l, c[2] / l] }
    const ns = nodes.value
    const cats = ns.filter(n => n.dimension === 'category')
    cats.forEach((n, i) => {
        const y = 1 - (i + 0.5) / cats.length * 2, r = Math.sqrt(1 - y * y), th = GOLDEN * i * 1.7
        n.p = [Math.cos(th) * r, y * 0.86, Math.sin(th) * r]
    })
    const links = data.value?.links ?? []
    const others = ns.filter(n => n.dimension !== 'category')
    others.forEach((n, i) => {
        const anchors = []
        links.forEach(l => {
            const o = l.a === n.id ? l.b : (l.b === n.id ? l.a : null)
            const on = o && ns.find(x => x.id === o)
            if (on && on.dimension === 'category' && on.p) anchors.push(on.p)
        })
        if (anchors.length) {
            const c = [0, 0, 0]
            anchors.forEach(p => { c[0] += p[0]; c[1] += p[1]; c[2] += p[2] })
            n.p = norm(c.map(v => v / anchors.length + (rnd() - 0.5) * 0.55))
        } else {
            const y = 1 - (i + 0.5) / Math.max(1, others.length) * 2, r = Math.sqrt(1 - y * y), th = GOLDEN * i * 2.3 + 1
            n.p = [Math.cos(th) * r, y, Math.sin(th) * r]
        }
    })
}

const dust = (() => {
    const out = []
    for (let i = 0; i < 700; i++) { const y = 1 - (i + 0.5) / 700 * 2, r = Math.sqrt(1 - y * y), t = GOLDEN * i; out.push([Math.cos(t) * r, y, Math.sin(t) * r]) }
    return out
})()

/* ---------- canvas ---------- */
let raf = 0, rotY = 0.6, rotX = -0.32, drag = null, proj = [], visible = true, tabVisible = true, io = null, running = false
const t0 = Date.now()
const reduceMq = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null

function draw() {
    const cv = canvas.value
    if (!cv || !data.value) return
    const w = cv.clientWidth, h = cv.clientHeight, dpr = window.devicePixelRatio || 1
    if (!w || !h) return
    if (cv.width !== Math.round(w * dpr) || cv.height !== Math.round(h * dpr)) { cv.width = Math.round(w * dpr); cv.height = Math.round(h * dpr) }
    const ctx = cv.getContext('2d')
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
    ctx.clearRect(0, 0, w, h)
    const reduce = !!reduceMq?.matches
    if (!drag && !hoverId.value && !reduce) rotY += 0.0022
    const R = Math.min(w, h) * 0.36, cx = w / 2, cy = h / 2 + 6, fov = 3.2
    const cY = Math.cos(rotY), sY = Math.sin(rotY), cX = Math.cos(rotX), sX = Math.sin(rotX)
    const project = p => {
        const x = p[0] * cY + p[2] * sY
        let z = -p[0] * sY + p[2] * cY
        const y = p[1] * cX - z * sX
        z = p[1] * sX + z * cX
        const s = fov / (fov - z)
        return { x: cx + x * R * s, y: cy + y * R * s, z, s }
    }
    const halo = ctx.createRadialGradient(cx, cy, R * 0.2, cx, cy, R * 1.25)
    const C = pal.value
    halo.addColorStop(0, `rgba(${C.halo.join(',')},0.10)`); halo.addColorStop(1, `rgba(${C.halo.join(',')},0)`)
    ctx.fillStyle = halo; ctx.beginPath(); ctx.arc(cx, cy, R * 1.25, 0, Math.PI * 2); ctx.fill()
    for (let i = 0; i < dust.length; i++) {
        const q = project(dust[i]), a = 0.05 + C.dustMax * (q.z + 1) / 2
        ctx.fillStyle = `rgba(${C.dust.join(',')},${a.toFixed(3)})`; ctx.fillRect(q.x, q.y, 1.3 * q.s, 1.3 * q.s)
    }
    ctx.strokeStyle = `rgba(${C.ground.join(',')},0.14)`; ctx.lineWidth = 1
    ctx.beginPath(); ctx.ellipse(cx, cy + R * 0.92, R * 0.95, R * 0.16, 0, 0, Math.PI * 2); ctx.stroke()

    const P = {}
    nodes.value.forEach(n => { if (n.p) P[n.id] = project(n.p) })
    const sid = selectedId.value, hov = hoverId.value
    ;(data.value.links ?? []).forEach(l => {
        const a = P[l.a], b = P[l.b]
        if (!a || !b) return
        const on = sid === l.a || sid === l.b || hov === l.a || hov === l.b
        const depth = ((a.z + b.z) / 2 + 1) / 2, mx = (a.x + b.x) / 2, my = (a.y + b.y) / 2, k = 0.18
        ctx.strokeStyle = on ? `rgba(${C.linkOn.join(',')},${(0.35 + 0.5 * depth).toFixed(3)})` : `rgba(${C.link.join(',')},${(0.07 + 0.2 * depth).toFixed(3)})`
        ctx.lineWidth = on ? 1.6 : 1
        ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.quadraticCurveTo(mx + (mx - cx) * k, my + (my - cy) * k, b.x, b.y); ctx.stroke()
    })

    const t = (Date.now() - t0) / 1000
    const order = nodes.value.filter(n => P[n.id]).sort((a, b) => P[a.id].z - P[b.id].z)
    proj = []
    const labels = []
    order.forEach(n => {
        const q = P[n.id], c = rgbOf(n), depth = (q.z + 1) / 2, cat = n.dimension === 'category'
        const base = cat ? 7 : (n.dimension === 'brand' ? 3.5 : 4)
        const r = (base + n.interest * (cat ? 0.16 : 0.1)) * q.s
        const alpha = 0.35 + 0.65 * depth, rgb = c.join(',')
        const g = ctx.createRadialGradient(q.x, q.y, 0, q.x, q.y, r * 3)
        g.addColorStop(0, `rgba(${rgb},${(0.45 * alpha).toFixed(3)})`); g.addColorStop(1, `rgba(${rgb},0)`)
        ctx.fillStyle = g; ctx.beginPath(); ctx.arc(q.x, q.y, r * 3, 0, Math.PI * 2); ctx.fill()
        if (n.trend !== null && n.trend >= 25 && !reduce) {
            const ph = (t * 0.8 + n.interest / 50) % 1
            ctx.strokeStyle = `rgba(${C.up.join(',')},${((1 - ph) * 0.6 * alpha).toFixed(3)})`; ctx.lineWidth = 1.4
            ctx.beginPath(); ctx.arc(q.x, q.y, r + ph * r * 2.4, 0, Math.PI * 2); ctx.stroke()
        }
        ctx.fillStyle = `rgba(${rgb},${alpha.toFixed(3)})`; ctx.beginPath(); ctx.arc(q.x, q.y, r, 0, Math.PI * 2); ctx.fill()
        if (n.trend_status === 'new') {
            ctx.save(); ctx.setLineDash([3, 3]); ctx.strokeStyle = `rgba(${C.ring.join(',')},${alpha.toFixed(3)})`; ctx.lineWidth = 1.3
            ctx.beginPath(); ctx.arc(q.x, q.y, r + 3, 0, Math.PI * 2); ctx.stroke(); ctx.restore()
        }
        if (n.id === sid || n.id === hov) {
            ctx.strokeStyle = C.sel; ctx.lineWidth = 2; ctx.beginPath(); ctx.arc(q.x, q.y, r + 6, 0, Math.PI * 2); ctx.stroke()
        }
        if ((cat && q.z > -0.15) || n.id === sid || n.id === hov) {
            labels.push({ n, x: q.x, y: q.y - r - 9, depth, cat, rank: n.id === sid || n.id === hov ? 2 : 1 })
        }
        proj.push({ id: n.id, x: q.x, y: q.y, r: Math.max(r + 6, 14) })
    })
    drawLabels(ctx, labels)
}

/** Etichetele, a doua trecere: întâi cea aleasă / de sub cursor, apoi categoriile din față după interes; una care s-ar suprapune peste alta deja scrisă se sare. */
function drawLabels(ctx, labels) {
    const placed = []
    labels.sort((a, b) => (b.rank - a.rank) || (b.depth - a.depth) || (b.n.interest - a.n.interest))
    ctx.textAlign = 'center'; ctx.lineJoin = 'round'
    labels.forEach(l => {
        ctx.font = `${l.cat ? '600 13px' : '500 12px'} Inter, system-ui, sans-serif`
        const w = ctx.measureText(l.n.label).width, box = { x1: l.x - w / 2 - 4, x2: l.x + w / 2 + 4, y1: l.y - 14, y2: l.y + 4 }
        if (l.rank === 1 && placed.some(p => box.x1 < p.x2 && box.x2 > p.x1 && box.y1 < p.y2 && box.y2 > p.y1)) return
        placed.push(box)
        ctx.strokeStyle = pal.value.labelHalo; ctx.lineWidth = 4; ctx.strokeText(l.n.label, l.x, l.y)
        ctx.fillStyle = `rgba(${pal.value.label.join(',')},${Math.min(1, 0.45 + l.depth).toFixed(3)})`; ctx.fillText(l.n.label, l.x, l.y)
    })
}

function frame() {
    raf = 0
    if (!running) return
    draw()
    raf = requestAnimationFrame(frame)
}
function syncLoop() {
    running = visible && tabVisible && !!data.value
    if (running && !raf) raf = requestAnimationFrame(frame)
    if (!running && raf) { cancelAnimationFrame(raf); raf = 0 }
}
const onVis = () => { tabVisible = !document.hidden; syncLoop() }

function hit(e) {
    const b = canvas.value.getBoundingClientRect(), x = e.clientX - b.left, y = e.clientY - b.top
    let best = null
    proj.forEach(p => { const d = Math.hypot(p.x - x, p.y - y); if (d <= p.r && (!best || d < best.d)) best = { id: p.id, d } })
    return { id: best?.id ?? null, x, y }
}
function onDown(e) {
    drag = { x: e.clientX, y: e.clientY, ry: rotY, rx: rotX, moved: false }
    try { canvas.value.setPointerCapture(e.pointerId) } catch (err) { /* ignore */ }
}
function onMove(e) {
    if (drag) {
        const dx = e.clientX - drag.x, dy = e.clientY - drag.y
        if (Math.abs(dx) + Math.abs(dy) > 4) drag.moved = true
        rotY = drag.ry + dx * 0.006
        if (e.pointerType === 'mouse') rotX = Math.max(-1.1, Math.min(1.1, drag.rx + dy * 0.006))
        return
    }
    if (e.pointerType !== 'mouse') return
    const h = hit(e)
    hoverId.value = h.id
    tip.value = h.id ? { node: byId.value[h.id], x: h.x, y: h.y } : null
    canvas.value.style.cursor = h.id ? 'pointer' : 'grab'
}
function onUp(e) {
    const d = drag
    drag = null
    if (d && !d.moved) { const h = hit(e); if (h.id) selectedId.value = h.id }
}
function onLeave() { drag = null; hoverId.value = null; tip.value = null }

watch(data, async () => { await nextTick(); syncLoop(); if (canvas.value && 'IntersectionObserver' in window && !io) { io = new IntersectionObserver(en => { visible = en[0].isIntersecting; syncLoop() }); io.observe(canvas.value) } })
watch(canvas, el => { if (!el && io) { io.disconnect(); io = null } })

onMounted(() => {
    themeObserver = new MutationObserver(() => { dark.value = isDark(); if (!running) draw() })
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
    document.addEventListener('visibilitychange', onVis)
    load()
})
onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onVis)
    if (themeObserver) themeObserver.disconnect()
    running = false
    if (raf) cancelAnimationFrame(raf)
    if (io) io.disconnect()
})
</script>

<style>
.isf {
    /* tema luminoasă (implicită în Nova) */
    --isf-bg1: #F8FAFC; --isf-bg2: #FFFFFF; --isf-panel: #FFFFFF; --isf-panel-2: #F1F5F9; --isf-line: #E2E8F0; --isf-line-2: #CBD5E1;
    --isf-text: #0F172A; --isf-strong: #0F172A; --isf-mut: #475569; --isf-mut-2: #64748B; --isf-warm: #B45309; --isf-cool: #1D4ED8;
    --isf-accent: #2563EB; --isf-accent-soft: #DBEAFE; --isf-accent-line: #93C5FD; --isf-link: #1D4ED8; --isf-link-h: #1E3A8A;
    --isf-stage-1: rgba(37,99,235,.08); --isf-stage-2: #F8FAFC; --isf-tip: rgba(255,255,255,.97); --isf-hover: #F1F5F9;
    --isf-insight-1: rgba(217,119,6,.10); --isf-insight-line: #FCD34D; --isf-err: #B91C1C; --isf-up: #D97706; --isf-down: #2563EB; --isf-flat: #64748B;
    --isf-shadow: 0 1px 2px rgba(15,23,42,.06), 0 1px 3px rgba(15,23,42,.08);
    background: radial-gradient(1200px 700px at 50% 0%, var(--isf-bg2) 0%, var(--isf-bg1) 62%); color: var(--isf-text); box-shadow: var(--isf-shadow); border: 1px solid var(--isf-line); font-family: Inter, system-ui, sans-serif; font-size: 14px; line-height: 1.5;
    border-radius: 20px; padding: 24px; display: flex; flex-direction: column; gap: 18px; position: relative; }
.dark .isf {
    --isf-bg1: #060A13; --isf-bg2: #0E1A33; --isf-panel: rgba(13,21,38,.9); --isf-panel-2: #0A1120; --isf-line: #1F2B44; --isf-line-2: #2A3A57;
    --isf-text: #E6EDF7; --isf-strong: #FFFFFF; --isf-mut: #9FB0C9; --isf-mut-2: #8EA3C2; --isf-warm: #F5C46B; --isf-cool: #8CC4FF;
    --isf-accent: #4EA8FF; --isf-accent-soft: #163563; --isf-accent-line: #3A6FB8; --isf-link: #7DB8FF; --isf-link-h: #B7D7FF;
    --isf-stage-1: rgba(30,64,128,.35); --isf-stage-2: #070C17; --isf-tip: rgba(7,12,23,.94); --isf-hover: #111c33;
    --isf-insight-1: rgba(245,165,36,.08); --isf-insight-line: #4A3A1C; --isf-err: #FFB4A8; --isf-up: #F5A524; --isf-down: #4EA8FF; --isf-flat: #C9D6EA;
    --isf-shadow: none; }
.isf *, .isf *::before, .isf *::after { box-sizing: border-box; }
.isf button { font: inherit; cursor: pointer; }
.isf button:focus-visible, .isf input:focus-visible, .isf a:focus-visible { outline: 2px solid var(--isf-accent); outline-offset: 2px; }
.isf a { color: var(--isf-link); } .isf a:hover { color: var(--isf-link-h); }
.isf h2, .isf h3, .isf p { margin: 0; }
.isf--compact { padding: 16px; gap: 14px; }
.isf-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; margin: 0; padding: 0; list-style: none; }
.isf-mono, .isf-eyebrow, .isf-tile__l { font-family: 'JetBrains Mono', ui-monospace, monospace; }
.isf-mono { font-size: 12px; color: var(--isf-mut-2); }
.isf-small { font-size: 12px; color: var(--isf-mut-2); }
.isf-head { display: flex; flex-wrap: wrap; align-items: center; gap: 14px 24px; justify-content: space-between; }
.isf-head__title { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.isf-eyebrow { display: flex; align-items: center; gap: 10px; font-size: 12px; color: var(--isf-mut-2); letter-spacing: .08em; text-transform: uppercase; }
.isf-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--isf-accent); box-shadow: 0 0 12px var(--isf-accent); }
.isf-h1 { font-family: 'Space Grotesk', sans-serif; font-weight: 600; font-size: 30px; letter-spacing: -.01em; color: var(--isf-strong); }
.isf-sub { color: var(--isf-mut); }
.isf-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.isf-seg { display: flex; padding: 4px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); border-radius: 12px; gap: 4px; }
.isf-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.isf-pill, .isf-chip { min-height: 44px; padding: 0 14px; border: 1px solid transparent; background: transparent; color: var(--isf-mut); border-radius: 9px; }
.isf-chip { border-color: var(--isf-line-2); background: var(--isf-panel-2); border-radius: 999px; }
.isf-chip--sm { min-height: 44px; padding: 0 12px; }
.isf-pill.is-on, .isf-chip.is-on { border-color: var(--isf-accent-line); background: var(--isf-accent-soft); color: var(--isf-strong); }
.isf-pill:hover, .isf-chip:hover { color: var(--isf-strong); }
.isf-btn { min-height: 44px; padding: 0 18px; border-radius: 12px; border: 1px solid var(--isf-accent-line); background: var(--isf-accent-soft); color: var(--isf-strong); }
.isf-btn:hover { border-color: var(--isf-accent); }
.isf-ask { display: flex; gap: 10px; align-items: center; padding: 8px 8px 8px 16px; background: linear-gradient(90deg, var(--isf-stage-1), transparent); border: 1px solid var(--isf-line-2); border-radius: 16px; }
.isf-ask input { flex: 1; min-width: 0; min-height: 44px; background: transparent; border: 0; color: var(--isf-text); font: inherit; font-size: 15px; outline: none; box-shadow: none; }
.isf-ask input::placeholder { color: var(--isf-mut-2); }
.isf-orb { width: 22px; height: 22px; border-radius: 50%; flex: none; background: radial-gradient(circle at 35% 35%, #BFE0FF, #4EA8FF 45%, #12305E 100%); box-shadow: 0 0 16px rgba(78,168,255,.6); }
.isf-orb--lg { width: 44px; height: 44px; }
.isf-state { display: flex; flex-direction: column; align-items: center; gap: 14px; text-align: center; padding: 48px 16px; color: var(--isf-mut); max-width: 560px; margin: 0 auto; }
.isf-state--error { color: var(--isf-err); }
.isf-skel__tiles { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 12px; margin-bottom: 14px; }
.isf-skel__tiles span, .isf-skel__sphere { display: block; border-radius: 16px; background: linear-gradient(90deg, var(--isf-panel-2), var(--isf-line), var(--isf-panel-2)); background-size: 200% 100%; animation: isf-sh 1.4s linear infinite; }
.isf-skel__tiles span { height: 78px; } .isf-skel__sphere { height: 420px; }
@keyframes isf-sh { to { background-position: -200% 0; } }
.isf-tiles { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 12px; }
.isf-tile { padding: 14px 16px; background: var(--isf-panel); border: 1px solid var(--isf-line); border-radius: 16px; display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.isf-tile__l { font-size: 11px; color: var(--isf-mut-2); letter-spacing: .04em; }
.isf-tile__v { font-family: 'Space Grotesk', sans-serif; font-size: 24px; font-weight: 600; color: var(--isf-strong); }
.is-busy { opacity: .6; transition: opacity .15s; }
.isf-main { display: flex; flex-wrap: wrap; gap: 18px; align-items: stretch; }
.isf-stage { flex: 999 1 560px; min-width: 0; position: relative; background: radial-gradient(circle at 50% 46%, var(--isf-stage-1), transparent 62%), var(--isf-stage-2); border: 1px solid var(--isf-line); border-radius: 22px; overflow: hidden; }
.isf-stage__top { position: absolute; top: 14px; left: 16px; right: 16px; display: flex; flex-wrap: wrap; gap: 6px 16px; justify-content: space-between; z-index: 2; pointer-events: none; }
.isf-legend { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 12px; color: var(--isf-mut); }
.isf-legend span { display: flex; align-items: center; gap: 6px; }
.isf-legend i { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
.isf-lg-up { background: var(--isf-up); } .isf-lg-down { background: var(--isf-down); } .isf-lg-flat { background: var(--isf-flat); }
.isf-legend .isf-ring { background: transparent; border: 1px dashed var(--isf-flat); width: 12px; height: 12px; }
.isf-legend .isf-size { background: transparent; border: 1px solid var(--isf-mut-2); width: 14px; height: 14px; }
.isf-canvas { display: block; width: 100%; height: 600px; cursor: grab; touch-action: pan-y; }
.isf--compact .isf-canvas { height: 420px; }
.isf-stage__bottom { position: absolute; left: 16px; right: 16px; bottom: 14px; display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 12px; color: var(--isf-mut); pointer-events: none; }
.isf-tip { position: absolute; z-index: 3; pointer-events: none; padding: 8px 12px; border-radius: 10px; background: var(--isf-tip); border: 1px solid var(--isf-line-2); display: flex; flex-direction: column; font-size: 12px; color: var(--isf-mut); }
.isf-tip strong { color: #F2F6FC; font-size: 13px; }
.isf-side { flex: 1 1 340px; min-width: 0; display: flex; flex-direction: column; gap: 14px; }
.isf-card { padding: 16px; background: var(--isf-panel); border: 1px solid var(--isf-line); border-radius: 18px; display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.isf-row { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; }
.isf-h2 { font-family: 'Space Grotesk', sans-serif; font-size: 20px; font-weight: 600; color: var(--isf-strong); }
.isf-h3 { font-family: 'Space Grotesk', sans-serif; font-size: 16px; font-weight: 600; color: var(--isf-strong); }
.isf-trend { font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 13px; color: var(--isf-mut); }
.isf .is-up { color: var(--isf-warm); } .isf .is-down { color: var(--isf-cool); }
.isf-stats { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 8px; }
.isf-stats > div { padding: 10px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); border-radius: 12px; min-width: 0; }
.isf-stats span { display: block; font-size: 11px; color: var(--isf-mut-2); }
.isf-stats b { font-family: 'Space Grotesk', sans-serif; font-size: 17px; font-weight: 600; color: var(--isf-strong); }
.isf-rel { display: flex; flex-direction: column; gap: 6px; }
.isf-rel__list { display: flex; flex-wrap: wrap; gap: 6px; }
.isf-link { align-self: flex-start; display: inline-flex; align-items: center; min-height: 44px; }
.isf-insights { display: flex; flex-direction: column; gap: 10px; }
.isf-insight { padding: 14px; border-radius: 16px; display: flex; flex-direction: column; gap: 8px; background: linear-gradient(180deg, var(--isf-insight-1), var(--isf-panel)); border: 1px solid var(--isf-insight-line); }
.isf-insight strong { color: var(--isf-strong); }
.isf-insight p { color: var(--isf-mut); }
.isf-insight__act { display: flex; flex-wrap: wrap; gap: 4px 14px; align-items: center; }
.isf-lists { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; }
.isf-trendlist, .isf-nr { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; }
.isf-trendrow { width: 100%; min-height: 44px; display: flex; align-items: center; gap: 10px; padding: 0 8px; background: transparent; border: 0; border-radius: 10px; color: var(--isf-text); text-align: left; }
.isf-trendrow:hover { background: var(--isf-hover); }
.isf-trendrow__l { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.isf-nr li { display: flex; justify-content: space-between; gap: 10px; padding: 8px; border-bottom: 1px solid var(--isf-line); }
.isf-nr li:last-child { border-bottom: 0; }
.isf-quad { position: relative; height: 360px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); border-radius: 14px; overflow: hidden; }
.isf-axis { position: absolute; background: var(--isf-line-2); }
.isf-axis--v { top: 0; bottom: 0; width: 1px; } .isf-axis--h { left: 0; right: 0; height: 1px; }
.isf-q { position: absolute; font-size: 12px; color: var(--isf-mut-2); max-width: 44%; }
.isf-q--tl { top: 8px; left: 10px; } .isf-q--tr { top: 8px; right: 10px; text-align: right; }
.isf-q--bl { bottom: 22px; left: 10px; } .isf-q--br { bottom: 22px; right: 10px; text-align: right; }
.isf-quad__x { position: absolute; bottom: 4px; right: 10px; font-size: 11px; color: var(--isf-mut-2); }
.isf-quad__y { position: absolute; top: 40%; left: 4px; font-size: 11px; color: var(--isf-mut-2); writing-mode: vertical-rl; transform: rotate(180deg); }
.isf-qtip { position: absolute; z-index: 3; pointer-events: none; transform: translate(12px, -50%); padding: 6px 10px; border-radius: 8px; background: var(--isf-tip); border: 1px solid var(--isf-line-2); box-shadow: 0 4px 14px rgba(15,23,42,.12); display: flex; flex-direction: column; font-size: 12px; color: var(--isf-mut); white-space: nowrap; }
.isf-qtip strong { color: var(--isf-strong); font-size: 13px; }
.isf-qtip.is-left { transform: translate(calc(-100% - 12px), -50%); }
.isf-qtip.is-below { transform: translate(12px, 8px); } .isf-qtip.is-left.is-below { transform: translate(calc(-100% - 12px), 8px); }
.isf-qdot { position: absolute; width: 14px; height: 14px; margin: -7px 0 0 -7px; padding: 0; border-radius: 50%; border: 0; }
.isf-qdot::before { content: ''; position: absolute; inset: -15px; }
.isf-qdot.is-sel { width: 18px; height: 18px; margin: -9px 0 0 -9px; border: 2px solid var(--isf-strong); }
@media (max-width: 1000px) {
    .isf-main { flex-direction: column; } .isf-stage { flex: none; width: 100%; }
    .isf-side { flex: none; width: 100%; }
}
@media (max-width: 640px) {
    .isf { padding: 14px; border-radius: 14px; }
    .isf-h1 { font-size: 24px; }
    .isf-tiles, .isf-skel__tiles { grid-template-columns: repeat(2, minmax(0,1fr)); }
    .isf-canvas { height: 420px; }
    .isf-stage__bottom { display: none; }
    .isf-stage__top { position: static; padding: 12px 14px 0; }
    .isf-ask { flex-wrap: wrap; padding-left: 10px; }
}
@media (prefers-reduced-motion: reduce) { .isf *, .isf *::before { animation: none !important; transition: none !important; } }
</style>
