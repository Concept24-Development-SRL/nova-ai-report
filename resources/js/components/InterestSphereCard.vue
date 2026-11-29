<template>
    <div class="isf-cardwrap">
        <div class="isf-cardwrap__head">
            <h3>Sfera interesului</h3>
            <a :href="href">Deschide în Analist BI</a>
        </div>
        <InterestSphere compact />
    </div>
</template>

<script setup>
import InterestSphere from './InterestSphere.vue'

const path = '/nova-ai-report?tab=interests'
let href = path
try { href = typeof Nova.url === 'function' ? Nova.url(path) : path } catch (e) { href = path }
</script>

<style>
.isf-cardwrap { display: flex; flex-direction: column; gap: 8px; }
.isf-cardwrap__head { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; }
.isf-cardwrap__head h3 { font-size: 1.125rem; font-weight: 600; margin: 0; }
.isf-cardwrap__head a { color: rgb(var(--colors-primary-500, 59 130 246)); text-decoration: underline; min-height: 24px; }
</style>
