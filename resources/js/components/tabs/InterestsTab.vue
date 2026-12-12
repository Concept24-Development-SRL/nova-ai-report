<template>
    <InterestSphere :date-range="dateRange">
        <template #period><slot name="period" /></template>
    </InterestSphere>
</template>

<script setup>
import InterestSphere from '../InterestSphere.vue'

defineProps({ dateRange: { type: Object, default: null } })
</script>
