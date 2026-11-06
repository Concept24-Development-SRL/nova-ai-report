<template>
    <div
        :data-message-id="message.id"
        :class="[
            hasVisibleContent ? 'py-3' : '',
            message.role === 'user' ? 'flex justify-end' : '',
            exportMode && isExportable ? 'flex items-start gap-2' : '',
        ]"
    >
        <!-- Export checkbox — only on non-transitional, non-user messages -->
        <label
            v-if="exportMode && isExportable"
            class="nar-export-check"
        >
            <input
                type="checkbox"
                :checked="selected"
                @change="$emit('toggle-select', message)"
            />
        </label>

        <!-- USER -->
        <div
            v-if="message.role === 'user'"
            class="max-w-[75%] rounded-lg bg-primary-500 text-white px-4 py-2 text-sm whitespace-pre-wrap"
        >
            {{ message.content }}
        </div>

        <!-- ASSISTANT transitional note (inter-tool, muted, not exportable) -->
        <div
            v-else-if="message.role === 'assistant' && message.content && !message.tool_calls && message.transitional"
            class="nar-transitional-note"
        >
            {{ message.content }}
        </div>

        <!-- ASSISTANT final prose -->
        <div v-else-if="message.role === 'assistant' && message.content && !message.tool_calls" class="max-w-[90%]">
            <div class="prose prose-sm dark:prose-invert" v-html="renderedMarkdown" />
        </div>

        <!-- TOOL RESULT — render every successful execute_sql result with rows. Failed results render nothing (silent retry); schema/join/recipe lookups produce no `rows` and are auto-filtered. -->
        <div
            v-else-if="message.role === 'tool' && toolResult?.ok && Array.isArray(toolResult?.rows)"
            class="max-w-[90%]"
        >
            <BiAgentResultChart :result="toolResult" />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { renderMarkdown } from '../../utils/markdown'
import BiAgentResultChart from './BiAgentResultChart.vue'

const props = defineProps({
    message:    { type: Object, required: true },
    exportMode: { type: Boolean, default: false },
    selected:   { type: Boolean, default: false },
})

defineEmits(['toggle-select'])

const renderedMarkdown = computed(() => {
    return renderMarkdown(props.message.content || '', { breaks: true })
})

const hasVisibleContent = computed(() => {
    if (props.message.role === 'user') return !!props.message.content
    if (props.message.role === 'assistant') return !!props.message.content && !props.message.tool_calls
    if (props.message.role === 'tool') return !!(toolResult.value?.ok && Array.isArray(toolResult.value?.rows))
    return false
})

// Exportable = has visible content, not a user message, not a transitional note
const isExportable = computed(() =>
    hasVisibleContent.value &&
    props.message.role !== 'user' &&
    !props.message.transitional
)

const toolResult = computed(() => {
    return props.message.query_results || parseContent(props.message.content)
})

function parseContent(content) {
    try {
        return JSON.parse(content)
    } catch {
        return { ok: false, error: 'Could not parse tool result.' }
    }
}
</script>
