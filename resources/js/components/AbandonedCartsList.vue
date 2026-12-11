<template>
    <Card class="nar-panel">
        <SectionHeading
            level="group"
            :title="t('Abandoned carts, one by one')"
            :note="t('Every cart abandoned in the period: what was in it, whether the customer got a reminder (or was in the control group of the automation), whether they clicked and whether the cart ended in an order. Products are the cart’s current content. Customer names are shown only to Super Admin.')"
        />

        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div class="nar-subtabs" style="margin: 0">
                <button
                    v-for="item in filters"
                    :key="item.key"
                    type="button"
                    class="nar-subtab"
                    :class="{ 'is-active': filter === item.key }"
                    @click="setFilter(item.key)"
                >{{ item.label }}</button>
            </div>
            <button type="button" class="nar-btn" :disabled="exporting" @click="exportCsv">
                {{ exporting ? t('Loading...') : t('Export CSV') }}
            </button>
        </div>

        <DataTable :columns="columns" :rows="rows" :empty="loading ? t('Loading...') : t('No abandoned carts in this period.')">
            <template #cell-abandoned_at="{ row }"><span style="white-space: nowrap">{{ when(row.abandoned_at) }}</span></template>
            <template #cell-customer="{ row }">
                <a v-if="row.customer" :href="novaUrl(`/resources/users/${row.customer.id}`)" class="nar-product-link">{{ row.customer.name || row.customer.email }}</a>
                <span v-else>{{ row.has_account ? t('Customer with an account') : t('Visitor') }}</span>
            </template>
            <template #cell-products="{ row }">{{ productsText(row) }}</template>
            <template #cell-reminder="{ row }">{{ reminderText(row) }}</template>
            <template #cell-clicked_at="{ row }">{{ row.clicked_at ? when(row.clicked_at) : '—' }}</template>
            <template #cell-recovered="{ row }">
                <template v-if="row.recovered_order">
                    <a :href="novaUrl(`/resources/orders/${row.recovered_order.id}`)" class="nar-product-link">{{ row.recovered_order.code || `#${row.recovered_order.id}` }}</a>
                    <span class="nar-text-muted"> · {{ after(row.minutes_to_recovery) }}</span>
                </template>
                <span v-else>—</span>
            </template>
        </DataTable>

        <div v-if="total > perPage" class="flex flex-wrap items-center justify-between gap-3 mt-3">
            <span class="nar-note" style="margin: 0">{{ rangeText }}</span>
            <div class="flex gap-2">
                <button type="button" class="nar-btn" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ t('Previous') }}</button>
                <button type="button" class="nar-btn" :disabled="page * perPage >= total || loading" @click="go(page + 1)">{{ t('Next') }}</button>
            </div>
        </div>
    </Card>
</template>

<script setup>
import axios from 'axios'
import dayjs from 'dayjs'
import { ref, computed, watch, onMounted } from 'vue'
import DataTable from './DataTable.vue'
import SectionHeading from './SectionHeading.vue'
import { t } from '../utils/i18n.js'

const props = defineProps({
    dateRange: { type: Object, required: true },
})

const API = '/nova-vendor/nova-ai-report/sales/abandoned-carts'

const filters = computed(() => [
    { key: 'all', label: t('All') },
    { key: 'account', label: t('With an account') },
    { key: 'guest', label: t('Without an account') },
    { key: 'recovered', label: t('Recovered') },
    { key: 'open', label: t('Not recovered') },
])

const columns = computed(() => [
    { key: 'abandoned_at', label: t('Abandoned at') },
    { key: 'customer', label: t('Customer') },
    { key: 'products', label: t('Products') },
    { key: 'cart_value', label: t('Cart value'), align: 'right', format: 'currency' },
    { key: 'reminder', label: t('Reminder') },
    { key: 'clicked_at', label: t('Email click') },
    { key: 'recovered', label: t('Order') },
])

const filter = ref('all')
const page = ref(1)
const perPage = ref(50)
const total = ref(0)
const rows = ref([])
const loading = ref(false)
const exporting = ref(false)

const client = () => (typeof Nova !== 'undefined' ? Nova.request() : axios)
const novaUrl = (path) => (typeof Nova !== 'undefined' && Nova.url ? Nova.url(path) : path)
const when = (value) => (value ? dayjs(value).format('DD.MM.YYYY HH:mm') : '—')

function params(extra = {}) {
    return { date_from: props.dateRange.from, date_to: props.dateRange.to, filter: filter.value, ...extra }
}

function productsText(row) {
    if (!row.products?.length) { return row.items_count ? `${row.items_count} ${row.items_count === 1 ? t('product') : t('products')}` : '—' }
    const names = row.products.slice(0, 2).map((item) => `${item.quantity} × ${item.name}`)

    return row.products.length > 2 ? `${names.join('; ')} +${row.products.length - 2}` : names.join('; ')
}

function reminderText(row) {
    if (row.reminder === 'sent') { return `${t('Sent on')} ${when(row.reminder_sent_at)}` }

    return row.reminder === 'control' ? t('Control group') : '—'
}

function after(minutes) {
    if (minutes === null || minutes === undefined) { return '' }
    if (minutes < 60) { return t('after :n min').replace(':n', minutes) }
    if (minutes < 2880) { return t('after :n h').replace(':n', Math.round(minutes / 60)) }

    return t('after :n days').replace(':n', Math.round(minutes / 1440))
}

const rangeText = computed(() => {
    const first = (page.value - 1) * perPage.value + 1

    return `${first}–${Math.min(page.value * perPage.value, total.value)} ${t('of')} ${total.value}`
})

async function load() {
    if (!props.dateRange?.from) { return }
    loading.value = true
    try {
        const { data } = await client().get(API, { params: params({ page: page.value }) })
        rows.value = data.rows ?? []
        total.value = data.total ?? 0
        perPage.value = data.per_page ?? 50
    } catch (e) {
        rows.value = []
        total.value = 0
    } finally {
        loading.value = false
    }
}

function setFilter(key) {
    filter.value = key
    page.value = 1
    load()
}

function go(next) {
    page.value = next
    load()
}

async function exportCsv() {
    exporting.value = true
    try {
        const response = await client().get(`${API}/export`, { params: params(), responseType: 'blob' })
        const url = URL.createObjectURL(response.data)
        const link = document.createElement('a')
        link.href = url
        link.download = `cosuri-abandonate-${props.dateRange.from}-${props.dateRange.to}.csv`
        link.click()
        URL.revokeObjectURL(url)
    } finally {
        exporting.value = false
    }
}

onMounted(load)
watch(() => [props.dateRange?.from, props.dateRange?.to], () => { page.value = 1; load() })
</script>
