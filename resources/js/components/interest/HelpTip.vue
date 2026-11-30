<template>
    <component
        :is="tag"
        ref="trigger"
        v-bind="$attrs"
        class="isf-help"
        tabindex="0"
        :aria-describedby="text ? id : null"
        @mouseenter="open"
        @mouseleave="close"
        @focus="open"
        @blur="close"
        @click="toggle"
        @keydown.esc="close"
    ><slot /></component>
    <Teleport to="body">
        <span v-if="text" :id="id" ref="bubble" v-show="shown" class="isf-tip-pop" role="tooltip" :style="style">{{ text }}</span>
    </Teleport>
</template>

<script setup>
import { ref, onBeforeUnmount, nextTick } from 'vue'

defineOptions({ inheritAttrs: false })

defineProps({ text: { type: String, default: '' }, tag: { type: String, default: 'span' } })

let counter = 0
const id = `isf-tip-${Date.now().toString(36)}-${++counter}-${Math.random().toString(36).slice(2, 7)}`
const trigger = ref(null)
const bubble = ref(null)
const shown = ref(false)
const style = ref({ left: '0px', top: '0px' })
const GAP = 8

function place() {
    const anchor = trigger.value?.getBoundingClientRect?.()
    const box = bubble.value
    if (!anchor || !box) return
    const width = box.offsetWidth
    const height = box.offsetHeight
    const left = Math.max(GAP, Math.min(anchor.left + anchor.width / 2 - width / 2, window.innerWidth - width - GAP))
    const below = anchor.bottom + 6
    const top = below + height + GAP > window.innerHeight && anchor.top - height - 6 > GAP ? anchor.top - height - 6 : below
    style.value = { left: `${Math.round(left)}px`, top: `${Math.round(top)}px` }
}

function close() {
    if (!shown.value) return
    shown.value = false
    window.removeEventListener('scroll', close, true)
    window.removeEventListener('resize', close)
    document.removeEventListener('pointerdown', outside, true)
}

function outside(e) {
    if (!trigger.value?.contains(e.target)) close()
}

async function open() {
    shown.value = true
    await nextTick()
    place()
    window.addEventListener('scroll', close, true)
    window.addEventListener('resize', close)
    document.addEventListener('pointerdown', outside, true)
}

function toggle() {
    if (shown.value && document.activeElement !== trigger.value) close()
    else if (!shown.value) open()
}

onBeforeUnmount(close)
</script>
