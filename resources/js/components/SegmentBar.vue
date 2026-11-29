<template>
    <div class="nar-segments" :class="{ 'is-disabled': scope === 'none' }" role="group" :aria-label="t('Segments')">
        <label class="nar-segments__field">
            <span>{{ t('Device') }}</span>
            <select v-model="segment.device" :disabled="scope === 'none'" @change="persistSegment">
                <option value="all">{{ t('All devices') }}</option>
                <option value="desktop">{{ t('Desktop') }}</option>
                <option value="mobile">{{ t('Mobile') }}</option>
                <option value="tablet">{{ t('Tablet') }}</option>
            </select>
        </label>
        <label class="nar-segments__field">
            <span>{{ t('Visitors') }}</span>
            <select v-model="segment.visitors" :disabled="scope === 'none'" @change="persistSegment">
                <option value="all">{{ t('All visitors') }}</option>
                <option value="new">{{ t('New visitors') }}</option>
                <option value="returning">{{ t('Returning visitors') }}</option>
            </select>
        </label>
        <label class="nar-segments__field">
            <span>{{ t('Source / medium') }}</span>
            <select v-model="segment.source" :disabled="scope === 'none'" @change="persistSegment">
                <option value="">{{ t('All sources') }}</option>
                <option v-for="option in sources" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
        </label>
        <button v-if="isActive && scope !== 'none'" type="button" class="nar-k-chip" @click="resetSegment">{{ t('Reset segments') }}</button>
        <span v-if="note" class="nar-segments__note">{{ note }}</span>
    </div>
</template>

<script setup>
import axios from 'axios'
import { ref, computed, watch, onMounted } from 'vue'
import { t } from '../utils/i18n.js'
import { segment, scope, isActive, persistSegment, resetSegment } from '../utils/segment.js'

const props = defineProps({
    dateRange: { type: Object, required: true },
})

const options = ref([])

const sources = computed(() => {
    const list = options.value.map((row) => ({ value: `${row.source}|${row.medium}`, label: `${row.source} / ${row.medium}` }))

    // O sursă aleasă mai devreme rămâne selectabilă și când perioada nouă n-o mai are.
    if (segment.source !== '' && !list.some((item) => item.value === segment.source)) {
        list.unshift({ value: segment.source, label: segment.source.replace('|', ' / ') })
    }

    return list
})

const note = computed(() => {
    return scope.value === 'none' ? t('Segments do not apply to this aggregated data.') : ''
})

async function loadOptions() {
    try {
        const client = typeof Nova !== 'undefined' ? Nova.request() : axios
        const response = await client.get('/nova-vendor/nova-ai-report/segments/options', {
            params: { date_from: props.dateRange.from, date_to: props.dateRange.to },
        })
        options.value = response.data?.sources ?? []
    } catch (e) {
        options.value = []
    }
}

onMounted(loadOptions)
watch(() => [props.dateRange.from, props.dateRange.to], loadOptions)
</script>
