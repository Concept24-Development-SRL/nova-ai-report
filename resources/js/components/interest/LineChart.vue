<template>
    <div class="isf-lc">
        <div class="isf-lc__plot" ref="plot" @pointermove="onMove" @pointerleave="idx = null">
            <svg :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="label">
                <path v-if="areaPath" :d="areaPath" :fill="color" fill-opacity="0.12" stroke="none" />
                <path v-if="second" :d="secondPath" fill="none" stroke="var(--isf-mut-2)" stroke-width="1.6" stroke-dasharray="4 3" vector-effect="non-scaling-stroke" />
                <path :d="mainPath" fill="none" :stroke="color" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
            </svg>
            <template v-if="idx !== null">
                <i class="isf-lc__cursor" :style="{ left: pct(idx) + '%' }" />
                <div class="isf-lc__tip" :class="{ 'is-left': pct(idx) > 60 }" :style="{ left: pct(idx) + '%' }">
                    <strong>{{ labels[idx] }}</strong>
                    <span>{{ seriesName }}: {{ fmt(values[idx]) }}</span>
                    <span v-if="second">{{ secondName }}: {{ fmt(second[idx]) }}</span>
                </div>
            </template>
        </div>
        <div class="isf-lc__axis"><span>{{ labels[0] }}</span><span>{{ labels[labels.length - 1] }}</span></div>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { fmtNum } from './format.js'

const props = defineProps({
    values: { type: Array, required: true },
    second: { type: Array, default: null },
    labels: { type: Array, required: true },
    color: { type: String, default: 'var(--isf-accent)' },
    label: { type: String, default: 'Evoluția interesului' },
    seriesName: { type: String, default: 'Interes' },
    secondName: { type: String, default: 'Anul trecut' },
})

const W = 300, H = 90
const plot = ref(null)
const idx = ref(null)
const fmt = v => fmtNum(v)

const max = computed(() => Math.max(1, ...props.values, ...(props.second ?? [0])))
const xy = (arr, i) => `${(i * W / Math.max(1, arr.length - 1)).toFixed(1)} ${(H - 4 - (arr[i] ?? 0) / max.value * (H - 10)).toFixed(1)}`
const line = arr => arr.map((_, i) => `${i ? 'L' : 'M'}${xy(arr, i)}`).join(' ')
const mainPath = computed(() => line(props.values))
const secondPath = computed(() => (props.second ? line(props.second) : ''))
const areaPath = computed(() => `${mainPath.value} L${W} ${H} L0 ${H} Z`)
const pct = i => (props.values.length > 1 ? i / (props.values.length - 1) * 100 : 0)

function onMove(e) {
    const b = plot.value.getBoundingClientRect()
    const n = props.values.length
    idx.value = n < 2 ? 0 : Math.max(0, Math.min(n - 1, Math.round((e.clientX - b.left) / b.width * (n - 1))))
}
</script>
