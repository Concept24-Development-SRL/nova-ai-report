<template>
    <div class="narp-tab">
        <!-- Toolbar -->
        <div class="narp-toolbar">
            <input v-model="search" class="narp-search" :placeholder="__('Search prompts…')" />
            <select v-model="filter" class="narp-filter" :aria-label="__('Category')">
                <option value="">{{ __('All categories') }}</option>
                <option value="@mine">{{ __('Private') }}</option>
                <option value="@scheduled">{{ __('Scheduled (alerts and reports)') }}</option>
                <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                <option value="@none">{{ __('No category') }}</option>
            </select>
            <button class="narp-btn-add" @click="startCreate">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                </svg>
                {{ __('New prompt') }}
            </button>
        </div>

        <!-- Split content -->
        <div class="narp-content">
            <!-- Left: list -->
            <div class="narp-list-wrap">
                <div v-if="loading" class="narp-state">…</div>
                <div v-else-if="!filtered.length" class="narp-state">{{ __('No prompts defined') }}</div>
                <div v-else class="narp-list">
                    <template v-for="g in grouped" :key="g.name">
                        <button type="button" class="narp-group" :aria-expanded="isOpen(g) ? 'true' : 'false'" @click="toggleGroup(g)">
                            <svg class="narp-chevron" :class="{ 'narp-chevron--open': isOpen(g) }" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                            {{ g.special ? __(g.special) : g.name }} <span>{{ g.items.length }}</span>
                            <span v-if="g.scheduled" class="narp-group-sched">{{ g.scheduled }} ⏱</span>
                        </button>
                        <template v-if="isOpen(g)">
                        <div
                            v-for="p in g.items"
                            :key="p.id"
                            class="narp-item"
                            :class="{ 'narp-item--active': selectedId === p.id }"
                            @click="selectPrompt(p)"
                        >
                            <div class="narp-item-title">
                                {{ p.title }}
                                <span v-if="p.personal" class="narp-badge">{{ __('Private') }}</span>
                            </div>
                            <div class="narp-item-preview">{{ p.content.substring(0, 90) }}{{ p.content.length > 90 ? '…' : '' }}</div>
                            <div v-if="p.alert_enabled" class="narp-item-sched">
                                ⏱ {{ p.alert_mode === 'report' ? __('Report') : __('Alert') }} · {{ __(everyKey(p.alert_interval_minutes || 1440), { n: String(everyN(p.alert_interval_minutes || 1440)) }) }}{{ scheduleWindow(p) }}
                            </div>
                        </div>
                        </template>
                    </template>
                </div>
            </div>

            <!-- Right: detail / edit / empty -->
            <div class="narp-detail">
                <!-- Edit / Create form -->
                <template v-if="editMode">
                    <div class="narp-form">
                        <div class="narp-form-header">{{ editingId ? __('Edit prompt') : __('New prompt') }}</div>
                        <div class="narp-field">
                            <label class="narp-label">{{ __('Title') }}</label>
                            <input v-model="form.title" class="narp-input" maxlength="255" />
                        </div>
                        <div class="narp-field">
                            <label class="narp-label" for="narp-category">{{ __('Category') }}</label>
                            <input id="narp-category" v-model="form.category" class="narp-input" maxlength="60" list="narp-categories" :placeholder="__('e.g. Sales, Customers, Stock')" />
                            <datalist id="narp-categories">
                                <option v-for="c in categories" :key="c" :value="c" />
                            </datalist>
                        </div>
                        <div class="narp-field">
                            <span class="narp-label">{{ __('Visibility') }}</span>
                            <div class="narp-visibility" role="radiogroup" :aria-label="__('Visibility')">
                                <label class="narp-check">
                                    <input v-model="form.personal" type="radio" :value="false" />
                                    <span>{{ __('Shared with the team') }}</span>
                                </label>
                                <label class="narp-check">
                                    <input v-model="form.personal" type="radio" :value="true" />
                                    <span>{{ __('Private (only me)') }}</span>
                                </label>
                            </div>
                        </div>
                        <div class="narp-field">
                            <label class="narp-label">{{ __('Content') }}</label>
                            <textarea v-model="form.content" class="narp-textarea" rows="12" maxlength="5000" />
                        </div>
                        <div class="narp-field narp-alert">
                            <label class="narp-check">
                                <input v-model="form.alert_enabled" type="checkbox" />
                                <span><b>{{ __('Run on a schedule') }}</b> — {{ __('the BI Analyst runs the prompt by itself, at the chosen times') }}</span>
                            </label>
                            <template v-if="form.alert_enabled">
                                <div class="narp-visibility narp-mode" role="radiogroup" :aria-label="__('Type')">
                                    <label class="narp-check">
                                        <input v-model="form.alert_mode" type="radio" value="alert" />
                                        <span><b>{{ __('Alert') }}</b> — {{ __('only when the condition is met') }}</span>
                                    </label>
                                    <label class="narp-check">
                                        <input v-model="form.alert_mode" type="radio" value="report" />
                                        <span><b>{{ __('Report') }}</b> — {{ __('delivered every time, as a conversation in Atlas') }}</span>
                                    </label>
                                </div>
                                <div class="narp-alert-row">
                                    <label class="narp-label" for="narp-every">{{ __('Frequency') }}</label>
                                    <select id="narp-every" v-model.number="form.alert_interval_minutes" class="narp-filter">
                                        <option v-for="h in alertOptions" :key="h" :value="h">{{ __(everyKey(h), { n: String(everyN(h)) }) }}</option>
                                    </select>
                                    <template v-if="form.alert_interval_minutes < 1440">
                                        <label class="narp-label" for="narp-from">{{ __('Between') }}</label>
                                        <select id="narp-from" v-model.number="form.alert_from" class="narp-filter">
                                            <option v-for="m in startTimes" :key="m" :value="m">{{ hour(m) }}</option>
                                        </select>
                                        <label class="narp-label" for="narp-to">{{ __('and') }}</label>
                                        <select id="narp-to" v-model.number="form.alert_to" class="narp-filter">
                                            <option v-for="m in endTimes" :key="m" :value="m">{{ hour(m) }}</option>
                                        </select>
                                    </template>
                                    <template v-else>
                                        <label class="narp-label" for="narp-at">{{ __('At') }}</label>
                                        <select id="narp-at" v-model.number="form.alert_from" class="narp-filter">
                                            <option v-for="m in startTimes" :key="m" :value="m">{{ hour(m) }}</option>
                                        </select>
                                    </template>
                                </div>
                                <label class="narp-check">
                                    <input v-model="form.alert_email" type="checkbox" />
                                    <span><b>{{ __('Send by email') }}</b> — <template v-if="form.alert_mode === 'report'">{{ __('on every run') }}</template><template v-else>{{ __('when the alert opens') }}</template></span>
                                </label>
                                <div v-if="form.alert_email" class="narp-field">
                                    <label class="narp-label" for="narp-recipients">{{ __('Recipients') }}</label>
                                    <textarea id="narp-recipients" v-model="form.recipients_text" class="narp-textarea" rows="3" :placeholder="__('One email address per line, or separated by commas (max 10)')" />
                                    <p class="narp-hint">{{ __('The email contains the alert data, including customer data.') }}</p>
                                    <p v-for="(msg, i) in saveErrors" :key="i" class="narp-hint" style="color:#b91c1c">{{ msg }}</p>
                                </div>
                                <p class="narp-hint">{{ __('Estimated cost') }}: ~{{ estimate.runs }} {{ __('runs / month') }} × {{ money(avgRunCost) }} ≈ <b>{{ money(estimate.cost) }} / {{ __('month') }}</b>. <template v-if="form.alert_mode === 'alert'">{{ __('Write the prompt as a condition, e.g. “Alert me if yesterday’s sales are more than 30% below the 4-week average.”') }}</template></p>
                            </template>
                        </div>
                        <div class="narp-form-actions">
                            <button
                                class="narp-btn narp-btn--accent"
                                :disabled="saving || !form.title.trim() || !form.content.trim()"
                                @click="savePrompt"
                            >
                                {{ saving ? '…' : __('Save') }}
                            </button>
                            <button class="narp-btn" @click="cancelEdit">{{ __('Cancel') }}</button>
                        </div>
                    </div>
                </template>

                <!-- View selected prompt -->
                <template v-else-if="selected">
                    <div class="narp-view">
                        <p v-if="selected.alert_enabled" class="narp-alert-info">
                            <b>{{ selected.alert_mode === 'report' ? __('Scheduled report') : __('Alert') }}:</b> {{ __(everyKey(selected.alert_interval_minutes || 1440), { n: String(everyN(selected.alert_interval_minutes || 1440)) }) }}{{ scheduleWindow(selected) }}
                            <template v-if="selected.alert_last_run_at"> · {{ __('last run') }} {{ when(selected.alert_last_run_at) }}: <span :class="'narp-status narp-status--' + selected.alert_last_status">{{ __(statusKey(selected.alert_last_status)) }}</span><template v-if="selected.alert_last_summary"> — {{ selected.alert_last_summary }}</template></template>
                            <template v-if="selected.alert_next_run_at"> · {{ __('next') }} {{ when(selected.alert_next_run_at) }}</template>
                        </p>
                        <div class="narp-view-header">
                            <div>
                                <h3 class="narp-view-title">{{ selected.title }}</h3>
                                <div class="narp-view-meta">
                                    {{ selected.category || __('No category') }}
                                    <span class="narp-badge">{{ selected.personal ? __('Private') : __('Shared with the team') }}</span>
                                </div>
                            </div>
                            <div class="narp-view-actions">
                                <button class="narp-btn narp-btn--small" @click="editPrompt(selected)">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                    </svg>
                                    {{ __('Edit prompt') }}
                                </button>
                                <button class="narp-btn narp-btn--danger narp-btn--small" @click="deletePrompt(selected.id)">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                    </svg>
                                    Delete
                                </button>
                            </div>
                        </div>
                        <div class="narp-view-content">{{ selected.content }}</div>
                    </div>
                </template>

                <!-- Empty state -->
                <template v-else>
                    <div class="narp-empty-detail">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="opacity:0.3">
                            <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>
                        </svg>
                        <p>{{ __('Select a prompt from the list') }}</p>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'

const API  = '/nova-vendor/nova-ai-report/bi-agent/prompts'
const csrf = document.querySelector('meta[name="csrf-token"]')?.content

const prompts    = ref([])
const loading    = ref(false)
const saving     = ref(false)
const saveErrors = ref([])
const search     = ref('')
const selectedId = ref(null)
const editMode   = ref(false)
const editingId  = ref(null)
const filter     = ref('')
const blankAlert = { alert_enabled: false, alert_mode: 'alert', alert_interval_minutes: 1440, alert_from: 480, alert_to: 1440, alert_email: false, recipients_text: '' }
const form       = ref({ title: '', content: '', category: '', personal: false, ...blankAlert })
const avgRunCost   = ref(0.12)
const alertOptions = ref([5, 30, 60, 120, 180, 360, 720, 1440, 10080, 43200])

/* cheile de traducere se traduc în template (`__()`); din script, Nova.__ nu vede traducerile pachetului */
/* orele programului sunt minute din zi, din 30 în 30 (08:30 = 510) */
const hour = m => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0')
const startTimes = Array.from({ length: 48 }, (_, i) => i * 30)
const endTimes = Array.from({ length: 48 }, (_, i) => (i + 1) * 30)
const money = v => '$' + Number(v).toFixed(v < 1 ? 3 : 2)
/* frecvența e în minute: sub o oră „la :n minute”, apoi „la :n ore”, zilnic (1440), săptămânal (10080) */
const everyKey = m => m < 60 ? 'Every :n minutes' : m === 60 ? 'Every hour' : m < 1440 ? 'Every :n hours' : m === 1440 ? 'Daily' : m === 10080 ? 'Weekly (Monday)' : 'Monthly (on the 1st)'
const everyN = m => m < 60 ? m : m / 60
const scheduleWindow = p => {
    if ((p.alert_interval_minutes || 1440) >= 1440) return ', ' + hour(p.alert_from ?? 480)
    const from = p.alert_from ?? 0, to = p.alert_to ?? 1440
    return from === 0 && to === 1440 ? '' : ', ' + hour(from) + '–' + hour(to)
}
const statusKey = s => ({ alert: 'ALERT', ok: 'OK', unclear: 'unclear', failed: 'failed', done: 'delivered' }[s] || s)
const when = v => v ? new Date(v).toLocaleString(undefined, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : ''

/* rulări pe lună ca în Prompt::alertRunsPerMonth(), × costul mediu al unui raport */
const estimate = computed(() => {
    const every = form.value.alert_interval_minutes || 1440
    let runs
    if (every >= 1440) runs = every === 43200 ? 1 : every === 10080 ? 30 / 7 : 30
    else {
        const from = form.value.alert_from ?? 0
        const to = form.value.alert_to > from ? form.value.alert_to : 1440
        runs = Math.ceil((to - from) / every) * 30
    }
    return { runs: Math.round(runs), cost: runs * avgRunCost.value }
})

const fold = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const categories = computed(() => [...new Set(prompts.value.map(p => p.category).filter(Boolean))].sort((a, b) => a.localeCompare(b)))

/* căutarea ignoră diacriticele și cere toate cuvintele (în titlu, conținut sau categorie) */
const filtered = computed(() => {
    const words = fold(search.value).split(/\s+/).filter(Boolean)
    return prompts.value.filter(p => {
        if (filter.value === '@mine' && !p.personal) return false
        if (filter.value === '@none' && p.category) return false
        if (filter.value === '@scheduled' && !p.alert_enabled) return false
        if (filter.value && filter.value[0] !== '@' && p.category !== filter.value) return false
        const hay = fold(p.title + ' ' + p.content + ' ' + (p.category || ''))
        return words.every(w => hay.includes(w))
    })
})

/* grupată: întâi prompturile personale, apoi categoriile în ordine alfabetică, la final cele fără categorie */
const grouped = computed(() => {
    const mine = filtered.value.filter(p => p.personal)
    const groups = mine.length && filter.value !== '@mine' ? [{ name: '@mine', special: 'Private', items: mine }] : []
    const rest = filter.value === '@mine' ? mine : filtered.value.filter(p => !p.personal)
    const byCat = {}
    rest.forEach(p => { (byCat[p.category || ''] ||= []).push(p) })
    Object.keys(byCat).sort((a, b) => (a === '') - (b === '') || a.localeCompare(b))
        .forEach(k => groups.push({ name: k || '@none', special: k ? null : 'No category', items: byCat[k] }))
    groups.forEach(g => { g.scheduled = g.items.filter(p => p.alert_enabled).length })
    return groups
})

/* grupurile se pliază: închise implicit (mai puțin „Private” și grupul promptului ales); deschise toate cât se caută sau se filtrează */
const openGroups = ref(new Set(['@mine']))
const isOpen = g => search.value.trim() !== '' || filter.value !== '' || openGroups.value.has(g.name) || g.items.some(p => p.id === selectedId.value)
function toggleGroup(g) {
    const s = new Set(openGroups.value)
    if (isOpen(g)) {
        s.delete(g.name)
        if (g.items.some(p => p.id === selectedId.value)) selectedId.value = null
    } else s.add(g.name)
    openGroups.value = s
}

const selected = computed(() => prompts.value.find(p => p.id === selectedId.value) || null)

async function load() {
    loading.value = true
    try {
        const r = await fetch(API)
        const j = await r.json()
        prompts.value = j.prompts || []
        if (j.avg_run_cost) avgRunCost.value = j.avg_run_cost
        if (j.alert_options) alertOptions.value = j.alert_options
    } finally {
        loading.value = false
    }
}

function selectPrompt(p) {
    selectedId.value = p.id
    editMode.value   = false
}

function startCreate() {
    editingId.value  = null
    selectedId.value = null
    form.value       = { title: '', content: '', category: filter.value && filter.value[0] !== '@' ? filter.value : '', personal: filter.value === '@mine', ...blankAlert }
    editMode.value   = true
}

function editPrompt(p) {
    editingId.value = p.id
    form.value      = {
        title: p.title, content: p.content, category: p.category || '', personal: !!p.personal,
        alert_enabled: !!p.alert_enabled, alert_mode: p.alert_mode || 'alert', alert_interval_minutes: p.alert_interval_minutes || 1440,
        alert_from: p.alert_from ?? ((p.alert_interval_minutes || 1440) >= 1440 ? 480 : 0), alert_to: p.alert_to ?? 1440,
        alert_email: !!p.alert_email, recipients_text: (p.alert_recipients || []).join('\n'),
    }
    editMode.value  = true
}

function cancelEdit() {
    editMode.value  = false
    editingId.value = null
}

async function savePrompt() {
    if (saving.value) return
    saving.value = true
    saveErrors.value = []
    try {
        const { recipients_text, ...payload } = form.value
        const recipients = payload.alert_email ? recipients_text.split(/[\s,;]+/).filter(Boolean) : []
        const url    = editingId.value ? `${API}/${editingId.value}` : API
        const method = editingId.value ? 'PATCH' : 'POST'
        const r = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ ...payload, category: form.value.category.trim() || null, alert_recipients: recipients }),
        })
        const j = await r.json()
        if (r.status === 422) {
            saveErrors.value = Object.values(j.errors || {}).flat()
            return
        }
        editMode.value  = false
        editingId.value = null
        if (j.prompt?.id) selectedId.value = j.prompt.id
        await load()
    } finally {
        saving.value = false
    }
}

async function deletePrompt(id) {
    if (!window.confirm('Delete this prompt?')) return
    await fetch(`${API}/${id}`, {
        method: 'DELETE',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
    })
    if (selectedId.value === id) selectedId.value = null
    prompts.value = prompts.value.filter(p => p.id !== id)
}

onMounted(load)
</script>

<style scoped>
.narp-tab {
    flex: 1;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    background: var(--ai-bg);
}

/* ─── Toolbar ─── */
.narp-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--ai-border);
    flex-shrink: 0;
}

.narp-search {
    flex: 1;
    max-width: 320px;
    padding: 0.35rem 0.65rem;
    border: 1px solid var(--ai-border);
    border-radius: var(--ai-radius-sm);
    background: var(--ai-bg-soft);
    color: var(--ai-text);
    font-size: 0.82rem;
    outline: none;
    transition: border-color 0.15s;
}
.narp-search:focus { border-color: var(--ai-accent); }

.narp-btn-add {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.75rem;
    background: var(--ai-accent);
    color: #fff;
    border: none;
    border-radius: var(--ai-radius-sm);
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s;
    white-space: nowrap;
}
.narp-btn-add:hover { background: var(--ai-accent-hover); }

.narp-filter {
    padding: 0.35rem 0.5rem;
    border: 1px solid var(--ai-border);
    border-radius: var(--ai-radius-sm);
    background: var(--ai-bg-soft);
    color: var(--ai-text);
    font-size: 0.82rem;
    max-width: 200px;
}
.narp-group {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    width: 100%;
    border: 0;
    border-bottom: 1px solid var(--ai-border);
    text-align: left;
    cursor: pointer;
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 0.45rem 0.85rem;
    background: var(--ai-bg-soft);
    border-bottom: 1px solid var(--ai-border);
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--ai-text-muted);
}
.narp-group span { font-weight: 500; color: var(--ai-text-faint); margin-left: 0.1rem; }
.narp-group:hover { color: var(--ai-text); }
.narp-group .narp-group-sched { margin-left: auto; color: #92400e; font-weight: 600; text-transform: none; letter-spacing: 0; }
.dark .narp-group .narp-group-sched { color: #fcd34d; }
.narp-chevron { flex: none; transition: transform 0.15s; }
.narp-chevron--open { transform: rotate(90deg); }
.narp-item-sched { margin-top: 0.3rem; font-size: 0.72rem; font-weight: 600; color: #92400e; }
.dark .narp-item-sched { color: #fcd34d; }
.narp-badge {
    display: inline-block;
    margin-left: 0.35rem;
    padding: 0 0.4rem;
    border-radius: 999px;
    background: var(--ai-accent-light);
    color: var(--ai-accent);
    font-size: 0.66rem;
    font-weight: 600;
    vertical-align: middle;
}
.narp-view-meta { margin-top: 0.3rem; font-size: 0.78rem; color: var(--ai-text-muted); }
.narp-visibility { display: flex; flex-wrap: wrap; gap: 0.5rem 1.25rem; }
.narp-alert { border: 1px solid var(--ai-border); border-radius: var(--ai-radius-sm); padding: 0.65rem 0.75rem; background: var(--ai-bg-soft); }
.narp-alert-row { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 0.6rem; margin-top: 0.6rem; }
.narp-alert-row .narp-label { margin: 0; }
.narp-hint { margin: 0.55rem 0 0; font-size: 0.78rem; color: var(--ai-text-muted); line-height: 1.5; }
.narp-alert-info { margin: 0 0 0.75rem; padding: 0.5rem 0.75rem; border-radius: var(--ai-radius-sm); background: var(--ai-bg-soft); border: 1px solid var(--ai-border); font-size: 0.8rem; color: var(--ai-text); }
.narp-badge--alert { background: #fef3c7; color: #92400e; }
.dark .narp-badge--alert { background: #451a03; color: #fcd34d; }
.narp-status--alert, .narp-status--failed { color: var(--ai-red); font-weight: 600; }
.narp-status--ok, .narp-status--done { color: #15803d; font-weight: 600; }
.narp-mode { margin-top: 0.55rem; }
.narp-check { display: inline-flex; align-items: center; gap: 0.45rem; font-size: 0.84rem; color: var(--ai-text); cursor: pointer; }

/* ─── Split layout ─── */
.narp-content {
    flex: 1;
    display: flex;
    overflow: hidden;
}

/* ─── List ─── */
.narp-list-wrap {
    width: 280px;
    flex-shrink: 0;
    border-right: 1px solid var(--ai-border);
    overflow-y: auto;
    background: var(--ai-bg);
}

.narp-state {
    padding: 2rem 1rem;
    text-align: center;
    color: var(--ai-text-faint);
    font-size: 0.82rem;
}

.narp-list { display: flex; flex-direction: column; }

.narp-item {
    padding: 0.65rem 0.85rem;
    border-bottom: 1px solid var(--ai-border-soft);
    cursor: pointer;
    transition: background 0.12s;
}
.narp-item:hover { background: var(--ai-bg-soft); }
.narp-item--active {
    background: var(--ai-accent-light);
    border-left: 3px solid var(--ai-accent);
    padding-left: calc(0.85rem - 3px);
}

.narp-item-title {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--ai-text);
    margin-bottom: 0.15rem;
}
.narp-item-preview {
    font-size: 0.75rem;
    color: var(--ai-text-muted);
    line-height: 1.4;
    max-height: 2.8em;
    overflow: hidden;
}

/* ─── Detail panel ─── */
.narp-detail {
    flex: 1;
    overflow-y: auto;
    padding: 1rem 1.25rem;
    background: var(--ai-bg);
}

.narp-empty-detail {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    height: 100%;
    gap: 0.75rem;
    color: var(--ai-text-faint);
    font-size: 0.85rem;
}

/* ─── View mode ─── */
.narp-view-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid var(--ai-border);
}
.narp-view-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--ai-text);
    margin: 0;
}
.narp-view-actions { display: flex; gap: 0.4rem; flex-shrink: 0; }
.narp-view-content {
    font-size: 0.87rem;
    color: var(--ai-text);
    line-height: 1.75;
    white-space: pre-line;
}

/* ─── Form ─── */
.narp-form { display: flex; flex-direction: column; gap: 0.75rem; }

.narp-form-header {
    font-size: 1rem;
    font-weight: 700;
    color: var(--ai-text);
    padding-bottom: 0.5rem;
    border-bottom: 1px solid var(--ai-border);
}

.narp-field { display: flex; flex-direction: column; gap: 0.25rem; }

.narp-label {
    font-size: 0.72rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--ai-text-muted);
}

.narp-input,
.narp-textarea {
    width: 100%;
    padding: 0.45rem 0.65rem;
    border: 1px solid var(--ai-border);
    border-radius: var(--ai-radius-sm);
    background: var(--ai-bg-soft);
    color: var(--ai-text);
    font-size: 0.87rem;
    font-family: inherit;
    outline: none;
    box-sizing: border-box;
    transition: border-color 0.15s;
}
.narp-input:focus,
.narp-textarea:focus { border-color: var(--ai-accent); }
.narp-textarea { resize: vertical; }

.narp-form-actions { display: flex; gap: 0.5rem; margin-top: 0.25rem; }

/* ─── Buttons ─── */
.narp-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.4rem 0.85rem;
    border: 1px solid var(--ai-border);
    background: var(--ai-bg);
    color: var(--ai-text-muted);
    border-radius: var(--ai-radius-sm);
    font-size: 0.82rem;
    font-weight: 500;
    cursor: pointer;
    transition: background 0.15s;
}
.narp-btn:hover { background: var(--ai-bg-muted); }
.narp-btn--accent { background: var(--ai-accent); color: #fff; border-color: var(--ai-accent); }
.narp-btn--accent:hover { background: var(--ai-accent-hover); }
.narp-btn--accent:disabled { opacity: 0.5; cursor: not-allowed; }
.narp-btn--danger { color: var(--ai-red); border-color: var(--ai-red); }
.narp-btn--danger:hover { background: #fee2e2; }
.dark .narp-btn--danger:hover { background: #450a0a; }
.narp-btn--small { padding: 0.3rem 0.6rem; font-size: 0.78rem; }
</style>
