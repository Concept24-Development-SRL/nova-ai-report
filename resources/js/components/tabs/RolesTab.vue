<template>
    <div class="nar-role">
        <p class="nar-role__owns"><strong>Răspunde de:</strong> {{ role.owns }}</p>

        <div v-if="role.main" class="nar-role__main">
            <KpiCard
                :label="role.main.label"
                :value="valueOf(role.main).current"
                :previous="previousOf(role.main)"
                :format="role.main.format"
                :inverse="!!role.main.inverse"
            />
        </div>

        <section v-for="duty in role.responsibilities" :key="duty.title" class="nar-role__duty">
            <SectionHeading :title="duty.title" :note="duty.outcome" />

            <div v-if="duty.cards.length" class="nar-kpi-grid">
                <KpiCard
                    v-for="card in duty.cards"
                    :key="card.label"
                    tile
                    :label="card.label"
                    :value="valueOf(card).current"
                    :previous="previousOf(card)"
                    :format="card.format"
                    :inverse="!!card.inverse"
                />
            </div>

            <ul class="nar-role__items">
                <li v-for="item in visibleItems(duty)" :key="item.text" class="nar-role__item">
                    <span>{{ item.text }}</span>
                    <span class="nar-role__actions">
                        <template v-if="item.tab || item.prompt">
                            <button type="button" class="nar-role__link" @click="$emit('open-prompt', item.prompt ? promptByTitle[item.prompt].content : item.text)">Întreabă în Chat BI</button>
                            <button v-if="canAskAtlas" type="button" class="nar-role__link" @click="askAtlas(item.text)">Întreabă Atlas</button>
                            <button v-if="item.tab" type="button" class="nar-role__link nar-role__link--quiet" @click="$emit('open-tab', item.tab)">Vezi în Analytics › {{ tabLabel(item.tab) }}</button>
                        </template>
                        <button v-else-if="item.role" type="button" class="nar-role__link" @click="$emit('open-role', item.role)">Vezi la {{ roleByKey(item.role)?.name }}</button>
                        <a v-else-if="item.href" class="nar-role__link" :href="novaUrl(item.href)">Deschide în CMS</a>
                    </span>
                </li>
            </ul>
        </section>

        <section v-if="rolePrompts.length" class="nar-role__duty">
            <SectionHeading :title="`Rapoartele rolului (${rolePrompts.length})`" note="Prompturile din galerie cu categoria rolului. Un click deschide Chat BI cu întrebarea completată; o trimiți după ce o citești." />
            <ul class="nar-role__items">
                <li v-for="prompt in rolePrompts" :key="prompt.id" class="nar-role__item">
                    <span>{{ prompt.title }}</span>
                    <button type="button" class="nar-role__link" @click="$emit('open-prompt', prompt.content)">Întreabă în Chat BI</button>
                </li>
            </ul>
        </section>

        <p v-if="error" class="nar-note">Unele cifre nu s-au putut încărca.</p>
    </div>
</template>

<script setup>
import axios from 'axios'
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import { roleByKey, cardValues } from '../../utils/roles.js'
import { hasAtlas, askAtlas } from '../interest/format.js'

const props = defineProps({
    dateRange: { type: Object, default: null },
    roleKey: { type: String, default: null },
    tabLabels: { type: Object, default: () => ({}) },
})
defineEmits(['open-role', 'open-tab', 'open-prompt'])

const role = computed(() => roleByKey(props.roleKey))
const prompts = ref([])
const responses = ref({})
const error = ref(false)

/** „Întreabă Atlas” apare doar când asistentul CMS poate răspunde (pornit și permis utilizatorului). */
const canAskAtlas = hasAtlas()

const promptByTitle = computed(() => Object.fromEntries(prompts.value.map((prompt) => [prompt.title, prompt])))
const rolePrompts = computed(() => prompts.value.filter((prompt) => role.value?.categories.includes(prompt.category)))

/** Un rând cu prompt apare doar dacă promptul e în galerie (poate fi șters sau redenumit de echipă). */
const visibleItems = (duty) => duty.items.filter((item) => !item.prompt || promptByTitle.value[item.prompt])

const tabLabel = (key) => props.tabLabels[key] ?? key
const novaUrl = (path) => (typeof Nova !== 'undefined' && Nova.url ? Nova.url(path) : path)

const valueOf = (card) => cardValues(card, responses.value[card.ep] ?? {})
/** Variația apare doar când perioada are comparație. */
const previousOf = (card) => (props.dateRange?.compareFrom ? valueOf(card).previous : null)

async function loadPrompts() {
    try {
        const response = await fetch('/nova-vendor/nova-ai-report/bi-agent/prompts')
        prompts.value = (await response.json()).prompts ?? []
    } catch (e) {
        prompts.value = []
    }
}

/** Pagina rolului cere doar endpoint-urile cardurilor ei, o dată fiecare. */
async function loadFigures() {
    if (!role.value || !props.dateRange?.from) {
        return
    }

    const cards = [role.value.main, ...role.value.responsibilities.flatMap((duty) => duty.cards)].filter(Boolean)
    const endpoints = [...new Set(cards.map((card) => card.ep))]
    const params = new URLSearchParams({ date_from: props.dateRange.from, date_to: props.dateRange.to })

    if (props.dateRange.compareFrom) {
        params.append('compare_from', props.dateRange.compareFrom)
        params.append('compare_to', props.dateRange.compareTo)
    }

    const client = typeof Nova !== 'undefined' ? Nova.request() : axios
    const results = await Promise.allSettled(endpoints.map((ep) => client.get(`/nova-vendor/nova-ai-report/${ep}?${params}`)))

    error.value = results.some((result) => result.status === 'rejected')
    responses.value = Object.fromEntries(endpoints.map((ep, index) => [ep, results[index].value?.data ?? {}]))
}

onMounted(() => {
    loadPrompts()
    loadFigures()
})
watch(() => [props.roleKey, props.dateRange], loadFigures, { deep: true })
</script>
