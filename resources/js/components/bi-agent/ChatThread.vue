<template>
    <div ref="scroller" class="nar-chat-thread">
        <div v-if="messages.length === 0 && !streaming" class="text-sm text-gray-500 text-center mt-12">
            <p class="text-lg">👋 Salut! Sunt BI Agent.</p>
            <p class="mt-2">Întreabă-mă ceva despre date — vânzări, trafic, produse, comportament UX…</p>
        </div>

        <BiAgentMessage
            v-for="m in messages"
            :key="m.id || m.tempId"
            :message="m"
            :export-mode="exportMode"
            :selected="selectedIds.has(m.id)"
            @toggle-select="$emit('toggle-select', $event)"
        />

        <div v-if="streamingText" class="py-3">
            <div class="max-w-[90%] prose prose-sm dark:prose-invert" v-html="renderedStreaming" />
        </div>

        <div v-if="streaming && !streamingText" class="py-3">
            <div class="nar-typing">
                <span class="nar-typing__dot"></span>
                <span class="nar-typing__dot"></span>
                <span class="nar-typing__dot"></span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { renderMarkdown } from '../../utils/markdown'
import BiAgentMessage from './BiAgentMessage.vue'

const props = defineProps({
    messages:       { type: Array, default: () => [] },
    streamingText:  { type: String, default: '' },
    streaming:      { type: Boolean, default: false },
    exportMode:     { type: Boolean, default: false },
    selectedIds:    { type: Set, default: () => new Set() },
})

defineEmits(['toggle-select'])

const scroller = ref(null)
const renderedStreaming = computed(() => renderMarkdown(props.streamingText || '', { breaks: true }))

watch(() => [props.messages.length, props.streamingText], async () => {
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight
})
</script>
