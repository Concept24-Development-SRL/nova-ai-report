<template>
    <aside class="w-64 shrink-0 border-r border-gray-200 dark:border-gray-700 flex flex-col h-full">
        <div class="p-3 border-b border-gray-200 dark:border-gray-700">
            <button
                class="w-full px-3 py-2 text-sm font-medium rounded bg-primary-500 text-white hover:bg-primary-600"
                @click="$emit('new')"
            >
                + New conversation
            </button>
        </div>

        <div class="flex-1 overflow-y-auto">
            <div v-if="loading" class="p-3 text-sm text-gray-500">Loading…</div>
            <div v-else-if="conversations.length === 0" class="p-3 text-sm text-gray-500">No conversations yet.</div>
            <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                <li
                    v-for="c in conversations"
                    :key="c.id"
                    class="px-3 py-2 cursor-pointer flex items-center gap-2"
                    :class="c.id === activeId
                        ? 'bg-primary-50 dark:bg-gray-800'
                        : 'hover:bg-gray-50 dark:hover:bg-gray-800/50'"
                    @click="$emit('select', c.id)"
                >
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-medium truncate">{{ c.title }}</div>
                        <div class="text-xs text-gray-500 flex items-center gap-2">
                            <span>{{ formatDate(c.updated_at) }}</span>
                            <span v-if="formatCost(c.total_cost) !== null" class="font-mono text-gray-400">
                                · {{ formatCost(c.total_cost) }}
                            </span>
                        </div>
                    </div>
                    <button
                        class="shrink-0 w-6 h-6 inline-flex items-center justify-center rounded text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30"
                        title="Delete conversation"
                        @click.stop="$emit('delete', c.id)"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4">
                            <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443a44 44 0 0 0-1.7.245.75.75 0 0 0 .24 1.481l.04-.006.045 8.282a3 3 0 0 0 2.997 2.984h4.756a3 3 0 0 0 2.997-2.984l.045-8.282.04.006a.75.75 0 0 0 .24-1.48 41 41 0 0 0-1.7-.246V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </li>
            </ul>
        </div>
    </aside>
</template>

<script setup>
import dayjs from 'dayjs'
defineProps({
    conversations: { type: Array, default: () => [] },
    activeId:      { type: Number, default: null },
    loading:       { type: Boolean, default: false },
})
defineEmits(['new', 'select', 'delete'])

function formatDate(d) {
    return d ? dayjs(d).format('MMM D, HH:mm') : ''
}

function formatCost(c) {
    const n = Number(c)
    if (!isFinite(n) || n <= 0) return null
    if (n < 0.01) return '<$0.01'
    return '$' + n.toFixed(n < 1 ? 3 : 2)
}
</script>
