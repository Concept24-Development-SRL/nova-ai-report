<template>
    <div class="nar-export-bar">
        <span class="nar-export-bar__count">
            {{ count }} {{ count === 1 ? 'selectat' : 'selectate' }}
        </span>
        <div class="nar-export-bar__actions">
            <button
                class="nar-export-bar__btn nar-export-bar__btn--primary"
                :disabled="count === 0 || !!loading"
                @click="$emit('export', 'html')"
            >
                <svg v-if="!loading" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                </svg>
                <span v-else class="nar-export-bar__spin" />
                Export HTML
            </button>
            <button class="nar-export-bar__btn" :disabled="!!loading" @click="$emit('cancel')">
                Anulează
            </button>
        </div>
    </div>
</template>

<script setup>
defineProps({
    count:   { type: Number, default: 0 },
    loading: { type: Boolean, default: false },
})
defineEmits(['export', 'cancel'])
</script>
