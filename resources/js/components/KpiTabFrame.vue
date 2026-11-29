<template>
    <div class="nar-k">
        <header class="nar-k-head">
            <span class="nar-k-eyebrow"><span class="nar-k-dot" aria-hidden="true" />Analist BI · {{ eyebrow }}</span>
            <h2 class="nar-k-h1">{{ title }}</h2>
            <p class="nar-k-sub">{{ subtitle }}</p>
        </header>

        <div v-if="$slots.filters" class="nar-k-filters">
            <slot name="filters" />
        </div>

        <div class="nar-k-body">
            <slot />
        </div>
    </div>
</template>

<script setup>
defineProps({
    eyebrow: { type: String, required: true },
    title: { type: String, required: true },
    subtitle: { type: String, required: true },
})
</script>
