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

            <!-- Rândurile cu date: întrebarea, butoanele, apoi blocurile filei din Analytics (aceleași componente). -->
            <article v-for="item in dataItems(duty)" :key="item.text" class="nar-role__block">
                <header class="nar-role__block-head">
                    <h3 class="nar-role__question">{{ item.text }}</h3>
                    <AskActions :chat="chatText(item)" :atlas="item.text" @open-prompt="$emit('open-prompt', $event)" />
                </header>
                <template v-if="dateRange?.from">
                    <InterestSphere v-if="item.tab === 'interests'" compact :date-range="dateRange" />
                    <component :is="BLOCK_TABS[item.tab]" v-else :date-range="dateRange" :only="item.show" v-bind="item.page ? { page: item.page } : {}" />
                </template>
            </article>

            <!-- Întrebările fără bloc, la finalul secțiunii. -->
            <ul v-if="askItems(duty).length" class="nar-role__items">
                <li v-for="item in askItems(duty)" :key="item.text" class="nar-role__item">
                    <span>{{ item.text }}</span>
                    <span class="nar-role__actions">
                        <AskActions v-if="item.prompt" :chat="chatText(item)" :atlas="item.text" @open-prompt="$emit('open-prompt', $event)" />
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
                    <AskActions :chat="prompt.content" @open-prompt="$emit('open-prompt', $event)" />
                </li>
            </ul>
        </section>

        <p v-if="error" class="nar-note">Unele cifre nu s-au putut încărca.</p>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import { roleByKey, cardValues } from '../../utils/roles.js'
import AskActions from '../AskActions.vue'
import InterestSphere from '../InterestSphere.vue'
import { cachedGet } from '../../utils/blocks.js'
import AcquisitionTab from './AcquisitionTab.vue'
import EventsTab from './EventsTab.vue'
import FunnelsTab from './FunnelsTab.vue'
import PagesTab from './PagesTab.vue'
import ProductsTab from './ProductsTab.vue'
import RecommendationsTab from './RecommendationsTab.vue'
import RetentionTab from './RetentionTab.vue'
import SalesTab from './SalesTab.vue'
import SearchTab from './SearchTab.vue'
import TrafficTab from './TrafficTab.vue'
import UxTab from './UxTab.vue'

/** Filele din Analytics care pot arăta doar câteva blocuri pe un rând de rol (prop-ul `only`). */
const BLOCK_TABS = {
    acquisition: AcquisitionTab,
    events: EventsTab,
    funnels: FunnelsTab,
    pages: PagesTab,
    products: ProductsTab,
    recommendations: RecommendationsTab,
    retention: RetentionTab,
    sales: SalesTab,
    search: SearchTab,
    traffic: TrafficTab,
    ux: UxTab,
}

const props = defineProps({
    dateRange: { type: Object, default: null },
    roleKey: { type: String, default: null },
})
defineEmits(['open-role', 'open-prompt'])

const role = computed(() => roleByKey(props.roleKey))
const prompts = ref([])
const responses = ref({})
const error = ref(false)

const promptByTitle = computed(() => Object.fromEntries(prompts.value.map((prompt) => [prompt.title, prompt])))
const rolePrompts = computed(() => prompts.value.filter((prompt) => role.value?.categories.includes(prompt.category)))

const dataItems = (duty) => duty.items.filter((item) => item.tab)
/** O întrebare cu prompt apare doar dacă promptul e în galerie (poate fi șters sau redenumit de echipă). */
const askItems = (duty) => duty.items.filter((item) => !item.tab && (!item.prompt || promptByTitle.value[item.prompt]))
/** Chat BI primește promptul din galerie când există, altfel textul rândului. */
const chatText = (item) => promptByTitle.value[item.prompt]?.content ?? item.text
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
    const params = { date_from: props.dateRange.from, date_to: props.dateRange.to, compare_from: props.dateRange.compareFrom, compare_to: props.dateRange.compareTo }
    // Același cache ca blocurile de pe rânduri: un endpoint se cere o singură dată pe pagină.
    const results = await Promise.allSettled(endpoints.map((ep) => cachedGet(`/nova-vendor/nova-ai-report/${ep}`, { params })))

    error.value = results.some((result) => result.status === 'rejected')
    responses.value = Object.fromEntries(endpoints.map((ep, index) => [ep, results[index].value?.data ?? {}]))
}

onMounted(() => {
    loadPrompts()
    loadFigures()
})
watch(() => [props.roleKey, props.dateRange], loadFigures, { deep: true })
</script>
