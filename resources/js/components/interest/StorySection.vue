<template>
    <section class="isf-story" aria-label="Pe scurt">
        <div class="isf-tiles isf-tiles--story" :class="{ 'is-busy': busy }">
            <button v-if="story.jump" type="button" class="isf-tile isf-tile--btn" @click="$emit('select', story.jump.id)">
                <span class="isf-tile__l">Cea mai mare creștere</span>
                <span class="isf-tile__v">{{ story.jump.label }}</span>
                <span class="isf-tile__s is-up">{{ fmtSigned(story.jump.trend) }} față de perioada anterioară</span>
            </button>
            <div v-else class="isf-tile">
                <span class="isf-tile__l">Cea mai mare creștere</span>
                <span class="isf-tile__v">–</span>
                <span class="isf-tile__s">{{ trendOk ? 'Nicio creștere notabilă în perioadă.' : `Fără tendință: sub ${fmtInt(minSessions)} sesiuni în una din perioade.` }}</span>
            </div>

            <div class="isf-tile">
                <span class="isf-tile__l">Interes mare, conversie mică</span>
                <span class="isf-tile__v">{{ fmtInt(story.opportunities.count) }}</span>
                <span class="isf-tile__s">{{ story.opportunities.count ? story.opportunities.names.join(', ') : 'Niciun interes în această situație.' }}</span>
            </div>

            <div class="isf-tile">
                <span class="isf-tile__l">Cerere neacoperită</span>
                <span class="isf-tile__v">{{ fmtInt(story.unmet.count) }}</span>
                <span class="isf-tile__s">căutări fără rezultat<template v-if="story.unmet.trend !== null"> · <b :class="story.unmet.trend > 0 ? 'is-up' : 'is-down'">{{ fmtSigned(story.unmet.trend) }}</b></template></span>
            </div>

            <div class="isf-tile">
                <span class="isf-tile__l">Sesiuni analizate</span>
                <span class="isf-tile__v">{{ fmtInt(story.sessions.value) }}</span>
                <span class="isf-tile__s">
                    <template v-if="story.sessions.change !== null"><b :class="story.sessions.change >= 0 ? 'is-up' : 'is-down'">{{ fmtSigned(story.sessions.change) }}</b> față de perioada anterioară ({{ fmtInt(story.sessions.previous) }})</template>
                    <template v-else>față de perioada anterioară: {{ fmtInt(story.sessions.previous) }}, sub pragul pentru comparație</template>
                </span>
            </div>
        </div>

        <template v-if="!compact">
            <form v-if="canAsk" class="isf-ask" @submit.prevent="submit">
                <span class="isf-orb" aria-hidden="true" />
                <label for="isf-ask-input" class="isf-sr">Întreabă Atlas despre interese</label>
                <input id="isf-ask-input" v-model="question" type="text" placeholder="Întreabă Atlas: ce interese cresc pe mobil săptămâna asta?">
                <button type="submit" class="isf-btn">Întreabă</button>
            </form>
            <div v-else class="isf-gallery">
                <span class="isf-small">Atlas nu e pornit. Pornește de la întrebările pregătite din galeria de prompturi:</span>
                <div class="isf-gallery__links">
                    <a v-for="p in prompts" :key="p" :href="galleryHref" class="isf-chip isf-chip--sm">{{ p }}</a>
                </div>
            </div>
        </template>
    </section>
</template>

<script setup>
import { ref } from 'vue'
import { fmtInt, fmtSigned, novaUrl, askAtlas } from './format.js'

const props = defineProps({
    story: { type: Object, required: true },
    trendOk: { type: Boolean, default: false },
    minSessions: { type: Number, default: 20 },
    canAsk: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
})
defineEmits(['select'])

const question = ref('')
const galleryHref = novaUrl('/nova-ai-report?tab=prompts')
const prompts = ['Ce interese cresc acum?', 'Ce caută lumea și nu găsește?', 'Ce interese au atenție mare și vând puțin?']

function submit() {
    const q = question.value.trim()
    if (q) { askAtlas(q); question.value = '' }
}
</script>
