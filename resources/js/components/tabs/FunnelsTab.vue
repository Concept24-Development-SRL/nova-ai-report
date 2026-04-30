<template>
    <div>
        <!-- Loading -->
        <div v-if="loading" class="text-gray-500 py-8 text-center text-sm">Loading...</div>

        <!-- Error -->
        <div v-else-if="error" class="text-red-600 py-4 text-sm">
            Failed to load: {{ error.message }}
        </div>

        <!-- Empty state -->
        <div v-else-if="funnels.length === 0" class="text-gray-400 dark:text-gray-500 py-12 text-center text-sm italic">
            No funnel data available for this period.
        </div>

        <template v-else>
            <div class="funnel-grid">
                <Card
                    v-for="funnel in funnels"
                    :key="funnel.funnel_name"
                    class="p-5"
                >
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-4">
                        {{ funnel.funnel_label || funnel.funnel_name }}
                    </h3>
                    <KpiFunnelChart
                        :steps="funnel.steps ?? []"
                        :height="funnelHeight(funnel)"
                        empty-label="No data for this period."
                        continued-label="continued to"
                        lost-label="lost"
                    />
                </Card>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, watch, onMounted, computed } from 'vue'
import axios from 'axios'
import KpiFunnelChart from '../KpiFunnelChart.vue'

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
    if (steps === 0) {
        return 200
    }
    // Step row ≈ 44px (h-9 + py), connector row ≈ 28px.
    return Math.max(200, steps * 44 + Math.max(0, steps - 1) * 28)
}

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
