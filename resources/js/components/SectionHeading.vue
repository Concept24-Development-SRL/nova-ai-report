<template>
    <!--
        Titlul unei secțiuni (level="section": separată de ce e deasupra) sau al unui grup din interiorul unui panou
        (level="group"). Nota explicativă stă sub titlu, înaintea cifrelor, ca să fie citită înainte de date.
    -->
    <header class="nar-heading" :class="`nar-heading--${level}`">
        <component :is="level === 'section' ? 'h2' : 'h3'" class="nar-heading__title">{{ title }}</component>
        <p v-if="note" class="nar-heading__note">{{ note }}</p>
    </header>
</template>

<script setup>
defineProps({
    title: { type: String, required: true },
    note: { type: String, default: '' },
    level: { type: String, default: 'section', validator: (value) => ['section', 'group'].includes(value) },
})
</script>
