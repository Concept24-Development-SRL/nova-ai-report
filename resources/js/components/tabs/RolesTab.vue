<template>
    <!-- Lista rolurilor -->
    <div v-if="!role" class="nar-roles">
        <button
            v-for="item in ROLES"
            :key="item.key"
            type="button"
            class="nar-role-card"
            @click="$emit('open-role', item.key)"
        >
            <span class="nar-role-card__eyebrow">{{ item.number }} · {{ item.eyebrow }}</span>
            <span class="nar-role-card__name">{{ item.name }}</span>
            <span class="nar-role-card__headline">{{ item.headline }}</span>
            <span class="nar-role-card__sub">{{ item.subline }}</span>
            <span class="nar-role-card__owns"><strong>Răspunde de:</strong> {{ item.owns }}</span>
            <span class="nar-role-card__meta">{{ summary(item) }}</span>
        </button>
    </div>

    <!-- Pagina unui rol -->
    <div v-else class="nar-role">
        <button type="button" class="nar-back" @click="$emit('open-role', null)">← Toate rolurile</button>

        <header class="nar-role__head">
            <span class="nar-role-card__eyebrow">{{ role.number }} · {{ role.eyebrow }}</span>
            <p class="nar-role-card__owns"><strong>Răspunde de:</strong> {{ role.owns }}</p>
        </header>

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
                    <button v-if="item.tab" type="button" class="nar-role__link" @click="$emit('open-tab', item.tab)">Vezi în Analytics › {{ tabLabel(item.tab) }}</button>
                    <button v-else-if="item.prompt" type="button" class="nar-role__link" @click="$emit('open-prompt', promptByTitle[item.prompt].content)">Întreabă în Chat BI</button>
                    <button v-else-if="item.role" type="button" class="nar-role__link" @click="$emit('open-role', item.role)">Vezi la {{ roleByKey(item.role)?.name }}</button>
                    <a v-else-if="item.href" class="nar-role__link" :href="novaUrl(item.href)">Deschide în CMS</a>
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
import { ROLES, roleByKey, cardValues } from '../../utils/roles.js'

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

const promptByTitle = computed(() => Object.fromEntries(prompts.value.map((prompt) => [prompt.title, prompt])))
const promptsOf = (item) => prompts.value.filter((prompt) => item.categories.includes(prompt.category))
const rolePrompts = computed(() => (role.value ? promptsOf(role.value) : []))

/** Un rând cu prompt apare doar dacă promptul e în galerie (poate fi șters sau redenumit de echipă). */
const visibleItems = (duty) => duty.items.filter((item) => !item.prompt || promptByTitle.value[item.prompt])

function summary(item) {
    const figures = item.responsibilities.reduce((sum, duty) => sum + duty.cards.length, item.main ? 1 : 0)
    const reports = promptsOf(item).length

    return [figures ? `${figures} cifre` : null, reports ? `${reports} rapoarte` : null].filter(Boolean).join(' · ')
}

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
