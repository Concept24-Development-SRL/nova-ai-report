<template>
    <div class="nar-chat-input">
        <div class="nar-chat-input__row">
            <textarea
                ref="ta"
                v-model="text"
                rows="1"
                class="nar-textarea"
                placeholder="Întreabă orice — comenzi, vânzări, trafic…"
                :disabled="busy"
                @keydown.enter.exact.prevent="send"
            />
            <button v-if="busy" class="nar-send nar-send--stop" @click="$emit('stop')">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><rect x="4" y="4" width="16" height="16" rx="2"/></svg>
                Stop
            </button>
            <button v-else class="nar-send" :disabled="!canSend" @click="send">Send</button>
            <button class="nar-prompt-btn" :disabled="busy" @click="showPicker = true" title="Prompts">⚡</button>
            <div class="nar-model-wrap">
                <select
                    v-model="modelId"
                    class="nar-select"
                    :disabled="busy"
                    :title="modelId"
                >
                    <optgroup v-for="(group, vendor) in groupedModels" :key="vendor" :label="vendor">
                        <option v-for="m in group" :key="m.id" :value="m.id">{{ optionLabel(m) }}</option>
                    </optgroup>
                </select>
                <div v-if="selectedMeta" class="nar-model-meta" :title="metaTooltip(selectedMeta)">
                    <span class="nar-model-meta__badge" :class="`is-${selectedMeta.speed}`">
                        {{ speedIcon(selectedMeta.speed) }} {{ speedLabel(selectedMeta.speed) }}
                    </span>
                    <span class="nar-model-meta__price">
                        ${{ fmtPrice(selectedMeta.price_in) }} in / ${{ fmtPrice(selectedMeta.price_out) }} out · 1M tok
                    </span>
                </div>
            </div>
        </div>

        <PromptPickerModal
            v-if="showPicker"
            @pick="onPickPrompt"
            @close="showPicker = false"
        />
    </div>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import PromptPickerModal from './PromptPickerModal.vue'

const props = defineProps({
    busy:            { type: Boolean, default: false },
    initialText:     { type: String, default: '' },
    initialModel:    { type: String, default: '' },
    availableModels: { type: Array, default: () => [] },
})
const emit = defineEmits(['send', 'stop'])

const text       = ref(props.initialText ?? '')
const modelId    = ref(props.initialModel)
const ta         = ref(null)
const showPicker = ref(false)

watch(() => props.initialModel, (v) => { if (v) modelId.value = v })
watch(() => props.initialText, (v) => { if (v) text.value = v })

const groupedModels = computed(() => {
    const groups = {}
    for (const m of props.availableModels) {
        const v = m.vendor || 'Other'
        if (!groups[v]) groups[v] = []
        groups[v].push(m)
    }
    return groups
})

const selectedMeta = computed(() =>
    props.availableModels.find(m => m.id === modelId.value) || null
)

function speedLabel(s) {
    return { fast: 'Fast', balanced: 'Balanced', reasoning: 'Reasoning' }[s] || (s || 'Balanced')
}
function speedIcon(s) {
    return { fast: '⚡', balanced: '🎯', reasoning: '🧠' }[s] || '🎯'
}
function fmtPrice(p) {
    const n = Number(p)
    if (!isFinite(n)) return '—'
    return n < 1 ? n.toFixed(2) : n.toFixed(0)
}
function optionLabel(m) {
    const speed = speedLabel(m.speed || (m.tier === 'fast' ? 'fast' : m.tier === 'reasoning' ? 'reasoning' : 'balanced'))
    const price = m.price_in != null && m.price_out != null
        ? ` · $${fmtPrice(m.price_in)}/$${fmtPrice(m.price_out)}`
        : ''
    return `${m.label} — ${speed}${price}`
}
function metaTooltip(m) {
    return `${m.label} · ${speedLabel(m.speed)} · input $${fmtPrice(m.price_in)} / output $${fmtPrice(m.price_out)} per 1M tokens`
}

const canSend = computed(() => !props.busy && text.value.trim().length > 0 && !!modelId.value)

watch(text, async () => {
    await nextTick()
    if (ta.value) {
        ta.value.style.height = 'auto'
        ta.value.style.height = Math.max(56, Math.min(ta.value.scrollHeight, 200)) + 'px'
    }
})

function send() {
    if (!canSend.value) return
    emit('send', { text: text.value.trim(), model: modelId.value })
    text.value = ''
}

function onPickPrompt(content) {
    text.value = content
    showPicker.value = false
    nextTick(() => ta.value?.focus())
}
</script>
