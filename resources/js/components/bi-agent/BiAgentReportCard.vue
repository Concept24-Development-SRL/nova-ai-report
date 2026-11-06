<template>
    <div class="rounded border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 my-2">
        <div
            v-for="(section, i) in sections"
            :key="i"
            class="border-b last:border-b-0 border-gray-100 dark:border-gray-800"
        >
            <button
                class="w-full text-left px-4 py-2 font-medium text-sm flex justify-between items-center hover:bg-gray-50 dark:hover:bg-gray-800"
                @click="toggle(i)"
            >
                <span>{{ section.title }}</span>
                <span>{{ open[i] ? '▾' : '▸' }}</span>
            </button>
            <div v-show="open[i]" class="px-4 py-2 prose prose-sm dark:prose-invert" v-html="section.html" />
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { renderMarkdown } from '../../utils/markdown'

const props = defineProps({ markdown: { type: String, default: '' } })

const sections = computed(() => {
    const blocks = props.markdown.split(/^##\s+/m).filter(Boolean)
    return blocks.map(b => {
        const [titleLine, ...rest] = b.split('\n')
        return { title: titleLine.trim(), html: renderMarkdown(rest.join('\n')) }
    })
})

const open = ref({})
watch(sections, (s) => { s.forEach((_, i) => { open.value[i] = true }) }, { immediate: true })
function toggle(i) { open.value[i] = !open.value[i] }
</script>
