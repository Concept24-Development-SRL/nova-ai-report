<template>
    <LazySection title="Toate interesele" hint="Toate interesele peste prag, sortabile și filtrabile. Sesiunile și vizitatorii sunt distincți pe perioadă." section="table" :params="params" @loaded="onLoaded">
        <template #default="{ data }">
            <template v-if="data">
                <div class="isf-toolbar">
                    <div class="isf-chips" role="group" aria-label="Tip">
                        <button v-for="d in dims" :key="d.key" type="button" class="isf-chip isf-chip--sm" :class="{ 'is-on': dim === d.key }" :aria-pressed="String(dim === d.key)" @click="dim = d.key; group = ''">{{ d.label }}</button>
                    </div>
                    <label v-if="groups.length" class="isf-selectlabel">Grup de atribute
                        <select v-model="group" class="nar-k-input"><option value="">Toate</option><option v-for="g in groups" :key="g" :value="g">{{ g }}</option></select>
                    </label>
                    <input v-model="q" class="nar-k-input" type="search" placeholder="Caută un interes" aria-label="Caută un interes">
                    <button type="button" class="isf-btn" :disabled="exporting" @click="exportCsv">Exportă CSV</button>
                </div>
                <p v-if="!rows.length" class="isf-small">Niciun interes cu cel puțin {{ data.min_sessions }} sesiuni în perioadă pentru filtrul ales.</p>
                <div v-else class="isf-tablewrap">
                    <table class="isf-table isf-table--sort">
                        <thead>
                            <tr>
                                <th v-for="c in cols" :key="c.key" :class="{ 'is-num': c.num }" :aria-sort="sort === c.key ? (desc ? 'descending' : 'ascending') : 'none'">
                                    <button type="button" @click="setSort(c.key)">{{ c.label }}<i v-if="sort === c.key">{{ desc ? ' ↓' : ' ↑' }}</i></button>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in shown" :key="r.id" class="isf-clickrow" @click="$emit('select', r.id)">
                                <td>{{ r.label }}</td>
                                <td>{{ dimLabel(r.dimension) }}</td>
                                <td class="is-num">{{ r.interest }}</td>
                                <td class="is-num"><b :class="signClass(r.trend)">{{ fmtSigned(r.trend) }}</b></td>
                                <td class="is-num">{{ fmtInt(r.sessions) }}</td><td class="is-num">{{ fmtInt(r.visitors) }}</td>
                                <td class="is-num">{{ fmtInt(r.views) }}</td><td class="is-num">{{ fmtInt(r.carts) }}</td><td class="is-num">{{ fmtInt(r.wishlist) }}</td>
                                <td class="is-num">{{ fmtInt(r.purchases) }}</td><td class="is-num">{{ fmtPct(r.conversion) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button v-if="rows.length > limit" type="button" class="isf-btn" @click="limit += 50">Arată încă 50 din {{ rows.length - limit }}</button>
            </template>
        </template>
    </LazySection>
</template>

<script setup>
import { ref, computed } from 'vue'
import LazySection from './LazySection.vue'
import { fmtInt, fmtPct, fmtSigned, signClass, dimLabel, periodParams } from './format.js'

const props = defineProps({ params: { type: Object, required: true } })
defineEmits(['select'])

const dims = [{ key: '', label: 'Toate' }, { key: 'category', label: 'Categorii' }, { key: 'brand', label: 'Branduri' }, { key: 'attribute_value', label: 'Atribute' }]
const cols = [
    { key: 'label', label: 'Interes' }, { key: 'dimension', label: 'Tip' }, { key: 'interest', label: 'Interes', num: true }, { key: 'trend', label: 'Tendință', num: true },
    { key: 'sessions', label: 'Sesiuni', num: true }, { key: 'visitors', label: 'Vizitatori', num: true }, { key: 'views', label: 'Vizualiz.', num: true },
    { key: 'carts', label: 'Coșuri', num: true }, { key: 'wishlist', label: 'Dorințe', num: true }, { key: 'purchases', label: 'Comenzi', num: true }, { key: 'conversion', label: 'Conversie', num: true },
]
const all = ref([])
const dim = ref('')
const group = ref('')
const q = ref('')
const sort = ref('interest')
const desc = ref(true)
const limit = ref(50)
const exporting = ref(false)

const groups = computed(() => (dim.value === 'attribute_value' ? [...new Set(all.value.filter(r => r.dimension === 'attribute_value' && r.group).map(r => r.group))].sort() : []))
const rows = computed(() => {
    const term = q.value.trim().toLowerCase()
    const list = all.value.filter(r => (!dim.value || r.dimension === dim.value) && (!group.value || r.group === group.value) && (!term || r.label.toLowerCase().includes(term)))
    const k = sort.value, dir = desc.value ? -1 : 1
    return list.sort((a, b) => {
        const x = a[k], y = b[k]
        if (x === null || x === undefined) return 1
        if (y === null || y === undefined) return -1
        return (typeof x === 'string' ? x.localeCompare(y, 'ro') : x - y) * dir
    })
})
const shown = computed(() => rows.value.slice(0, limit.value))

function onLoaded(d) { all.value = d?.rows ?? []; limit.value = 50 }
function setSort(k) { if (sort.value === k) desc.value = !desc.value; else { sort.value = k; desc.value = k !== 'label' && k !== 'dimension' } }

async function exportCsv() {
    exporting.value = true
    try {
        const r = await Nova.request().get('/nova-vendor/nova-ai-report/kpi/interests/export', {
            params: { ...periodParams(props.params), device: props.params.device, visitor: props.params.visitor }, responseType: 'blob',
        })
        const url = URL.createObjectURL(r.data)
        const a = document.createElement('a')
        a.href = url
        a.download = props.params.from ? `interese-${props.params.from}-${props.params.to}.csv` : `interese-${props.params.days}-zile.csv`
        document.body.appendChild(a)
        a.click()
        a.remove()
        URL.revokeObjectURL(url)
    } catch (e) { /* ignorat: butonul rămâne disponibil */ }
    exporting.value = false
}
</script>
