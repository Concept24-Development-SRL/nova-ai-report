<template>
    <div class="isf" :class="{ 'isf--compact': compact, 'isf--mini': !!preset }">
        <KpiUnavailable v-if="unavailable" />
        <template v-else>
            <header v-if="!preset" class="isf-head">
                <div class="isf-head__title">
                    <span class="isf-eyebrow"><span class="isf-dot" />Analist BI · Interese</span>
                    <h2 v-if="!compact" class="isf-h1">Sfera interesului</h2>
                    <p v-if="!compact" class="isf-sub">Ce îi atrage pe vizitatori acum, ce crește, ce scade și ce propune Atlas să faci.</p>
                </div>
                <div class="isf-filters">
                    <div v-if="!range" class="isf-seg" role="group" aria-label="Perioada">
                        <button
                            v-for="p in periods" :key="p" type="button" class="isf-pill"
                            :aria-pressed="String(days === p)" :class="{ 'is-on': days === p }" @click="days = p"
                        >{{ p }} zile</button>
                    </div>
                    <slot v-else name="period" />
                    <div v-if="!compact" class="isf-chips" role="group" aria-label="Segment">
                        <button
                            v-for="s in segments" :key="s.key" type="button" class="isf-chip"
                            :aria-pressed="String(segment === s.key)" :class="{ 'is-on': segment === s.key }" @click="segment = s.key"
                        >{{ s.label }}</button>
                    </div>
                </div>
            </header>

            <div v-if="error" class="isf-state isf-state--error" role="alert">
                <p>Nu am putut încărca interesele{{ error ? ': ' + error : '' }}.</p>
                <button type="button" class="isf-btn" @click="load">Încearcă din nou</button>
            </div>

            <div v-else-if="loading && !data" class="isf-skel" aria-hidden="true">
                <div class="isf-skel__tiles"><span v-for="i in 4" :key="i" /></div>
                <div class="isf-skel__sphere" />
            </div>

            <div v-else-if="data && !data.enough_data" class="isf-state" role="status">
                <span class="isf-orb isf-orb--lg" aria-hidden="true" />
                <p>Sfera se umple când există cel puțin {{ data.min_sessions }} sesiuni în perioadă (acum: {{ data.totals.sessions }}); datele vin din evenimentele măsurate pe site, agregate zilnic. Alege o perioadă mai lungă sau revino când s-au strâns mai multe vizite.</p>
            </div>

            <template v-else-if="data">
                <StorySection v-if="!preset" :story="data.story" :trend-ok="data.trend_ok" :min-sessions="data.min_sessions" :can-ask="canAsk" :compact="compact" :busy="loading" @select="focus" />

                <section class="isf-sec" aria-label="Sfera și detaliul interesului" :class="{ 'is-busy': loading }">
                    <header v-if="!compact && !preset" class="isf-sec__head">
                        <h3 class="isf-h3">Sfera și detaliul interesului</h3>
                        <p class="isf-small">Alege un interes din sferă ca să vezi evoluția, parcursul și produsele lui.</p>
                    </header>
                    <div class="isf-main" ref="mainEl">
                        <section class="isf-stage" aria-label="Sfera interesului" ref="stage">
                            <div class="isf-stage__top">
                                <span v-if="!preset" class="isf-mono">{{ compact ? 'Click pe un interes ca să-l deschizi în Analist BI' : 'Trage ca s-o rotești · click pe un interes' }}</span>
                                <div v-if="!preset" class="isf-legend">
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
                            <div v-if="!preset" class="isf-stage__bottom">
                                <span>● mari: categorii</span><span>● medii: atribute</span><span>● mici: branduri</span><span v-if="!compact">arce: interese care apar împreună</span>
                            </div>
                            <ul class="isf-sr" aria-label="Lista intereselor">
                                <li v-for="n in nodes" :key="n.id">{{ n.label }}, {{ dimLabel(n.dimension) }}, {{ fmtTrend(n) }}</li>
                            </ul>
                        </section>

                        <aside v-if="!compact && !preset && sel" class="isf-side" aria-label="Detaliul interesului">
                            <NodeDetail :sel="sel" :overview="data" :params="params" :related="related" :work-item="workItem" :color="rgbOf(sel).join(',')" @select="select" />
                        </aside>
                    </div>
                </section>

                <template v-if="compact && !preset">
                    <div v-if="insights.length" class="isf-insights">
                        <article v-for="(i, ix) in insights" :key="ix" class="isf-insight">
                            <div class="isf-insight__top"><strong>{{ i.title }}</strong><span v-if="i.tag" :class="['isf-tag', 'isf-tag--' + (i.tone || 'info')]">{{ i.tag }}</span></div>
                            <p>{{ i.detail }}</p>
                        </article>
                    </div>
                    <TrendsSection :overview="data" :busy="loading" compact @select="openNode" />
                </template>

                <template v-else-if="!preset">
                    <ActionSection :insights="data.insights" :params="params" :can-ask="canAsk" @select="focus" />
                    <TrendsSection :overview="data" :busy="loading" @select="focus" />
                    <SearchSection :params="params" />
                    <SalesSection :overview="data" :params="params" :selected-id="selectedId" :color-of="colorOfId" @select="focus" />
                    <AudienceSection :params="params" :node="selectedId" :node-label="sel?.label ?? ''" />
                    <CustomersSection :params="params" />
                    <PathsSection :params="params" @select="focus" />
                    <AllTable :params="params" @select="focus" />
                </template>
            </template>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick, reactive } from 'vue'
import KpiUnavailable from './KpiUnavailable.vue'
import StorySection from './interest/StorySection.vue'
import NodeDetail from './interest/NodeDetail.vue'
import ActionSection from './interest/ActionSection.vue'
import TrendsSection from './interest/TrendsSection.vue'
import SearchSection from './interest/SearchSection.vue'
import SalesSection from './interest/SalesSection.vue'
import AudienceSection from './interest/AudienceSection.vue'
import CustomersSection from './interest/CustomersSection.vue'
import PathsSection from './interest/PathsSection.vue'
import AllTable from './interest/AllTable.vue'
import { dimLabel, fmtTrend, trendClass, hasAtlas, novaUrl, fetchDetail, fmtDate, periodParams } from './interest/format.js'

/* `preset`: sferă mică pe date primite de la cel care o folosește (interesele unui singur client): fără filtre, fără încărcare. */
/** `dateRange`: perioada aleasă sus în Analist BI (fila Interese, Roluri); fără ea (cardul de pe tablou), pastilele 7 / 30 / 90 de zile. */
const props = defineProps({ compact: { type: Boolean, default: false }, preset: { type: Object, default: null }, dateRange: { type: Object, default: null } })

const periods = [7, 30, 90]
const segments = [
    { key: 'all', label: 'Toate', device: 'all', visitor: 'all' },
    { key: 'mobile', label: 'Mobil', device: 'mobile', visitor: 'all' },
    { key: 'desktop', label: 'Desktop', device: 'desktop', visitor: 'all' },
    { key: 'tablet', label: 'Tabletă', device: 'tablet', visitor: 'all' },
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
const canvas = ref(null)
const stage = ref(null)
const mainEl = ref(null)
const workItems = ref([])

const canAsk = ref(hasAtlas())

const range = computed(() => (props.dateRange?.from && props.dateRange?.to ? { from: props.dateRange.from, to: props.dateRange.to } : null))

/** Parametrii comuni ai secțiunilor de detaliu (reactivi: secțiunile se reîncarcă la schimbare). */
const params = reactive({ days: 30, from: null, to: null, label: 'ultimele 30 de zile', device: 'all', visitor: 'all' })
/* Sursele: capetele perioadei, nu obiectul (`dateRange` se schimbă și la segmentul din bara de sus, pe care sfera nu-l folosește). */
const rangeEnds = [() => range.value?.from, () => range.value?.to]
watch([days, segment, ...rangeEnds], () => {
    const seg = segments.find(s => s.key === segment.value)
    const r = range.value
    params.days = r ? Math.round((Date.parse(r.to) - Date.parse(r.from)) / 864e5) + 1 : days.value
    params.from = r?.from ?? null
    params.to = r?.to ?? null
    params.label = r ? `perioada ${fmtDate(r.from)} – ${fmtDate(r.to)}` : `ultimele ${days.value}${days.value >= 20 ? ' de' : ''} zile`
    params.device = seg.device
    params.visitor = seg.visitor
}, { immediate: true })

const nodes = computed(() => data.value?.nodes ?? [])
const insights = computed(() => (data.value?.insights ?? []).slice(0, props.compact ? 2 : 6))
const byId = computed(() => Object.fromEntries(nodes.value.map(n => [n.id, n])))
const sel = computed(() => byId.value[selectedId.value] ?? null)
const workItem = computed(() => workItems.value.find(w => w.id === selectedId.value) ?? null)
const related = computed(() => {
    if (!sel.value) return []
    const out = []
    ;(data.value?.links ?? []).forEach(l => {
        const other = l.a === sel.value.id ? l.b : (l.b === sel.value.id ? l.a : null)
        if (other && byId.value[other]) out.push({ ...byId.value[other], w: l.sessions })
    })
    return out.sort((a, b) => b.w - a.w).slice(0, 8)
})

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
const colorOfId = id => { const n = byId.value[id]; return n ? `rgb(${rgbOf(n).join(',')})` : `rgb(${pal.value.flat.join(',')})` }

/* ---------- data ---------- */
let reqId = 0
async function load() {
    if (props.preset) {
        data.value = props.preset
        loading.value = false
        layout()
        return
    }
    const id = ++reqId
    loading.value = true
    error.value = ''
    const seg = segments.find(s => s.key === segment.value)
    try {
        const r = await Nova.request().get('/nova-vendor/nova-ai-report/kpi/interests', {
            params: props.compact ? { ...periodParams(params), lite: 1 } : { ...periodParams(params), device: seg.device, visitor: seg.visitor },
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
watch([days, segment, ...rangeEnds], load)
watch(() => props.preset, () => { if (props.preset) load() })

async function loadWork() {
    if (props.compact) return
    const r = await fetchDetail('work', params)
    workItems.value = r?.items ?? []
}
watch(() => [params.days, params.from, params.device, params.visitor], loadWork)

function select(id) { if (byId.value[id]) selectedId.value = id }

/** Alege un interes din orice listă și urcă la sferă, ca detaliul să fie în ecran. */
function focus(id) {
    if (!byId.value[id]) return
    selectedId.value = id
    nextTick(() => { try { mainEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }) } catch (e) { /* ignorat */ } })
}

/** Cardul de pe tablou: deschide fila „Interese” cu interesul în față. */
function openNode(id) {
    window.location.href = novaUrl('/nova-ai-report?tab=interests&node=' + encodeURIComponent(id))
}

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
        ctx.font = `${l.cat ? '600 13px' : '500 12px'} ${getComputedStyle(document.body).fontFamily || 'sans-serif'}`
        const tw = ctx.measureText(l.n.label).width, cw = ctx.canvas.clientWidth
        l.x = Math.max(tw / 2 + 8, Math.min(cw - tw / 2 - 8, l.x))
        const w = tw, box = { x1: l.x - w / 2 - 4, x2: l.x + w / 2 + 4, y1: l.y - 14, y2: l.y + 4 }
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
    if (d && !d.moved) { const h = hit(e); if (h.id) { if (props.compact && !props.preset) openNode(h.id); else selectedId.value = h.id } }
}
function onLeave() { drag = null; hoverId.value = null; tip.value = null }

watch(data, async () => { await nextTick(); syncLoop(); if (canvas.value && 'IntersectionObserver' in window && !io) { io = new IntersectionObserver(en => { visible = en[0].isIntersecting; syncLoop() }); io.observe(canvas.value) } })
watch(canvas, el => { if (!el && io) { io.disconnect(); io = null } })

function initialNode() {
    try { return new URLSearchParams(window.location.search).get('node') } catch (e) { return null }
}

onMounted(() => {
    themeObserver = new MutationObserver(() => { dark.value = isDark(); if (!running) draw() })
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
    document.addEventListener('visibilitychange', onVis)
    const wanted = props.compact ? null : initialNode()
    if (wanted) selectedId.value = wanted
    load().then(() => { if (wanted && byId.value[wanted]) focus(wanted) })
    loadWork()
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
    background: radial-gradient(1200px 700px at 50% 0%, var(--isf-bg2) 0%, var(--isf-bg1) 62%); color: var(--isf-text); box-shadow: var(--isf-shadow); border: 1px solid var(--isf-line); font-family: inherit; font-size: 14px; line-height: 1.5;
    border-radius: 20px; padding: 24px; display: flex; flex-direction: column; gap: 18px; position: relative; }
.isf *, .isf *::before, .isf *::after { box-sizing: border-box; }
.isf button { font: inherit; cursor: pointer; }
.isf button:focus-visible, .isf input:focus-visible, .isf a:focus-visible { outline: 2px solid var(--isf-accent); outline-offset: 2px; }
.isf a { color: var(--isf-link); } .isf a:hover { color: var(--isf-link-h); }
.isf h2, .isf h3, .isf p { margin: 0; }
.isf--compact { padding: 16px; gap: 14px; }
.isf-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; margin: 0; padding: 0; list-style: none; }
.isf-mono, .isf-eyebrow, .isf-tile__l { font-family: var(--isf-font-mono); }
.isf-mono { font-size: 12px; color: var(--isf-mut-2); }
.isf-small { font-size: 12px; color: var(--isf-mut-2); }
.isf-head { display: flex; flex-wrap: wrap; align-items: center; gap: 14px 24px; justify-content: space-between; }
.isf-head__title { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.isf-eyebrow { display: flex; align-items: center; gap: 8px; font-size: 11px; color: var(--isf-mut-2); letter-spacing: .08em; text-transform: uppercase; }
.isf-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--isf-accent); box-shadow: 0 0 12px var(--isf-accent); }
.isf-h1 { font-family: var(--isf-font-head); font-weight: 600; font-size: 20px; letter-spacing: -.01em; color: var(--isf-strong); }
.isf-sub { color: var(--isf-mut); font-size: 13px; }
.isf-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.isf-seg { display: flex; padding: 3px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); border-radius: 9px; gap: 2px; }
.isf-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.isf-pill, .isf-chip { display: inline-flex; align-items: center; justify-content: center; line-height: 1.2; min-height: 30px; padding: 0 10px; font-size: 13px; border: 1px solid transparent; background: transparent; color: var(--isf-mut); border-radius: 9px; }
.isf-chip { border-color: var(--isf-line-2); background: var(--isf-panel-2); border-radius: 999px; }
.isf-chip--sm { min-height: 30px; padding: 0 10px; }
.isf-pill.is-on, .isf-chip.is-on { border-color: var(--isf-accent-line); background: var(--isf-accent-soft); color: var(--isf-strong); }
.isf-pill:hover, .isf-chip:hover { color: var(--isf-strong); }
.isf-btn { min-height: 32px; padding: 0 14px; border-radius: 8px; font-size: 13px; border: 1px solid var(--isf-accent-line); background: var(--isf-accent-soft); color: var(--isf-strong); }
.isf-btn:hover { border-color: var(--isf-accent); }
.isf-ask { display: flex; gap: 10px; align-items: center; padding: 8px 8px 8px 16px; background: linear-gradient(90deg, var(--isf-stage-1), transparent); border: 1px solid var(--isf-line-2); border-radius: 16px; }
.isf-ask input { flex: 1; min-width: 0; min-height: 32px; background: transparent; border: 0; color: var(--isf-text); font: inherit; font-size: 13px; outline: none; box-shadow: none; }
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
.isf-tile__v { font-family: var(--isf-font-head); font-size: 20px; font-weight: 600; color: var(--isf-strong); }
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
.isf--mini { padding: 0; gap: 0; border: 0; box-shadow: none; background: transparent; border-radius: 0; }
.isf--mini .isf-canvas { height: 260px; }
.isf--mini .isf-stage { border-radius: 14px; }
.isf-stage__bottom { position: absolute; left: 16px; right: 16px; bottom: 14px; display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 12px; color: var(--isf-mut); pointer-events: none; }
.isf-tip { position: absolute; z-index: 3; pointer-events: none; padding: 8px 12px; border-radius: 10px; background: var(--isf-tip); border: 1px solid var(--isf-line-2); display: flex; flex-direction: column; font-size: 12px; color: var(--isf-mut); }
.isf-tip strong { color: #F2F6FC; font-size: 13px; }
.isf-side { flex: 1 1 340px; min-width: 0; display: flex; flex-direction: column; gap: 14px; }
.isf-card { padding: 16px; background: var(--isf-panel); border: 1px solid var(--isf-line); border-radius: 18px; display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.isf-row { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; }
.isf-h2 { font-family: var(--isf-font-head); font-size: 20px; font-weight: 600; color: var(--isf-strong); }
.isf-h3 { font-family: var(--isf-font-head); font-size: 16px; font-weight: 600; color: var(--isf-strong); }
.isf-trend { font-family: var(--isf-font-mono); font-size: 13px; color: var(--isf-mut); }
.isf .is-up { color: var(--isf-warm); } .isf .is-down { color: var(--isf-cool); }
.isf-stats { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 8px; }
.isf-stats > div { padding: 10px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); border-radius: 12px; min-width: 0; }
.isf-stats span { display: block; font-size: 11px; color: var(--isf-mut-2); }
.isf-stats b { font-family: var(--isf-font-head); font-size: 17px; font-weight: 600; color: var(--isf-strong); }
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
@media (min-width: 1024px) {
    .isf:not(.isf--compact) .isf-main { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; }
    .isf:not(.isf--compact) .isf-stage, .isf:not(.isf--compact) .isf-side { flex: none; width: auto; }
    .isf:not(.isf--compact) .isf-stats--4 b { white-space: nowrap; }
}
@media (max-width: 1023px) {
    .isf-main { flex-direction: column; } .isf-stage { flex: none; width: 100%; }
    .isf-side { flex: none; width: 100%; }
}
@media (max-width: 640px) {
    .isf { padding: 14px; border-radius: 14px; }
    .isf-h1 { font-size: 18px; }
    .isf-tiles, .isf-skel__tiles { grid-template-columns: repeat(2, minmax(0,1fr)); }
    .isf-canvas { height: 420px; }
    .isf-stage__bottom { display: none; }
    .isf-stage__top { position: static; padding: 12px 14px 0; }
    .isf-ask { flex-wrap: wrap; padding-left: 10px; }
}

/* ---- Sfera interesului, secțiunile filei (v2) ---- */
.isf, .isf-sec, .isf-card { min-width: 0; }
.isf-sec { display: flex; flex-direction: column; gap: 14px; }
.isf-sec__head { display: flex; flex-direction: column; gap: 2px; }
.isf-sec__body { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.isf-sec .isf-sec { padding: 16px; background: var(--isf-panel); border: 1px solid var(--isf-line); border-radius: 18px; }
.isf-h4 { font-family: var(--isf-font-head); font-size: 14px; font-weight: 600; color: var(--isf-strong); margin: 0; }
.isf-h5 { font-size: 12px; font-weight: 600; color: var(--isf-mut); margin: 0; }
.isf-sec > .isf-sec:first-of-type { margin-top: 0; }
.isf-note { padding: 10px 14px; border: 1px solid var(--isf-insight-line); background: var(--isf-insight-1); border-radius: 12px; font-size: 13px; color: var(--isf-mut); }
.isf-skel__line { height: 64px; border-radius: 12px; background: linear-gradient(90deg, var(--isf-panel-2), var(--isf-line), var(--isf-panel-2)); background-size: 200% 100%; animation: isf-sh 1.4s linear infinite; }
.isf-tiles--story { grid-template-columns: repeat(4, minmax(0, 1fr)); align-items: stretch; }
.isf-tile--btn { text-align: left; font: inherit; color: inherit; cursor: pointer; }
.isf-tile--btn:hover { border-color: var(--isf-accent-line); }
.isf-tile__v { overflow-wrap: anywhere; }
.isf-tile__s { font-size: 12px; color: var(--isf-mut); overflow-wrap: anywhere; }
.isf-tile__s b { font-weight: 600; }
.isf-story { display: flex; flex-direction: column; gap: 12px; }
.isf-gallery { display: flex; flex-direction: column; gap: 8px; padding: 12px 14px; background: var(--isf-panel); border: 1px solid var(--isf-line-2); border-radius: 16px; }
.isf-gallery__links { display: flex; flex-wrap: wrap; gap: 6px; }
.isf-gallery__links a { text-decoration: none; display: inline-flex; align-items: center; }
.isf-tag { display: inline-flex; align-items: center; align-self: flex-start; min-height: 22px; padding: 0 9px; border-radius: 999px; font-size: 12px; font-weight: 600; border: 1px solid var(--isf-line-2); background: var(--isf-panel-2); color: var(--isf-mut); white-space: nowrap; margin: 0; }
.isf-tag--warn { color: var(--isf-warm); border-color: var(--isf-insight-line); background: var(--isf-insight-1); }
.isf-tag--bad { color: var(--isf-bad); border-color: var(--isf-bad); background: transparent; }
.isf-tag--info { color: var(--isf-cool); border-color: var(--isf-accent-line); background: var(--isf-accent-soft); }
.isf-btn--link { display: inline-flex; align-items: center; text-decoration: none; }
.isf-btn--ghost { background: transparent; border-color: var(--isf-line-2); color: var(--isf-mut); }
.isf-btn:disabled { opacity: .6; cursor: default; }
.isf-insight__top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 10px; }
.isf-interp { font-size: 13px; color: var(--isf-text); padding: 10px 12px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); border-radius: 12px; }
.isf-stats--4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.isf-stats--4 b { font-size: 15px; overflow-wrap: anywhere; }
.isf-node { gap: 12px; }
.isf-funnel { display: flex; flex-direction: column; gap: 6px; }
.isf-funnel__row { display: grid; grid-template-columns: 9rem minmax(0, 1fr) 4.5rem; gap: 4px 10px; align-items: center; font-size: 13px; }
.isf-funnel__row b { text-align: right; font-variant-numeric: tabular-nums; color: var(--isf-strong); }
.isf-funnel__bar { height: 10px; border-radius: 6px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); overflow: hidden; }
.isf-funnel__bar i { display: block; height: 100%; background: var(--isf-accent); border-radius: 6px; }
.isf-funnel__r { grid-column: 2 / 4; margin-top: -2px; }
.isf-tablewrap { overflow-x: auto; max-width: 100%; border: 1px solid var(--isf-line); border-radius: 12px; }
.isf-table { width: 100%; border-collapse: collapse; font-size: 13px; background: transparent; }
.isf-table th, .isf-table td { padding: 8px 10px; text-align: left; border-bottom: 1px solid var(--isf-line); vertical-align: top; }
.isf-table th { font-size: 12px; font-weight: 600; color: var(--isf-mut-2); background: var(--isf-panel-2); white-space: nowrap; }
.isf-table tr:last-child td { border-bottom: 0; }
.isf-table .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.isf-table th button { background: transparent; border: 0; padding: 0; color: inherit; font-weight: 600; font-size: 12px; }
.isf-table small { color: var(--isf-mut-2); }
.isf-table .isf-totalrow td { font-weight: 600; background: var(--isf-panel-2); }
.isf-clickrow { cursor: pointer; }
.isf-clickrow:hover { background: var(--isf-hover); }
.isf .is-down-bad { color: var(--isf-bad); font-weight: 600; }
.isf-grid-2 { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
.isf-toolbar { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; }
.isf-selectlabel { display: flex; flex-direction: column; gap: 3px; font-size: 12px; color: var(--isf-mut-2); }
.isf-lc__plot { position: relative; height: 110px; }
.isf-lc__plot svg { width: 100%; height: 100%; display: block; }
.isf-lc__cursor { position: absolute; top: 0; bottom: 0; width: 1px; background: var(--isf-line-2); pointer-events: none; }
.isf-lc__tip { position: absolute; top: 4px; transform: translateX(10px); z-index: 3; pointer-events: none; display: flex; flex-direction: column; padding: 6px 10px; border-radius: 8px; background: var(--isf-tip); border: 1px solid var(--isf-line-2); font-size: 12px; color: var(--isf-mut); white-space: nowrap; }
.isf-lc__tip.is-left { transform: translateX(calc(-100% - 10px)); }
.isf-lc__tip strong { color: var(--isf-strong); }
.isf-lc__axis { display: flex; justify-content: space-between; font-size: 11px; color: var(--isf-mut-2); }
.isf-heat { display: flex; flex-direction: column; gap: 2px; overflow-x: auto; padding-bottom: 4px; }
.isf-heat__row, .isf-heat__hours { display: grid; grid-template-columns: 2.4rem repeat(24, minmax(12px, 1fr)); gap: 2px; align-items: center; min-width: 420px; }
.isf-heat { padding-bottom: 4px; }
.isf-heat { position: relative; }
.isf-heat__c { height: 18px; min-width: 0; padding: 0; border: 0; border-radius: 3px; background: var(--isf-accent); }
.isf-heat__c:focus-visible { outline: 2px solid var(--isf-strong); outline-offset: 1px; }
.isf-heat__tip { position: absolute; z-index: 4; pointer-events: none; transform: translate(-50%, -100%); padding: 6px 10px; border-radius: 8px; background: var(--isf-tip); border: 1px solid var(--isf-line-2); box-shadow: 0 4px 14px rgba(15,23,42,.12); display: flex; flex-direction: column; font-size: 12px; color: var(--isf-mut); white-space: nowrap; }
.isf-heat__tip strong { color: var(--isf-strong); font-size: 13px; }
.isf-heat__tip.is-below { transform: translate(-50%, 0); }
.isf-heat__tip.is-left { transform: translate(calc(-100% + 14px), -100%); }
.isf-heat__tip.is-left.is-below { transform: translate(calc(-100% + 14px), 0); }
.isf-heat__tip:not(.is-left) { transform: translate(-14px, -100%); }
.isf-heat__tip:not(.is-left).is-below { transform: translate(-14px, 0); }
.isf-heat__d, .isf-heat__hours span { font-size: 11px; color: var(--isf-mut-2); }
.isf-heat__hours { grid-template-columns: 2.4rem repeat(24, minmax(12px, 1fr)); }
.isf-heat__hours::before { content: ''; }
.isf-bar { display: grid; grid-template-columns: minmax(5rem, 9rem) minmax(0, 1fr) 3rem; gap: 2px 10px; align-items: center; font-size: 13px; padding: 3px 0; }
.isf-bar__t { height: 8px; border-radius: 5px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); overflow: hidden; }
.isf-bar__t i { display: block; height: 100%; background: var(--isf-accent); }
.isf-bar b { text-align: right; font-variant-numeric: tabular-nums; }
.isf-bar__s { grid-column: 2 / 4; }
.isf-nr-row { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding: 6px 0; border-bottom: 1px solid var(--isf-line); font-size: 13px; }
.isf-duo { display: grid; grid-template-columns: minmax(5rem, 9rem) minmax(0, 1fr); gap: 4px 10px; align-items: center; padding: 4px 0; font-size: 13px; }
.isf-duo__bars { display: flex; flex-direction: column; gap: 3px; }
.isf-duo__bar { display: flex; align-items: center; gap: 8px; height: 10px; }
.isf-duo__bar b { font-size: 11px; font-weight: 600; color: var(--isf-mut); min-width: 2.2rem; }
.isf-duo__bar i, .isf-legend2 i { display: inline-block; height: 8px; border-radius: 4px; }
.isf-duo__bar i.is-interest, .isf-legend2 i.is-interest { background: var(--isf-accent); }
.isf-duo__bar i.is-revenue, .isf-legend2 i.is-revenue { background: var(--isf-up); }
.isf-legend2 i { width: 14px; margin: 0 4px 0 10px; }
.isf-paths { display: flex; flex-direction: column; gap: 8px; }
.isf-path { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 8px 0; border-bottom: 1px solid var(--isf-line); font-size: 13px; }
.isf-path__next { display: flex; flex-wrap: wrap; gap: 4px 12px; }
.isf-path__pair b { color: var(--isf-strong); }
.isf-fadedrow { display: flex; justify-content: space-between; gap: 10px; padding: 8px; border-bottom: 1px solid var(--isf-line); }
.isf-trendrow small { color: var(--isf-mut-2); }
.isf-trendrow:disabled { cursor: default; }
.isf-qlabel { position: absolute; transform: translate(10px, -50%); font-size: 11px; color: var(--isf-mut); pointer-events: none; white-space: nowrap; max-width: 40%; overflow: hidden; text-overflow: ellipsis; }
.isf-qlabel.is-left { transform: translate(calc(-100% - 10px), -50%); }
.isf-opps { display: flex; flex-direction: column; gap: 6px; margin-top: 4px; }
.isf-opps .isf-nr li { cursor: pointer; }
.isf--compact .isf-lists { grid-template-columns: repeat(2, minmax(0, 1fr)); }
@media (min-width: 900px) { .isf-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 900px) { .isf-tiles--story { grid-template-columns: repeat(2, minmax(0, 1fr)); } .isf-stats--4 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 640px) {
    .isf-funnel__row { grid-template-columns: 6.5rem minmax(0, 1fr) 3.5rem; }
    .isf-bar, .isf-duo { grid-template-columns: minmax(4.5rem, 6.5rem) minmax(0, 1fr); }
    .isf-bar b { grid-column: 2; text-align: left; }
    .isf-sec .isf-sec { padding: 12px; }
    .isf--compact .isf-lists { grid-template-columns: minmax(0, 1fr); }
}
@media (prefers-reduced-motion: reduce) { .isf *, .isf *::before { animation: none !important; transition: none !important; } }
@media (min-width: 1024px) { .isf:not(.isf--compact) .isf-main .isf-stage { position: sticky; top: 76px; align-self: start; } }
.isf-hide-md { }
@media (max-width: 1279px) { .isf-hide-md { display: none; } }
.isf-node .isf-table th, .isf-node .isf-table td { padding: 8px 6px; }
.isf-table--wrap th { white-space: normal; }
.isf-table--wrap th, .isf-table--wrap td { padding: 8px 6px; }
.isf-table--wrap td:first-child { overflow-wrap: anywhere; }
</style>
