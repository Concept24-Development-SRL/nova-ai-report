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
    const r = await fetchDetail(props.section, props.params, props.node)
    if (id !== req) return
    data.value = r
    failed.value = r === null
    ready.value = true
    loading.value = false
    emit('loaded', r)
}

watch(() => [props.params.days, props.params.device, props.params.visitor, props.node], () => { if (opened.value) load() })
watch(opened, v => { if (v) load() }, { immediate: true })

onMounted(() => {
    if (opened.value) return
    if (!('IntersectionObserver' in window)) { opened.value = true; return }
    io = new IntersectionObserver(en => { if (en[0].isIntersecting) { opened.value = true; io.disconnect() } }, { rootMargin: '200px' })
    io.observe(root.value)
})
onBeforeUnmount(() => { if (io) io.disconnect() })
</script>
