<template>
    <section class="isf-sec" :aria-label="title">
        <header class="isf-sec__head">
            <h3 class="isf-h3">{{ title }}</h3>
            <p v-if="hint" class="isf-small">{{ hint }}</p>
        </header>
        <div ref="root" class="isf-sec__body" :class="{ 'is-busy': loading }">
            <p v-if="!opened" class="isf-small">Se încarcă când ajungi aici.</p>
            <div v-else-if="loading && !ready" class="isf-skel__line" />
            <p v-else-if="failed" class="isf-small">Datele acestei secțiuni nu au putut fi încărcate acum. Încearcă din nou peste câteva minute.</p>
            <slot v-else :data="data" />
        </div>
    </section>
</template>

<script>
/*
 * Registru comun: după ce o secțiune s-a încărcat, următoarea (în ordinea paginii) se deschide după o scurtă pauză, chiar dacă nu a ajuns
 * în ecran. Așa ultimele secțiuni se încarcă și când declanșatorul pe scroll nu apucă (pagina crește pe măsură ce se umple).
 */
const registry = new Set()
let nextTimer = null
let interacted = false

/* Lanțul de încărcare pornește doar după ce utilizatorul a derulat (sau a folosit tastatura / atingerea) cel puțin o dată. */
function markInteracted() {
    if (interacted) return
    interacted = true
    ;['scroll', 'wheel', 'touchmove', 'keydown'].forEach(e => window.removeEventListener(e, markInteracted, true))
    scheduleNext()
}
if (typeof window !== 'undefined') {
    ['scroll', 'wheel', 'touchmove', 'keydown'].forEach(e => window.addEventListener(e, markInteracted, { passive: true, capture: true }))
}

function openNext() {
    nextTimer = null
    const pending = [...registry].filter(s => !s.opened())
    pending.sort((a, b) => (a.top() ?? 0) - (b.top() ?? 0))
    if (pending[0]) pending[0].open()
}

function scheduleNext() {
    if (interacted && nextTimer === null && registry.size) nextTimer = setTimeout(openNext, 1200)
}
</script>

<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { fetchDetail } from './format.js'

/*
 * Secțiune cu date la cerere: cere `detail?section=` abia când intră în ecran și o reia când se schimbă perioada / segmentul
 * (sau nodul, la secțiunile pe nod). Cu `eager` se încarcă imediat.
 */
const props = defineProps({
    title: { type: String, required: true },
    hint: { type: String, default: '' },
    section: { type: String, required: true },
    params: { type: Object, required: true },
    node: { type: String, default: null },
    eager: { type: Boolean, default: false },
    loader: { type: Function, default: null },
})
const emit = defineEmits(['loaded'])

const root = ref(null)
const data = ref(null)
const opened = ref(props.eager)
const loading = ref(false)
const ready = ref(false)
const failed = ref(false)
let io = null
let req = 0

async function load() {
    const id = ++req
    loading.value = true
    failed.value = false
    const r = props.loader ? await props.loader() : await fetchDetail(props.section, props.params, props.node)
    if (id !== req) return
    data.value = r
    failed.value = r === null
    ready.value = true
    loading.value = false
    emit('loaded', r)
    scheduleNext()
}

watch(() => [props.params.days, props.params.from, props.params.device, props.params.visitor, props.node], () => { if (opened.value) load() })
watch(opened, v => { if (v) load() }, { immediate: true })

/*
 * Declanșatorul e dublu: IntersectionObserver (cu `some`, nu doar prima intrare, și cu margine mare) și o verificare pe scroll /
 * redimensionare / după fiecare încărcare, pentru că pagina crește pe măsură ce secțiunile de deasupra se umplu și un observer
 * poate rata ultimele secțiuni.
 */
function nearViewport() {
    const el = root.value
    if (!el) return false
    const r = el.getBoundingClientRect()
    return r.top < window.innerHeight + 600 && r.bottom > -600
}
function check() { if (!opened.value && nearViewport()) opened.value = true }
function cleanup() {
    if (io) { io.disconnect(); io = null }
    window.removeEventListener('scroll', check, true)
    window.removeEventListener('resize', check)
    if (poll) { clearInterval(poll); poll = null }
}
let poll = null
const handle = { opened: () => opened.value, open: () => { opened.value = true }, top: () => root.value?.getBoundingClientRect().top }
watch(opened, v => { if (v) { cleanup(); registry.delete(handle) } })

onMounted(() => {
    if (opened.value) return
    if ('IntersectionObserver' in window) {
        io = new IntersectionObserver(en => { if (en.some(e => e.isIntersecting)) opened.value = true }, { rootMargin: '600px 0px' })
        io.observe(root.value)
    }
    window.addEventListener('scroll', check, { passive: true, capture: true })
    window.addEventListener('resize', check)
    poll = setInterval(check, 1000)
    registry.add(handle)
    check()
    scheduleNext()
})
onBeforeUnmount(() => { cleanup(); registry.delete(handle) })
</script>
