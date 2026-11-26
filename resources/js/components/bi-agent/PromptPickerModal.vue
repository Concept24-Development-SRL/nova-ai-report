<template>
    <div class="nar-picker-overlay" @click.self="$emit('close')" @keydown.esc.window="$emit('close')">
        <div class="nar-picker-modal">
            <div class="nar-picker-header">
                <span class="nar-picker-title">{{ __('Saved Prompts') }}</span>
                <button class="nar-picker-close" @click="$emit('close')">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            <div class="nar-picker-search-wrap">
                <input
                    ref="searchInput"
                    v-model="search"
                    class="nar-picker-search"
                    :placeholder="__('Search prompts…')"
                />
            </div>

            <div class="nar-picker-list">
                <div v-if="loading" class="nar-picker-empty">…</div>
                <template v-else-if="filtered.length">
                    <button
                        v-for="p in filtered"
                        :key="p.id"
                        class="nar-picker-item"
                        @click="pick(p)"
                    >
                        <div class="nar-picker-item-title">{{ p.title }}</div>
                        <div v-if="p.category || p.personal" class="nar-picker-item-meta">{{ p.category }}<template v-if="p.category && p.personal"> · </template>{{ p.personal ? __('Personal') : '' }}</div>
                        <div class="nar-picker-item-preview">{{ p.content.substring(0, 100) }}{{ p.content.length > 100 ? '…' : '' }}</div>
                    </button>
                </template>
                <div v-else class="nar-picker-empty">{{ __('No prompts defined') }}</div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, nextTick } from 'vue'

const emit = defineEmits(['pick', 'close'])

const API = '/nova-vendor/nova-ai-report/bi-agent/prompts'

const prompts     = ref([])
const loading     = ref(false)
const search      = ref('')
const searchInput = ref(null)

const fold = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const filtered = computed(() => {
    const words = fold(search.value).split(/\s+/).filter(Boolean)
    return prompts.value.filter(p => {
        const hay = fold(p.title + ' ' + p.content + ' ' + (p.category || ''))
        return words.every(w => hay.includes(w))
    })
})

onMounted(async () => {
    loading.value = true
    try {
        const r = await fetch(API)
        const j = await r.json()
        prompts.value = j.prompts || []
    } finally {
        loading.value = false
    }
    await nextTick()
    searchInput.value?.focus()
})

function pick(p) {
    emit('pick', p.content)
    emit('close')
}
</script>
