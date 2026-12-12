<template>
    <div>
        <!-- Loading -->
        <div v-if="loading" class="nar-text-muted py-8 text-center text-sm">{{ t('Loading...') }}</div>

        <!-- Error -->
        <div v-else-if="error" class="nar-text-bad py-4 text-sm">
            {{ t('Failed to load') }}: {{ error.message }}
        </div>

        <!-- Empty state -->
        <KpiUnavailable v-else-if="data && data.available === false" />
        <template v-else>
            <div v-if="show('funnel') && funnels.length === 0" class="nar-text-muted py-12 text-center text-sm italic">
                {{ t('No funnel data available for this period.') }}
            </div>

            <!-- Pe grupe, în ordinea drumului clientului; în Roluri (`only`), doar pâlniile cerute, fără titluri de grupă.
                 nar-grid-2: două pâlnii pe rând de la 768px (clasele lg: nu se compilează în pachet). -->
            <template v-if="show('funnel')">
                <section v-for="group in groups" :key="group.key">
                    <SectionHeading v-if="group.title" :title="t(group.title)" :note="t(group.note)" />
                    <div class="nar-grid-2" :class="{ 'nar-grid-2--single': group.funnels.length === 1 }">
                        <Card
                            v-for="funnel in group.funnels"
                            :key="funnel.funnel_name"
                            class="nar-panel"
                        >
                            <h3 class="nar-card-title mb-3">
                                {{ labelFunnel(funnel.funnel_name) }}
                            </h3>
                            <KpiFunnelChart :steps="funnel.steps ?? []" :height="funnelHeight(funnel)" />
                        </Card>
                    </div>
                </section>
            </template>

            <!-- Ascuns când nu există evenimente (API-ul întoarce null) -->
            <section v-if="checkoutErrors && show('errors')">
                <SectionHeading
                    :title="t('Where customers get stuck')"
                    :note="t('Why order attempts failed: the form field or step that was rejected and the reason, with the number of attempts and of visits affected. Only field names are recorded, never what the customer typed.')"
                />

                <Card class="nar-panel">
                    <div class="nar-tile-grid mb-4">
                        <KpiCard tile :label="t('Failed attempts')" :value="checkoutErrors.attempts" format="number" icon="fas fa-exclamation-triangle" :inverse="true" />
                        <KpiCard tile :label="t('Visits affected')" :value="checkoutErrors.visits" format="number" icon="fas fa-users" :inverse="true" />
                    </div>
                    <DataTable :columns="errorColumns" :rows="errorRows" :empty="t('No failed order attempts in this period.')">
                        <template #cell-reason="{ row }"><span :title="row.reason_code || null">{{ row.reason ?? '—' }}</span></template>
                    </DataTable>
                </Card>
            </section>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, watch, onMounted, computed } from 'vue'
import KpiFunnelChart from '../KpiFunnelChart.vue'
import KpiCard from '../KpiCard.vue'
import SectionHeading from '../SectionHeading.vue'
import DataTable from '../DataTable.vue'
import { t } from '../../utils/i18n.js'
import { labelFunnel } from '../../utils/labels'
import { blockFilter, blockValues, cachedGet } from '../../utils/blocks.js'

const props = defineProps({
    dateRange: {
        type: Object,
        default: null,
    },
    only: { type: Array, default: null },
})

const show = blockFilter(props)

const loading = ref(false)
const error = ref(null)
const data = ref({})

/** În Roluri, doar pâlniile cerute („funnel:checkout”), în ordinea cerută. */
const funnels = computed(() => {
    const all = data.value?.funnels ?? []
    const wanted = blockValues(props, 'funnel')

    return wanted.length ? wanted.map((name) => all.find((funnel) => funnel.funnel_name === name)).filter(Boolean) : all
})

/**
 * Grupele filei, pe drumul clientului: drumul spre comandă, cum ajung la produse, contul, finalizarea comenzii (urmată de
 * „Unde se blochează clienții”). Ordinea din grupă e cea din config (`nova-ai-report.funnels.order`); o pâlnie pe care
 * grupele nu o știu (adăugată de un magazin) intră la „Alte pâlnii”.
 */
const GROUPS = [
    { key: 'road', title: 'The road to an order', note: 'From any visit, and from a product page, to a placed order.', funnels: ['visit_to_purchase', 'product_to_purchase'] },
    { key: 'discovery', title: 'How customers reach products', note: 'Each way of finding a product: the category list, search, content bands and the AI assistant, up to the cart or the order.', funnels: ['category_to_cart', 'search_to_purchase', 'band_to_cart', 'assistant_to_purchase'] },
    { key: 'account', title: 'Creating an account', note: 'Visitors who opened the registration form and created an account.', funnels: ['signup'] },
    { key: 'checkout', title: 'Placing the order', note: 'From the cart to the placed order: the whole road, then the order details page section by section.', funnels: ['checkout', 'checkout_steps'] },
]

const groups = computed(() => {
    if (props.only) {
        return [{ key: 'only', title: null, funnels: funnels.value }]
    }
    const known = GROUPS.flatMap((group) => group.funnels)
    const other = { key: 'other', title: 'Other funnels', note: '', funnels: [] }

    return [...GROUPS, other]
        .map((group) => ({ ...group, funnels: funnels.value.filter((funnel) => (group === other ? !known.includes(funnel.funnel_name) : group.funnels.includes(funnel.funnel_name))) }))
        .filter((group) => group.funnels.length)
})

const checkoutErrors = computed(() => data.value?.checkout_errors ?? null)

const stageLabels = {
    validation: 'Form validation',
    payment_init: 'Starting the online payment',
    order_create: 'Placing the order',
    account: 'Creating the account',
}

const fieldLabels = {
    'shipping.county': 'Delivery county',
    'shipping.city': 'Delivery city',
    'shipping.address': 'Delivery address',
    'shipping.first_name': 'First name',
    'shipping.last_name': 'Last name',
    'shipping.email': 'Email',
    'shipping.postcode': 'Postal code',
    'shipping.phone': 'Phone',
    'invoice.person_type': 'Billing type',
    'invoice.company_name': 'Company name',
    'invoice.company_cif': 'Company tax ID',
    'invoice.county': 'Billing county',
    'invoice.city': 'Billing city',
    'invoice.address': 'Billing address',
    shipping_showroom: 'Showroom',
    'locker_obj.lockerId': 'Locker',
    payment: 'Payment method',
    terms_conditions: 'Terms and conditions',
    password: 'Password',
}

const reasonLabels = {
    required: 'Missing',
    required_if: 'Missing',
    regex: 'Invalid format',
    min: 'Too short',
    digits: 'Invalid digits',
    email: 'Invalid email',
    accepted: 'Not accepted',
    romanian_cui: 'Invalid tax ID',
    exists: 'Not available',
    in: 'Not available',
    confirmed: 'Does not match',
    strong_password: 'Too weak',
    email_exists: 'Account already exists',
    custom: 'Rejected',
    order_not_created: 'Order could not be created',
    password_missing: 'Password missing',
    gateway_unavailable: 'Payment processor did not respond',
    connection_exception: 'Connection to the payment processor failed',
    connect_exception: 'Connection to the payment processor failed',
    request_exception: 'Payment processor rejected the request',
    invalid_response_exception: 'Payment processor returned an invalid response',
}

const errorColumns = computed(() => [
    { key: 'stage', label: t('Step') },
    { key: 'field', label: t('Field') },
    { key: 'reason', label: t('Reason') },
    { key: 'attempts', label: t('Attempts'), align: 'right', format: 'number' },
    { key: 'visits', label: t('Visits'), align: 'right', format: 'number' },
])

const errorRows = computed(() => (checkoutErrors.value?.rows ?? []).map((row) => ({
    ...row,
    stage: stageLabels[row.stage] ? t(stageLabels[row.stage]) : row.stage,
    field: row.field ? (fieldLabels[row.field] ? t(fieldLabels[row.field]) : row.field) : null,
    reason_code: row.reason,
    reason: row.reason ? t(reasonLabels[row.reason] ?? 'Other error') : null,
})))

/** Adjust funnel chart height based on step count to avoid wasted whitespace. */
function funnelHeight(funnel) {
    const steps = funnel.steps?.length ?? 0
    return Math.max(200, steps * 60 + (steps - 1) * 24)
}

// ─── Fetch ────────────────────────────────────────────────────────────────────

let lastKey = null

async function fetchData() {
    if (!props.dateRange?.from) { return }

    // Același interval nu se cere de două ori (onMounted + watch la prima setare a perioadei).
    const key = JSON.stringify(props.dateRange)
    if (key === lastKey) { return }
    lastKey = key

    loading.value = true
    error.value = null

    const params = new URLSearchParams({ date_from: props.dateRange.from, date_to: props.dateRange.to })

    if (props.dateRange.compareFrom) {
        params.append('compare_from', props.dateRange.compareFrom)
        params.append('compare_to', props.dateRange.compareTo)
    }

    try {
        const response = await cachedGet(`/nova-vendor/nova-ai-report/funnels?${params}`)
        data.value = response.data ?? {}
    } catch (err) {
        lastKey = null
        error.value = err
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
