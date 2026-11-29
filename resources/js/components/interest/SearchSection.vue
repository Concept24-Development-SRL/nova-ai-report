<template>
    <LazySection title="Ce caută lumea" hint="Termenii căutați în magazin: cei mai căutați, cei noi și cei fără rezultat." section="searches" :params="params" :eager="true">
        <template #default="{ data }">
            <template v-if="data">
                <div class="isf-stats isf-stats--4">
                    <div><span>Căutări</span><b>{{ fmtInt(data.searches) }}</b></div>
                    <div><span>Fără rezultat</span><b>{{ fmtInt(data.no_result_searches) }}</b></div>
                    <div><span>Pondere fără rezultat</span><b>{{ data.no_result_share === null ? '–' : fmtPct(data.no_result_share) }}</b></div>
                    <div><span>Perioada anterioară</span><b>{{ data.previous_no_result_share === null ? '–' : fmtPct(data.previous_no_result_share) }}</b></div>
                </div>
                <div class="isf-lists">
                    <div class="isf-card">
                        <h4 class="isf-h4">Cei mai căutați</h4>
                        <p v-if="!data.top.length" class="isf-small">Niciun termen păstrat în perioadă (se păstrează termenii căutați în cel puțin 2 sesiuni).</p>
                        <ul v-else class="isf-nr"><li v-for="t in data.top" :key="t.term"><span>{{ t.term }}</span><span class="isf-mono">{{ fmtInt(t.searches) }}<template v-if="t.trend !== null"> · <b :class="signClass(t.trend)">{{ fmtSigned(t.trend) }}</b></template><template v-else-if="t.is_new"> · nou</template></span></li></ul>
                    </div>
                    <div class="isf-card">
                        <h4 class="isf-h4">Termeni noi</h4>
                        <p v-if="!data.new.length" class="isf-small">Niciun termen nou cu cel puțin {{ data.min_term_searches }} căutări, față de perioada anterioară.</p>
                        <ul v-else class="isf-nr"><li v-for="t in data.new" :key="t.term"><span>{{ t.term }}</span><span class="isf-mono">{{ fmtInt(t.searches) }} căutări</span></li></ul>
                    </div>
                    <div class="isf-card">
                        <h4 class="isf-h4">Fără rezultat</h4>
                        <p v-if="!data.no_results.length" class="isf-small">Nicio căutare fără rezultat în perioadă.</p>
                        <ul v-else class="isf-nr"><li v-for="t in data.no_results" :key="t.term"><span>{{ t.term }}</span><span class="isf-mono">{{ fmtInt(t.no_results) }}<template v-if="t.trend !== null"> · <b :class="signClass(t.trend)">{{ fmtSigned(t.trend) }}</b></template></span></li></ul>
                    </div>
                </div>
            </template>
        </template>
    </LazySection>
</template>

<script setup>
import LazySection from './LazySection.vue'
import { fmtInt, fmtPct, fmtSigned, signClass } from './format.js'

defineProps({ params: { type: Object, required: true } })
</script>
