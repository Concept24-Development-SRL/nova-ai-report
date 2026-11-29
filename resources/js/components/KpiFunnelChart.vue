<template>
    <div>
        <!-- Empty state -->
        <div
            v-if="!hasData"
            class="flex items-center justify-center nar-text-muted text-sm"
            :style="{ height: Math.max(height, 160) + 'px' }"
        >
            {{ t('No funnel data for this period.') }}
        </div>

        <!--
            Stylised funnel (SVG): tapered 3D segments, % of the first step + sessions inside each segment, step names on
            the left with a leader line in the segment colour, step-to-step conversion on the right with the biggest drop
            highlighted. Values are always written out, colour is never the only carrier of meaning.
        -->
        <svg
            v-else
            :viewBox="`0 0 ${VIEW_W} ${viewHeight}`"
            class="nar-funnel-svg"
            role="img"
            :aria-label="ariaLabel"
        >
            <g v-for="(segment, index) in segments" :key="segment.step.step_name">
                <title>{{ segment.label }}: {{ segment.count }} {{ t('sessions') }} ({{ segment.pctOfFirst }}% {{ t('of the first step') }})</title>

                <!-- Leader line + step label -->
                <line
                    :x1="LABEL_W - 6" :y1="segment.midY" :x2="segment.leftX + 6" :y2="segment.midY"
                    :stroke="segment.color" stroke-width="1.5"
                />
                <text
                    :x="LABEL_W - 14" :y="segment.midY" text-anchor="end" dominant-baseline="middle"
                    class="nar-funnel-label" font-size="13.5" font-weight="500"
                >{{ segment.label }}</text>

                <!-- Segment body (front) and top rim (3D) -->
                <path :d="segment.body" :fill="segment.color" />
                <ellipse :cx="CENTER_X" :cy="segment.top" :rx="segment.topW / 2" :ry="RIM" :fill="segment.rim" />

                <!-- Values inside the segment -->
                <text
                    :x="CENTER_X" :y="segment.midY - 4" text-anchor="middle" dominant-baseline="middle"
                    fill="#fff" font-size="16" font-weight="700"
                >{{ segment.pctOfFirst }}%</text>
                <text
                    :x="CENTER_X" :y="segment.midY + 11" text-anchor="middle" dominant-baseline="middle"
                    fill="#fff" fill-opacity="0.85" font-size="11"
                >{{ segment.count }} {{ segment.step.entered === 1 ? t('session') : t('sessions') }}</text>

                <!-- Conversion to the next step -->
                <g v-if="segment.next">
                    <text
                        :x="RIGHT_X" :y="segment.bottom + GAP / 2" dominant-baseline="middle" font-size="12"
                        :class="segment.next.isBiggestDrop ? 'nar-funnel-drop' : 'nar-funnel-next'"
                        :font-weight="segment.next.isBiggestDrop ? 600 : 400"
                    >↓ {{ segment.next.rate }}% {{ t('continue') }}<tspan v-if="segment.next.isBiggestDrop" :x="RIGHT_X" dy="15">{{ t('biggest drop') }}</tspan></text>
                </g>
            </g>
        </svg>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { labelStep } from '../utils/labels'
import { t } from '../utils/i18n'

const props = defineProps({
    steps: {
        type: Array,
        default: () => [],
    },
    height: {
        type: Number,
        default: 360,
    },
})

// Dimensiuni în pixeli reali: SVG-ul nu se mărește peste VIEW_W (vezi .nar-funnel-svg), deci textele rămân la
// mărimea celor din CMS (13,5px etichetele), iar pe un card îngust se micșorează proporțional.
const VIEW_W = 640
const LABEL_W = 200
const CENTER_X = 330
const RIGHT_X = 462
const TOP_W = 230
const BOTTOM_W = 90
const SEG_H = 42
const GAP = 12
const RIM = 7
// Culori închise pe ambele teme (textul alb din segment cere contrast >= 4.5:1): albastrul accent, chihlimbar, gri-albăstrui.
const COLORS = ['#2563EB', '#B45309', '#475569', '#1D4ED8', '#92400E', '#334155', '#1E3A8A', '#78350F']

const hasData = computed(() => props.steps.length > 0)
const first = computed(() => Number(props.steps[0]?.entered ?? 0))
const viewHeight = computed(() => RIM + props.steps.length * (SEG_H + GAP) + RIM)

/** Lighter tint of a hex colour, for the 3D rim. */
function tint(hex, amount = 0.28) {
    const n = parseInt(hex.slice(1), 16)
    const mix = (c) => Math.round(c + (255 - c) * amount)

    return `rgb(${mix(n >> 16)}, ${mix((n >> 8) & 255)}, ${mix(n & 255)})`
}

/** Index of the step whose transition to the next one keeps the smallest share (the biggest drop). */
const biggestDropIndex = computed(() => {
    let worst = -1
    let worstRate = Infinity
    props.steps.slice(0, -1).forEach((step, index) => {
        const entered = Number(step.entered)
        if (entered > 0) {
            const rate = Number(props.steps[index + 1].entered) / entered
            if (rate < worstRate) {
                worstRate = rate
                worst = index
            }
        }
    })

    // Cu o singură tranziție, „cea mai mare pierdere” nu spune nimic în plus.
    return worstRate < 1 && props.steps.length > 2 ? worst : -1
})

const segments = computed(() => {
    const count = props.steps.length
    const widthAt = (i) => TOP_W - ((TOP_W - BOTTOM_W) * i) / Math.max(count, 1)

    return props.steps.map((step, index) => {
        const top = RIM + index * (SEG_H + GAP)
        const bottom = top + SEG_H
        const topW = widthAt(index)
        const bottomW = widthAt(index + 1)
        const color = COLORS[index % COLORS.length]
        const entered = Number(step.entered)
        const nextStep = props.steps[index + 1]

        return {
            step,
            label: labelStep(step.step_name),
            count: entered.toLocaleString('ro-RO'),
            pctOfFirst: first.value > 0 ? Math.round((entered / first.value) * 100) : 0,
            top,
            bottom,
            midY: top + SEG_H / 2 + RIM / 2,
            topW,
            leftX: CENTER_X - (topW + bottomW) / 4,
            color,
            rim: tint(color),
            body: [
                `M ${CENTER_X - topW / 2} ${top}`,
                `L ${CENTER_X - bottomW / 2} ${bottom}`,
                `A ${bottomW / 2} ${RIM} 0 0 0 ${CENTER_X + bottomW / 2} ${bottom}`,
                `L ${CENTER_X + topW / 2} ${top}`,
                'Z',
            ].join(' '),
            next: nextStep
                ? {
                    rate: entered > 0 ? ((Number(nextStep.entered) / entered) * 100).toFixed(1).replace('.', ',') : '0',
                    isBiggestDrop: index === biggestDropIndex.value,
                }
                : null,
        }
    })
})

const ariaLabel = computed(() => segments.value.map((s) => `${s.label}: ${s.count} (${s.pctOfFirst}%)`).join('; '))
</script>
