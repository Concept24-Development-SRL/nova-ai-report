<template>
    <div v-if="state !== 'unavailable'" class="isf isf--customer" data-testid="customer-profile-card">
        <header class="isf-cp-head">
            <div class="isf-head__title">
                <span class="isf-eyebrow"><span class="isf-dot" />{{ t('BI Analyst · Customers') }}</span>
                <h3 class="isf-h1">{{ t('Customer profile') }}</h3>
            </div>
            <a class="isf-cp-link" :href="interestsUrl">{{ t('Open in BI Analyst') }}</a>
        </header>

        <div v-if="state === 'loading'" class="isf-skel__line" aria-hidden="true" />
        <p v-else-if="state === 'failed'" class="isf-small" role="alert">{{ t('The customer profile could not be loaded now. Try again in a few minutes.') }}</p>
        <p v-else-if="state === 'empty'" class="isf-small">{{ t('This customer has no profile yet. It is built overnight from orders and browsing.') }}</p>

        <template v-else-if="p">
            <div class="isf-cp-consent" :class="p.personal_use_allowed ? 'is-yes' : 'is-no'" role="status" data-testid="customer-consent-line">
                <strong>{{ t('Personal use (emails, recommendations):') }}</strong>
                <span>{{ p.personal_use_allowed ? t('allowed') : t('not allowed — no consent') }}</span>
                <span class="isf-small">{{ p.email_marketing_allowed ? t('Subscribed to the newsletter.') : t('Not subscribed to the newsletter.') }}</span>
            </div>
            <p v-if="p.statistics_refused" class="isf-small isf-cp-note" data-testid="customer-stats-refused">{{ t('The customer refused the statistics cookies: there is no profile from browsing, only the part from orders.') }}</p>
            <p v-if="p.opt_out" class="isf-small isf-cp-note" data-testid="customer-opt-out-note">{{ t('The customer objected to profiling: there are no interests and no saved profile.') }}</p>

            <div v-if="!p.has_profile && !p.opt_out" class="isf-cp-build" data-testid="customer-build">
                <template v-if="p.build_state === 'staff'">
                    <p class="isf-small" data-testid="customer-build-staff">{{ t('Staff account: excluded from profiling, so test browsing and orders do not enter the analyses.') }}</p>
                    <button type="button" class="isf-btn isf-btn--ghost" :disabled="busy" data-testid="customer-preview-button" @click="preview">{{ busy ? t('Generating…') : t('Generate a preview (staff account)') }}</button>
                    <p v-if="previewEmpty" class="isf-small" role="status" data-testid="customer-preview-empty">{{ t('There are no orders or browsing for this account, so the preview is empty.') }}</p>
                </template>
                <template v-else>
                    <p class="isf-small">{{ t('This customer has no profile yet. It is built overnight from orders and browsing.') }}</p>
                    <p v-if="p.build_state === 'statistics_refused'" class="isf-small">{{ t('Only the part from orders will be built.') }}</p>
                    <button type="button" class="isf-btn" :disabled="busy" data-testid="customer-build-button" @click="build">{{ busy ? t('Generating…') : t('Generate the profile now') }}</button>
                    <p v-if="buildEmpty" class="isf-small" role="status" data-testid="customer-build-empty">{{ t('There are no orders or browsing for this customer.') }}</p>
                </template>
            </div>
            <div v-else-if="!p.opt_out" class="isf-cp-body">
                <div v-if="previewing" class="isf-cp-preview" role="status" data-testid="customer-preview-banner">
                    <span>{{ t('Preview — the staff account does not enter profiles, segments and tags; it is not saved.') }}</span>
                    <button type="button" class="isf-btn isf-btn--ghost" data-testid="customer-preview-close" @click="closePreview">{{ t('Close the preview') }}</button>
                </div>
                <dl class="isf-cp-dl">
                    <div><dt>{{ t('Stage') }}</dt><dd><HelpTip :text="stageHelp">{{ stageLabel }}</HelpTip></dd></div>
                    <div>
                        <dt>{{ t('Segment') }}</dt>
                        <dd><HelpTip :text="segmentHelp" data-testid="customer-segment">{{ segmentLabel }}</HelpTip><HelpTip v-if="hasRfm" tag="small" :text="rfmHint" data-testid="customer-rfm"> · R {{ p.rfm.r }} · F {{ p.rfm.f }} · M {{ p.rfm.m }}</HelpTip></dd>
                    </div>
                    <div><dt>{{ t('Orders') }}</dt><dd>{{ fmtInt(p.orders_count) }} · {{ fmtMoney(p.orders_value) }}</dd></div>
                    <div><dt>{{ t('Price band') }}</dt><dd>{{ bandLabel }}<small v-if="p.price_typical"> · ~{{ fmtMoney(p.price_typical) }}</small></dd></div>
                    <div><dt>{{ t('First activity') }}</dt><dd>{{ date(p.first_seen_at ?? p.first_order_at) }}</dd></div>
                    <div><dt>{{ t('Last activity') }}</dt><dd>{{ date(p.last_seen_at ?? p.last_order_at) }}</dd></div>
                    <div><dt>{{ t('Device') }}</dt><dd>{{ deviceLabel }}</dd></div>
                    <div><dt>{{ t('Source') }}</dt><dd>{{ p.source || '–' }}</dd></div>
                    <div><dt>{{ t('County') }}</dt><dd>{{ p.region || '–' }}</dd></div>
                </dl>
                <div v-if="p.tags?.length" class="isf-cp-tags" data-testid="customer-tags">
                    <h4 class="isf-h4">{{ t('Interest tags') }}</h4>
                    <span class="isf-cs-seg__c">
                        <span v-for="tag in p.tags" :key="tag.id" class="isf-chip isf-chip--sm" :style="tag.color ? { borderColor: tag.color } : null">{{ tag.name }}</span>
                    </span>
                </div>
                <div class="isf-cp-grid">
                    <div v-if="sphere" class="isf-cp-sphere">
                        <InterestSphere compact :preset="sphere" />
                    </div>
                    <div class="isf-cp-facts">
                        <h4 class="isf-h4">{{ t('Interests') }}</h4>
                        <p v-if="!p.interests?.length" class="isf-small">{{ t('No interests from browsing yet.') }}</p>
                        <ul v-else class="isf-cp-interests">
                            <li v-for="i in p.interests" :key="i.id">
                                <span class="isf-cp-i__l">{{ i.label }}</span>
                                <span class="isf-cp-i__t"><i :style="{ width: Math.max(4, i.interest) + '%' }" /></span>
                                <b class="isf-mono">{{ i.interest }}</b>
                            </li>
                        </ul>
                        <p class="isf-small">{{ previewing ? t('Computed now (not saved):') : t('Computed:') }} {{ date(p.computed_at) }}</p>
                        <div v-if="!previewing && p.build_state !== 'staff'" class="isf-cp-refresh">
                            <button type="button" class="isf-btn isf-btn--ghost" :disabled="busy" data-testid="customer-recalculate-button" @click="build">{{ busy ? t('Recalculating…') : t('Recalculate now') }}</button>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="!previewing" class="isf-cp-optout">
                <button type="button" class="isf-cp-switch" role="switch" :aria-checked="String(p.opt_out)" :disabled="busy" data-testid="customer-opt-out-toggle" @click="onToggle">
                    <i aria-hidden="true" /><span>{{ t('The customer objected to profiling') }}</span>
                </button>
                <div v-if="confirming" class="isf-cp-confirm" role="alertdialog" aria-label="confirm" data-testid="customer-opt-out-confirm">
                    <p>{{ t('Turning this on deletes this customer\'s interests, profile and visitor links, and stops any new profile. Continue?') }}</p>
                    <div class="isf-cp-confirm__btns">
                        <button type="button" class="isf-btn" :disabled="busy" data-testid="customer-opt-out-yes" @click="saveOptOut(true)">{{ t('Yes, delete the profile') }}</button>
                        <button type="button" class="isf-btn isf-btn--ghost" :disabled="busy" @click="confirming = false">{{ t('Cancel') }}</button>
                    </div>
                </div>
            </div>
            <p v-if="saveError" class="isf-small isf-cp-err" role="alert">{{ saveError }}</p>
        </template>
    </div>
</template>

<script setup>
import { SEGMENTS, SEGMENT_HELP, STAGES, STAGE_HELP, RFM_HELP } from './interest/customerSegments'
import { ref, computed, onMounted } from 'vue'
import InterestSphere from './InterestSphere.vue'
import HelpTip from './interest/HelpTip.vue'
import { t } from '../utils/i18n.js'
import { fmtInt, fmtMoney, novaUrl } from './interest/format.js'

const props = defineProps({ resourceId: { type: [String, Number], default: null }, resourceName: { type: String, default: 'users' } })

const profile = ref(null)
const state = ref('loading')
const busy = ref(false)
const confirming = ref(false)
const saveError = ref('')
const buildEmpty = ref(false)
const previewData = ref(null)
const previewEmpty = ref(false)
const previewing = computed(() => previewData.value !== null)
const p = computed(() => previewData.value ?? profile.value)
const interestsUrl = novaUrl('/nova-ai-report?tab=interests')
const base = () => `/nova-vendor/nova-ai-report/customer-profile/${props.resourceId}`

const DEVICES = { mobile: 'Mobile', desktop: 'Desktop', tablet: 'Tablet' }
const BANDS = { low: 'Low', mid: 'Medium', high: 'High', premium: 'Premium' }
const pick = (map, key) => (key && map[key] ? t(map[key]) : '–')
const hasRfm = computed(() => (p.value?.orders_count ?? 0) > 0 && !!p.value?.rfm?.r)
const rfmHint = computed(() => t(RFM_HELP))
const segmentHelp = computed(() => (SEGMENT_HELP[p.value?.segment] ? t(SEGMENT_HELP[p.value.segment]) : ''))
const stageHelp = computed(() => (STAGE_HELP[p.value?.stage] ? t(STAGE_HELP[p.value.stage]) : ''))
const stageLabel = computed(() => pick(STAGES, p.value?.stage))
const segmentLabel = computed(() => pick(SEGMENTS, p.value?.segment))
const deviceLabel = computed(() => pick(DEVICES, p.value?.device))
const bandLabel = computed(() => pick(BANDS, p.value?.price_band))

function date(v) {
    if (!v) return '–'
    const d = new Date(String(v).replace(' ', 'T'))
    return Number.isNaN(d.getTime()) ? '–' : d.toLocaleDateString('ro-RO', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

const sphere = computed(() => {
    const items = p.value?.interests ?? []
    return items.length ? { enough_data: true, nodes: items.map(i => ({ ...i, trend: null, trend_status: 'flat' })), links: [], insights: [] } : null
})

function setProfile(data) {
    profile.value = data
    state.value = data ? 'ok' : 'empty'
}

async function load() {
    try {
        const r = await Nova.request().get(base())
        if (!('profile' in (r.data ?? {}))) { state.value = 'unavailable'; return }
        setProfile(r.data.profile)
    } catch (e) {
        const st = e?.response?.status
        state.value = st === 403 || st === 404 ? 'unavailable' : 'failed'
    }
}

function onToggle() {
    saveError.value = ''
    if (p.value.opt_out) saveOptOut(false)
    else confirming.value = true
}

async function saveOptOut(value) {
    busy.value = true
    saveError.value = ''
    try {
        const r = await Nova.request().post(`${base()}/opt-out`, { value })
        setProfile(r.data.profile)
        confirming.value = false
    } catch (e) {
        saveError.value = t('The change could not be saved. Try again.')
    } finally {
        busy.value = false
    }
}

async function build() {
    busy.value = true
    saveError.value = ''
    buildEmpty.value = false
    try {
        const r = await Nova.request().post(`${base()}/build`)
        setProfile(r.data.profile)
        buildEmpty.value = r.data.result === 'empty'
    } catch (e) {
        saveError.value = t('The profile could not be generated. Try again.')
    } finally {
        busy.value = false
    }
}

async function preview() {
    busy.value = true
    saveError.value = ''
    previewEmpty.value = false
    try {
        const r = await Nova.request().post(`${base()}/preview`)
        if (r.data.profile?.has_profile) previewData.value = r.data.profile
        else previewEmpty.value = true
    } catch (e) {
        saveError.value = t('The preview could not be generated. Try again.')
    } finally {
        busy.value = false
    }
}

function closePreview() {
    previewData.value = null
}

onMounted(load)
</script>

<style>
.isf--customer { gap: 14px; }
.isf-cp-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 8px 16px; }
.isf-cp-link { min-height: 24px; text-decoration: underline; font-size: 13px; }
.isf-cp-consent { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px; padding: 10px 14px; border-radius: 12px; border: 1px solid var(--isf-line-2); background: var(--isf-panel-2); color: var(--isf-text); }
.isf-cp-consent.is-yes { border-color: var(--isf-accent-line); background: var(--isf-accent-soft); }
.isf-cp-consent.is-no { border-color: var(--isf-insight-line); background: var(--isf-insight-1); }
.isf-cp-note { margin: 0; }
.isf-cp-build { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; }
.isf-cp-preview { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px; padding: 10px 14px; border-radius: 12px; border: 1px solid var(--isf-insight-line); background: var(--isf-insight-1); color: var(--isf-text); font-weight: 600; }
.isf-cp-refresh { margin-top: 4px; }
.isf-cp-tags { margin: 4px 0 12px; }
.isf-cp-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
.isf-cp-sphere { min-width: 0; }
.isf-cp-facts { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.isf-cp-body { display: flex; flex-direction: column; gap: 16px; }
.isf-cp-dl { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px 16px; margin: 0; }
.isf-cp-dl > div { min-width: 0; }
.isf-cp-dl dt { font-size: 12px; color: var(--isf-mut-2); }
.isf-cp-dl dd { margin: 0; font-weight: 600; color: var(--isf-strong); overflow-wrap: anywhere; }
.isf-cp-dl small { font-weight: 400; color: var(--isf-mut); }
.isf-cp-interests { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.isf-cp-interests li { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(60px, 1fr) 34px; align-items: center; gap: 10px; font-size: 13px; }
.isf-cp-i__l { overflow-wrap: anywhere; }
.isf-cp-i__t { height: 6px; border-radius: 99px; background: var(--isf-panel-2); border: 1px solid var(--isf-line); overflow: hidden; }
.isf-cp-i__t i { display: block; height: 100%; background: var(--isf-accent); }
.isf-cp-interests b { text-align: right; }
.isf-cp-optout { display: flex; flex-direction: column; gap: 10px; padding-top: 12px; border-top: 1px solid var(--isf-line); }
.isf-cp-switch { display: inline-flex; align-items: center; gap: 10px; min-height: 36px; padding: 0; border: 0; background: transparent; color: var(--isf-text); align-self: flex-start; text-align: left; }
.isf-cp-switch i { position: relative; flex: none; width: 36px; height: 20px; border-radius: 99px; background: var(--isf-line-2); }
.isf-cp-switch i::after { content: ''; position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%; background: var(--isf-panel); box-shadow: 0 0 0 1px var(--isf-line-2); }
.isf-cp-switch[aria-checked='true'] i { background: var(--isf-accent); }
.isf-cp-switch[aria-checked='true'] i::after { left: 18px; }
.isf-cp-confirm { padding: 12px 14px; border-radius: 12px; border: 1px solid var(--isf-insight-line); background: var(--isf-insight-1); display: flex; flex-direction: column; gap: 10px; }
.isf-cp-confirm__btns { display: flex; flex-wrap: wrap; gap: 8px; }
.isf-cp-err { color: var(--isf-err); }
@media (min-width: 900px) { .isf-cp-grid { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; } }
</style>
