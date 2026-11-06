import axios from 'axios'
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
        <div v-else-if="funnels.length === 0" class="nar-text-muted py-12 text-center text-sm italic">
            {{ t('No funnel data available for this period.') }}
        </div>

        <template v-else>
            <!-- nar-grid-2: două pâlnii pe rând de la 768px (clasele lg: nu se compilează în pachet). -->
            <div class="nar-grid-2">
                <Card
                    v-for="funnel in funnels"
                    :key="funnel.funnel_name"
                    class="p-5"
                >
                    <h3 class="nar-card-title mb-3">
                        {{ labelFunnel(funnel.funnel_name) }}
                    </h3>
                    <KpiFunnelChart :steps="funnel.steps ?? []" :height="funnelHeight(funnel)" />
                </Card>
            </div>
        </template>
    </div>
</template>

<script setup>
import KpiUnavailable from '../KpiUnavailable.vue'
import { ref, watch, onMounted, computed } from 'vue'
import KpiFunnelChart from '../KpiFunnelChart.vue'
import { t } from '../../utils/i18n.js'
import { labelFunnel } from '../../utils/labels'

const props = defineProps({
    dateRange: {
        type: Object,
        default: null,
    },
})

const loading = ref(false)
const error = ref(null)
const data = ref({})

const funnels = computed(() => data.value?.funnels ?? [])

/** Adjust funnel chart height based on step count to avoid wasted whitespace. */
function funnelHeight(funnel) {
    const steps = funnel.steps?.length ?? 0
    return Math.max(200, steps * 60 + (steps - 1) * 24)
}

// ─── Fetch ────────────────────────────────────────────────────────────────────

async function fetchData() {
    if (!props.dateRange?.from) { return }

    loading.value = true
    error.value = null

    const params = new URLSearchParams({ date_from: props.dateRange.from, date_to: props.dateRange.to })

    if (props.dateRange.compareFrom) {
        params.append('compare_from', props.dateRange.compareFrom)
        params.append('compare_to', props.dateRange.compareTo)
    }

    try {
        const client = typeof Nova !== 'undefined' ? Nova.request() : axios
        const response = await client.get(`/nova-vendor/nova-ai-report/funnels?${params}`)
        data.value = response.data ?? {}
    } catch (err) {
        error.value = err
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)
watch(() => props.dateRange, fetchData, { deep: true })
</script>
