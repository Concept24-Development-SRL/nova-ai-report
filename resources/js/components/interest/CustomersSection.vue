<template>
    <section class="isf-sec" :aria-label="t('Customer profiles')">
        <header class="isf-sec__head">
            <h3 class="isf-h3">{{ t('Customer profiles') }}</h3>
            <p class="isf-small">{{ t('Segments, stages and interests of customers with an account. Aggregated only: groups under the minimum are hidden, never one person.') }}</p>
        </header>

        <LazySection :title="t('Segments and stages')" :hint="t('Customers by segment (from orders) and by stage (from browsing and orders).')" section="customers" :params="params" :node="interestKey" :loader="load">
            <template #default="{ data }">
                <template v-if="data">
                    <p v-if="!data.total" class="isf-small">{{ t('No customer profile computed yet.') }}</p>
                    <template v-else>
                        <div class="isf-cs-tiles">
                            <div class="isf-card"><span class="isf-small">{{ t('Customers with profile') }}</span><b class="isf-cs-big">{{ fmtInt(data.total) }}</b></div>
                            <div class="isf-card"><span class="isf-small">{{ t('At risk') }}</span><b class="isf-cs-big">{{ cellInt(data.risk?.at_risk?.customers) }}</b><span class="isf-small">{{ t('Orders value:') }} {{ cellMoney(data.risk?.at_risk?.value) }}</span></div>
                            <div class="isf-card"><span class="isf-small">{{ t('Lost') }}</span><b class="isf-cs-big">{{ cellInt(data.risk?.lost?.customers) }}</b><span class="isf-small">{{ t('Orders value:') }} {{ cellMoney(data.risk?.lost?.value) }}</span></div>
                        </div>

                        <div class="isf-grid-2">
                            <div class="isf-tablewrap">
                                <table class="isf-table">
                                    <thead><tr><th>{{ t('Segment') }}</th><th class="is-num">{{ t('Customers') }}</th><th class="is-num">{{ t('Orders value') }}</th><th class="is-num">{{ t('With personal-use consent') }}</th></tr></thead>
                                    <tbody>
                                        <tr v-for="s in data.segments" :key="s.segment">
                                            <td><span class="isf-help" :title="segmentHelp(s.segment)" tabindex="0">{{ segmentName(s.segment) }}</span></td>
                                            <td class="is-num">{{ fmtInt(s.customers) }}</td>
                                            <td class="is-num">{{ cellMoney(s.orders_value) }}</td>
                                            <td class="is-num">{{ cellInt(s.with_consent) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="isf-card">
                                <h4 class="isf-h4">{{ t('Stage') }}</h4>
                                <div v-for="s in data.stages" :key="s.stage" class="isf-bar">
                                    <span class="isf-bar__l"><span class="isf-help" :title="stageHelp(s.stage)" tabindex="0">{{ stageName(s.stage) }}</span></span>
                                    <span class="isf-bar__t"><i :style="{ width: Math.max(2, s.customers / maxStage(data) * 100) + '%' }" /></span>
                                    <b>{{ fmtInt(s.customers) }}</b>
                                </div>
                            </div>
                        </div>

                        <template v-if="data.tags?.length">
                            <h4 class="isf-h4">{{ t('Interest tags') }}</h4>
                            <div class="isf-tablewrap" data-testid="customers-tags">
                                <table class="isf-table">
                                    <thead><tr><th>{{ t('Tag') }}</th><th class="is-num">{{ t('Customers') }}</th><th class="is-num">{{ t('With personal-use consent') }}</th></tr></thead>
                                    <tbody>
                                        <tr v-for="tag in data.tags" :key="tag.id">
                                            <td>{{ tag.name }}</td>
                                            <td class="is-num">{{ fmtInt(tag.customers) }}</td>
                                            <td class="is-num">{{ cellInt(tag.with_consent) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>

                        <h4 class="isf-h4">{{ t('Main interests per segment') }}</h4>
                        <p class="isf-small">{{ t('Pick an interest to see how many customers have it and how many allow personal use.') }}</p>
                        <div v-for="(items, seg) in data.top_interests_by_segment" :key="seg" class="isf-cs-seg">
                            <span class="isf-cs-seg__n isf-help" :title="segmentHelp(seg)" tabindex="0">{{ segmentName(seg) }}</span>
                            <span class="isf-cs-seg__c">
                                <button v-for="i in items" :key="i.dimension + i.dim_key" type="button" class="isf-chip isf-chip--sm" :class="{ 'is-on': interestKey === i.dimension + ':' + i.dim_key }" :aria-pressed="String(interestKey === i.dimension + ':' + i.dim_key)" @click="pickInterest(i)">{{ i.label }} · {{ fmtInt(i.customers) }}</button>
                            </span>
                        </div>
                        <p v-if="!Object.keys(data.top_interests_by_segment ?? {}).length" class="isf-small">{{ t('No interest reaches the minimum number of customers.') }}</p>

                        <div v-if="data.interested" class="isf-card" data-testid="customers-interested">
                            <h4 class="isf-h4">{{ t('Interested in:') }} {{ interestLabel }}</h4>
                            <p class="isf-small">{{ t('Customers:') }} <b>{{ cellInt(data.interested.customers) }}</b> · {{ t('with personal-use consent:') }} <b>{{ cellInt(data.interested.with_consent) }}</b> · {{ t('with email consent:') }} <b>{{ cellInt(data.interested.with_email_consent) }}</b></p>
                            <button type="button" class="isf-btn isf-btn--ghost" @click="interest = null">{{ t('Clear interest') }}</button>
                        </div>

                        <p v-if="data.suppressed_cells" class="isf-small">{{ t(':n groups under :min customers are hidden.', { n: data.suppressed_cells, min: data.min_cell }) }}</p>
                    </template>
                </template>
            </template>
        </LazySection>
    </section>
</template>

<script setup>
import { SEGMENTS, SEGMENT_HELP, STAGES, STAGE_HELP } from './customerSegments'
import { ref, computed } from 'vue'
import LazySection from './LazySection.vue'
import { fmtInt, fmtMoney, fetchCustomers } from './format.js'
import { t } from '../../utils/i18n.js'

defineProps({ params: { type: Object, required: true } })

const interest = ref(null)
const interestKey = computed(() => (interest.value ? interest.value.dimension + ':' + interest.value.dim_key : null))
const interestLabel = computed(() => interest.value?.label ?? '')
const load = () => fetchCustomers(interest.value)
const pickInterest = i => { interest.value = i }

const segmentHelp = k => (SEGMENT_HELP[k] ? t(SEGMENT_HELP[k]) : '')
const stageHelp = k => (STAGE_HELP[k] ? t(STAGE_HELP[k]) : '')
const segmentName = k => (SEGMENTS[k] ? t(SEGMENTS[k]) : k)
const stageName = k => (STAGES[k] ? t(STAGES[k]) : k)
const cellInt = v => (v === null || v === undefined ? t('under minimum') : fmtInt(v))
const cellMoney = v => (v === null || v === undefined ? t('under minimum') : fmtMoney(v))
const maxStage = d => Math.max(1, ...d.stages.map(s => s.customers))
</script>

<style>
.isf-cs-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.isf-cs-big { font-size: 22px; font-weight: 600; color: var(--isf-strong); font-variant-numeric: tabular-nums; }
.isf-cs-seg { display: flex; gap: 10px 14px; align-items: flex-start; flex-wrap: wrap; }
.isf-cs-seg__n { min-width: 120px; font-weight: 600; color: var(--isf-strong); padding-top: 4px; }
.isf-cs-seg__c { display: flex; flex-wrap: wrap; gap: 6px; flex: 1 1 260px; min-width: 0; }
@media (max-width: 640px) { .isf-cs-tiles { grid-template-columns: minmax(0, 1fr); } .isf-cs-seg__n { min-width: 0; width: 100%; padding-top: 0; } }
</style>
