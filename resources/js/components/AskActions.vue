<template>
    <span class="nar-ask">
        <button v-if="chat" type="button" class="nar-ask__btn" aria-label="Întreabă în Chat BI" data-tip="Întreabă în Chat BI" @click="openPrompt(chat)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" /><path d="M8 9h8M8 13h5" /></svg>
        </button>
        <button v-if="atlas && canAskAtlas" type="button" class="nar-ask__btn" aria-label="Întreabă Atlas" data-tip="Întreabă Atlas" @click="askAtlas(atlas)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z" /><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" /></svg>
        </button>
    </span>
</template>

<script setup>
import { hasAtlas, askAtlas } from './interest/format.js'

/** `chat`: textul care deschide Chat BI (promptul din galerie sau întrebarea); `atlas`: întrebarea scurtă pentru Atlas. */
defineProps({
    chat: { type: String, default: null },
    atlas: { type: String, default: null },
})
const emit = defineEmits(['open-prompt'])

/** Butonul Atlas apare doar când asistentul CMS poate răspunde (pornit și permis utilizatorului). */
const canAskAtlas = hasAtlas()

const openPrompt = (text) => emit('open-prompt', text)
</script>
