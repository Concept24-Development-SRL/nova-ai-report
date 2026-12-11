<template>
    <div class="nar-agent-wrap">
        <!-- Subtab strip -->
        <div class="nar-subtabs">
            <button class="nar-subtab" :class="{ 'is-active': subTab === 'chat' }" @click="subTab = 'chat'">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                </svg>
                Chat
            </button>
            <button class="nar-subtab" :class="{ 'is-active': subTab === 'usage' }" @click="subTab = 'usage'">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>
                </svg>
                Usage
            </button>
            <button class="nar-subtab" :class="{ 'is-active': subTab === 'prompts' }" @click="subTab = 'prompts'">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>
                </svg>
                {{ __('Prompts') }}
            </button>
        </div>

        <!-- Usage subtab -->
        <UsageTab v-if="subTab === 'usage'" :date-range="dateRange" />

        <!-- Prompts subtab -->
        <PromptsTab v-else-if="subTab === 'prompts'" />

        <!-- Chat subtab -->
        <div v-else-if="subTab === 'chat'" class="nar-chat">
            <!-- Sidebar -->
            <aside class="nar-side">
                <div class="nar-side__head">
                    <button class="nar-newchat" @click="openNewTab">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        New conversation
                        <span class="nar-shortcut">Ctrl+N</span>
                    </button>
                </div>

                <div class="nar-search-wrap">
                    <svg class="nar-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input v-model="searchQuery" type="text" class="nar-search" placeholder="Caută conversații..." />
                </div>

                <div class="nar-conv-list">
                    <div v-if="loadingList" class="nar-conv-empty">Loading…</div>
                    <div v-else-if="filteredConversations.length === 0" class="nar-conv-empty">Nicio conversație</div>
                    <template v-else v-for="group in groupedConversations" :key="group.label">
                        <div class="nar-conv-group">{{ group.label }}</div>
                        <div
                            v-for="c in group.items"
                            :key="c.id"
                            class="nar-conv"
                            :class="{ 'is-active': isConvOpen(c.id), 'is-renaming': renamingId === c.id }"
                            @click="renamingId !== c.id && openTab(c.id, c.title)"
                        >
                            <div class="flex-1 min-w-0">
                                <input
                                    v-if="renamingId === c.id"
                                    ref="renameInput"
                                    v-model="renameDraft"
                                    class="nar-conv__rename"
                                    type="text"
                                    maxlength="255"
                                    @click.stop
                                    @keydown.enter.prevent="saveRename(c)"
                                    @keydown.esc.prevent="cancelRename"
                                    @blur="saveRename(c)"
                                />
                                <div v-else class="nar-conv__title">{{ c.title }}</div>
                                <div v-if="c.last_message" class="nar-conv__preview">{{ truncate(c.last_message) }}</div>
                                <div class="nar-conv__meta-row">
                                    <span class="nar-conv__meta">{{ formatCost(c.total_cost) }}</span>
                                    <template v-if="renamingId !== c.id">
                                        <button class="nar-conv__action" title="Redenumește" @click.stop="startRename(c)">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                            </svg>
                                        </button>
                                        <button class="nar-conv__action nar-conv__action--danger" title="Șterge" @click.stop="deleteConversation(c.id)">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                            </svg>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </aside>

            <!-- Right: tab bar + active chat -->
            <div class="nar-chat-right">
                <!-- Open-tab strip -->
                <div class="nar-ctab-bar">
                    <div class="nar-ctab-bar__tabs">
                        <button
                            v-for="tab in openTabs"
                            :key="tab.key"
                            class="nar-ctab"
                            :class="{ 'is-active': activeKey === tab.key, 'is-streaming': tab.streaming, 'is-finished': tab.finished }"
                            @click="activeKey = tab.key; tab.finished = false"
                        >
                            <span v-if="tab.streaming" class="nar-ctab__dot" />
                            <span v-else-if="tab.finished" class="nar-ctab__check">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="20 6 9 17 4 12"/>
                                </svg>
                            </span>
                            <span class="nar-ctab__title">{{ tab.title }}</span>
                            <span class="nar-ctab__close" @click.stop="closeTab(tab.key)">
                                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                </svg>
                            </span>
                        </button>
                        <button class="nar-ctab nar-ctab--new" title="New tab" @click="openNewTab">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                            </svg>
                        </button>
                    </div>
                    <button
                        v-if="currentTab && currentTab.convId && !currentTab.streaming"
                        class="nar-ctab nar-ctab--export"
                        :class="{ 'is-active-export': exportMode }"
                        title="Export chat"
                        @click="toggleExportMode"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                    </button>
                </div>

                <!-- Active tab content -->
                <div class="nar-chat-main">
                    <template v-if="currentTab">
                        <ChatThread
                            :messages="currentTab.messages"
                            :streaming-text="currentTab.streamingText"
                            :streaming="currentTab.streaming"
                            :export-mode="exportMode"
                            :selected-ids="selectedIds"
                            @toggle-select="toggleSelectMessage"
                        />
                        <ExportBar
                            v-if="exportMode"
                            :count="selectedIds.size"
                            :loading="exportLoading"
                            @export="runExport"
                            @cancel="cancelExport"
                        />

                        <!-- Input zone: nudge chips + textarea share same bg/border -->
                        <div class="nar-input-zone">
                            <div
                                v-if="!currentTab.streaming && !exportMode && currentTab.convId && currentTab.messages.length > 0"
                                class="nar-nudge-bar"
                            >
                                <button
                                    v-for="chip in nudgeChips"
                                    :key="chip"
                                    class="nar-nudge-chip"
                                    @click="onSend(currentTab, { text: chip, model: currentTab.modelId })"
                                >{{ chip }}</button>
                            </div>
                            <ChatInput
                                :key="currentTab.key"
                                :initial-text="currentTab.draft"
                                :busy="currentTab.streaming"
                                :initial-model="currentTab.modelId"
                                :available-models="availableModels"
                                @send="onSend(currentTab, $event)"
                                @stop="stopTab(currentTab)"
                            />
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, nextTick, watch } from 'vue'
import dayjs from 'dayjs'
import 'dayjs/locale/ro'
import html2canvas from 'html2canvas'
import ChatThread from '../bi-agent/ChatThread.vue'
import ChatInput from '../bi-agent/ChatInput.vue'
import UsageTab from './UsageTab.vue'
import PromptsTab from './PromptsTab.vue'
import ExportBar from '../bi-agent/ExportBar.vue'
import { pendingPrompt } from '../../utils/chatBridge.js'

dayjs.locale('ro')

const props = defineProps({
    dateRange: { type: Object, required: true },
    initialSubTab: { type: String, default: 'chat' },
})

const API  = '/nova-vendor/nova-ai-report/bi-agent'
const csrf = document.querySelector('meta[name="csrf-token"]')?.content

const subTab          = ref(props.initialSubTab)
const conversations   = ref([])
const loadingList     = ref(false)
const availableModels = ref([])
const defaultModelId  = ref('')
const searchQuery     = ref('')
const renamingId      = ref(null)

// ─── Export mode ──────────────────────────────────────────────────────────

const exportMode    = ref(false)
const selectedIds   = ref(new Set())

const nudgeChips = [
    'Continuă',
    'Nu am primit nimic. Continuă.',
    'Continuă analiza + grafice',
    'Continuă cu analiza',
    'Mai adaugă detalii',
]
const exportLoading = ref(null)

function toggleExportMode() {
    exportMode.value  = !exportMode.value
    selectedIds.value = new Set()
}

function cancelExport() {
    exportMode.value  = false
    selectedIds.value = new Set()
}

function toggleSelectMessage(message) {
    if (!message.id) return
    const ids = new Set(selectedIds.value)
    if (ids.has(message.id)) {
        ids.delete(message.id)
    } else {
        ids.add(message.id)
    }
    selectedIds.value = ids
}

async function runExport() {
    const tab = currentTab.value
    if (!tab || !tab.convId || exportLoading.value) return

    exportLoading.value = true

    try {
        const sections = []

        for (const msg of tab.messages) {
            if (!msg.id || !selectedIds.value.has(msg.id)) continue
            const el = document.querySelector(`[data-message-id="${msg.id}"]`)
            if (!el) continue

            if (el.querySelector('canvas')) {
                // Chart → screenshot (skip checkbox element)
                const canvas = await html2canvas(el, {
                    backgroundColor: '#ffffff',
                    scale: 2,
                    useCORS: false,
                    logging: false,
                    ignoreElements: (node) => node.classList?.contains('nar-export-check'),
                })
                sections.push(`<div class="section section--chart"><img src="${canvas.toDataURL('image/png')}" alt=""></div>`)
            } else {
                // Text or table → clone actual HTML, strip checkbox
                const clone = el.cloneNode(true)
                clone.querySelector('.nar-export-check')?.remove()
                const proseEl = clone.querySelector('.prose')
                const inner   = proseEl ? proseEl.innerHTML : clone.innerHTML
                sections.push(`<div class="section">${inner}</div>`)
            }
        }

        if (sections.length === 0) return

        const title = tab.title || 'Export'
        const html  = `<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="utf-8">
<title>${title}</title>
<style>
* { box-sizing: border-box; }
body { font-family: system-ui,-apple-system,sans-serif; background:#f9fafb; color:#111827; padding:2rem 1rem; line-height:1.65; }
.wrapper { max-width:1200px; margin:0 auto; display:flex; flex-direction:column; gap:1.25rem; }
.export-title { font-size:1.15rem; font-weight:700; color:#111827; padding-bottom:0.75rem; border-bottom:2px solid #e5e7eb; }
.section { background:#fff; border-radius:8px; padding:1.25rem 1.5rem; box-shadow:0 1px 3px rgba(0,0,0,.06); }
.section--chart { padding:0.75rem; }
img { max-width:100%; height:auto; border-radius:6px; display:block; }
h1,h2,h3,h4 { font-weight:700; margin:1rem 0 0.4rem; line-height:1.3; }
h1 { font-size:1.4rem; } h2 { font-size:1.2rem; } h3 { font-size:1.05rem; }
p { margin:0 0 0.7rem; }
ul,ol { margin:0.4rem 0 0.7rem 1.4rem; } li { margin-bottom:0.25rem; }
strong { font-weight:600; } em { font-style:italic; }
code { background:#f3f4f6; padding:0.15rem 0.4rem; border-radius:4px; font-family:monospace; font-size:.875em; }
pre { background:#f3f4f6; padding:1rem; border-radius:6px; overflow-x:auto; font-size:.875em; margin:0.75rem 0; }
pre code { background:none; padding:0; }
blockquote { border-left:3px solid #d1d5db; padding-left:1rem; color:#6b7280; margin:0.75rem 0; }
hr { border:none; border-top:1px solid #e5e7eb; margin:1rem 0; }
a { color:#6366f1; }
table { width:100%; border-collapse:collapse; font-size:.875rem; margin:.5rem 0; }
th { background:#f9fafb; text-align:left; padding:.45rem .75rem; border-bottom:2px solid #e5e7eb; font-weight:600; }
td { padding:.35rem .75rem; border-bottom:1px solid #f0f0f0; }
tr:last-child td { border-bottom:none; }
</style>
</head>
<body>
<div class="wrapper">
<h2 class="export-title">${title}</h2>
${sections.join('\n')}
</div>
</body>
</html>`

        const blob = new Blob([html], { type: 'text/html' })
        const url  = URL.createObjectURL(blob)
        const a    = document.createElement('a')
        a.href     = url
        a.download = `${title.replace(/[/\\:*?"<>|]/g, '-').trim()}.html`
        document.body.appendChild(a)
        a.click()
        document.body.removeChild(a)
        URL.revokeObjectURL(url)

        cancelExport()
    } finally {
        exportLoading.value = false
    }
}
const renameDraft     = ref('')
const renameInput     = ref(null)
let   renameSaving    = false

// ─── Tab management ───────────────────────────────────────────────────────────

const openTabs = ref([])
const activeKey = ref(null)

const currentTab = computed(() => openTabs.value.find(t => t.key === activeKey.value) || null)

let tabSeq = 0
function createTab(convId = null, title = 'New chat') {
    return reactive({
        key:           `tab-${++tabSeq}`,
        convId,
        title,
        messages:      [],
        streaming:      false,
        streamingText:  '',
        thinkingBuffer: '',
        finished:       false,
        modelId:        defaultModelId.value,
        abortCtrl:      null,
        activityTimer:  null,
        toolCallCount:  0,
    })
}

function openNewTab() {
    // Reuse existing empty "New chat" tab if one is already open.
    const empty = openTabs.value.find(t => !t.convId && t.messages.length === 0 && !t.streaming)
    if (empty) {
        activeKey.value = empty.key
        return
    }
    const tab = createTab()
    openTabs.value.push(tab)
    activeKey.value = tab.key
}

async function openTab(convId, title) {
    const existing = openTabs.value.find(t => t.convId === convId)
    if (existing) { activeKey.value = existing.key; return }
    const tab = createTab(convId, title)
    // Pre-populate last-used model from conversations list (refreshed by show endpoint after).
    const meta = conversations.value.find(cv => cv.id === convId)
    if (meta?.model) tab.modelId = meta.model
    openTabs.value.push(tab)
    activeKey.value = tab.key
    await loadTabMessages(tab)
}

function closeTab(key) {
    const tab = openTabs.value.find(t => t.key === key)
    if (tab) abortTab(tab)
    const idx = openTabs.value.findIndex(t => t.key === key)
    if (idx === -1) return
    openTabs.value.splice(idx, 1)
    if (activeKey.value === key) {
        activeKey.value = openTabs.value[Math.max(0, idx - 1)]?.key ?? openTabs.value[0]?.key ?? null
    }
}

function isConvOpen(convId) {
    const activeTab = openTabs.value.find(t => t.key === activeKey.value)
    return activeTab?.convId === convId
}

async function loadTabMessages(tab) {
    if (!tab.convId) return
    try {
        const r = await fetch(`${API}/conversations/${tab.convId}`)
        const j = await r.json()
        tab.messages = j.data?.messages || []
        if (j.data?.title) tab.title = j.data.title
        if (j.data?.model) tab.modelId = j.data.model
    } catch (e) {
        console.error('Failed to load messages', e)
    }
}

// ─── Abort / stop / timeout ───────────────────────────────────────────────────

function abortTab(tab) {
    if (tab.activityTimer) { clearTimeout(tab.activityTimer); tab.activityTimer = null }
    if (tab.abortCtrl)     { tab.abortCtrl.abort();           tab.abortCtrl     = null }
    tab.streaming = false
}

function stopTab(tab) {
    if (!tab) return
    abortTab(tab)
    if (tab.streamingText) {
        tab.messages.push({ tempId: 'a'+Date.now(), role: 'assistant', content: tab.streamingText + '\n\n_(oprit manual)_' })
        tab.streamingText = ''
    }
}

function activityTimeoutMs(tab) {
    const meta = availableModels.value.find(m => m.id === tab.modelId)
    if (meta?.speed === 'reasoning') return 180000
    if (meta?.speed === 'balanced')  return 120000
    return 60000
}

function resetActivityTimer(tab) {
    if (tab.activityTimer) clearTimeout(tab.activityTimer)
    tab.activityTimer = setTimeout(() => {
        if (!tab.streaming) return
        tab._timeoutFired = true
        abortTab(tab)
    }, activityTimeoutMs(tab))
}

// ─── Streaming / send ─────────────────────────────────────────────────────────

async function onSend(tab, { text, model: pickedModel }) {
    if (!tab || tab.streaming) return
    tab.modelId        = pickedModel
    tab.streaming       = true
    tab.streamingText   = ''
    tab.thinkingBuffer  = ''
    tab.toolCallCount   = 0
    tab.messages.push({ tempId: 'u'+Date.now(), role: 'user', content: text })

    const body = {
        conversation_id: tab.convId,
        message:         text,
        model:           pickedModel,
        date_range:      { from: props.dateRange.from, to: props.dateRange.to },
    }

    tab.abortCtrl = new AbortController()
    resetActivityTimer(tab)

    // Track error/timeout messages that are NOT persisted to DB so we can
    // re-add them after loadTabMessages clears the local messages array.
    let pendingErrorMsg = null

    try {
        const r = await fetch(`${API}/chat`, {
            method:  'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept':       'text/event-stream',
                'X-CSRF-TOKEN': csrf,
            },
            signal: tab.abortCtrl.signal,
            body:   JSON.stringify(body),
        })

        const reader  = r.body.getReader()
        const decoder = new TextDecoder()
        let   buffer  = ''

        while (true) {
            const { value, done } = await reader.read()
            if (done) break
            resetActivityTimer(tab)
            buffer += decoder.decode(value, { stream: true })
            let idx
            while ((idx = buffer.indexOf('\n\n')) !== -1) {
                const block = buffer.slice(0, idx)
                buffer = buffer.slice(idx + 2)
                const parsed = parseEventBlock(block)
                if (parsed.event === 'error') pendingErrorMsg = parsed.data.message
                handleEvent(tab, parsed)
            }
        }
    } catch (e) {
        if (e.name !== 'AbortError') {
            console.error('SSE error', e)
            pendingErrorMsg = `Eroare conexiune: ${e.message}`
        } else if (tab._timeoutFired) {
            const secs = Math.round(activityTimeoutMs(tab) / 1000)
            pendingErrorMsg = `Timeout: niciun răspuns în ${secs} de secunde. Încearcă din nou sau alege un alt model.`
        }
    } finally {
        if (tab.activityTimer) { clearTimeout(tab.activityTimer); tab.activityTimer = null }
        tab._timeoutFired = false
        tab.abortCtrl = null
        tab.streaming = false
        tab.finished  = activeKey.value !== tab.key
        // Direct answer (no tools): promote thinking buffer to visible text
        if (tab.toolCallCount === 0 && tab.thinkingBuffer) {
            tab.streamingText  = tab.thinkingBuffer
            tab.thinkingBuffer = ''
        }
        if (tab.streamingText) {
            tab.messages.push({ tempId: 'a'+Date.now(), role: 'assistant', content: tab.streamingText })
            tab.streamingText = ''
        }
        tab.thinkingBuffer = ''
        await loadConversations()
        if (tab.convId) {
            const c = conversations.value.find(cv => cv.id === tab.convId)
            if (c?.title) tab.title = c.title
            await loadTabMessages(tab)
        }
        // Re-add error after reload — loadTabMessages replaces messages with
        // server data, so temp error messages would otherwise disappear.
        if (pendingErrorMsg) {
            tab.messages.push({ tempId: 'err'+Date.now(), role: 'assistant', content: `⚠ ${pendingErrorMsg}` })
        }
    }
}

function parseEventBlock(block) {
    const lines = block.split('\n')
    let event = 'message', data = ''
    for (const line of lines) {
        if (line.startsWith('event: '))      event = line.slice(7)
        else if (line.startsWith('data: '))  data += line.slice(6)
    }
    try { return { event, data: JSON.parse(data) } } catch { return { event, data: {} } }
}

function handleEvent(tab, { event, data }) {
    if (event === 'conversation') {
        tab.convId = data.id
    } else if (event === 'token') {
        if (tab.toolCallCount === 0) {
            tab.thinkingBuffer += data.text  // hidden until we know it's a direct answer
        } else {
            tab.streamingText += data.text
        }
    } else if (event === 'tool_call_start') {
        if (tab.toolCallCount === 0) {
            tab.thinkingBuffer = ''  // discard pre-tool thinking (never shown)
        } else if (tab.streamingText) {
            // Inter-tool note: preserve as transitional message (shown muted, excluded from export)
            tab.messages.push({ tempId: 'a'+Date.now(), role: 'assistant', content: tab.streamingText, transitional: true })
        }
        tab.streamingText = ''
        tab.toolCallCount++
        tab.messages.push({ tempId: 'tc'+data.id, role: 'assistant', content: '', tool_calls: [{ id: data.id, function: { name: data.name, arguments: data.args } }] })
    } else if (event === 'tool_call_result') {
        tab.messages.push({ tempId: 'tr'+data.id, role: 'tool', tool_call_id: data.id, query_results: data.result })
    } else if (event === 'error') {
        tab.streamingText += `\n\n⚠ ${data.message}`
    } else if (event === 'warning') {
        tab.streamingText += `\n\n⚠ ${data.message}`
    }
}

// ─── Sidebar CRUD ─────────────────────────────────────────────────────────────

async function loadConfig() {
    try {
        const r = await fetch(`${API}/config`)
        const j = await r.json()
        availableModels.value = j.available_models || []
        if (j.default_model) {
            defaultModelId.value = j.default_model
            // Propagate to all open tabs that haven't started yet
            for (const tab of openTabs.value) {
                if (!tab.modelId) tab.modelId = j.default_model
            }
        }
    } catch (e) {
        console.error('Failed to load BI Agent config', e)
    }
}

async function loadConversations() {
    loadingList.value = true
    try {
        const r = await fetch(`${API}/conversations`)
        const j = await r.json()
        conversations.value = j.data || []
    } finally {
        loadingList.value = false
    }
}

async function startRename(c) {
    renamingId.value  = c.id
    renameDraft.value = c.title || ''
    await nextTick()
    const el = Array.isArray(renameInput.value) ? renameInput.value[0] : renameInput.value
    el?.focus()
    el?.select()
}

function cancelRename() {
    renamingId.value  = null
    renameDraft.value = ''
}

async function saveRename(c) {
    if (renameSaving) return
    const title = renameDraft.value.trim()
    if (!title || title === c.title) { cancelRename(); return }
    renameSaving = true
    try {
        const r = await fetch(`${API}/conversations/${c.id}`, {
            method:  'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body:    JSON.stringify({ title }),
        })
        if (!r.ok) throw new Error(`HTTP ${r.status}`)
        c.title = title
        // Sync title to open tab if this conversation is open
        const tab = openTabs.value.find(t => t.convId === c.id)
        if (tab) tab.title = title
    } catch (e) {
        console.error('Rename failed', e)
        alert('Nu s-a putut redenumi conversația.')
    } finally {
        renameSaving      = false
        renamingId.value  = null
        renameDraft.value = ''
    }
}

async function deleteConversation(id) {
    if (!confirm('Delete this conversation?')) return
    await fetch(`${API}/conversations/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf } })
    // Close the tab if open
    const tab = openTabs.value.find(t => t.convId === id)
    if (tab) closeTab(tab.key)
    await loadConversations()
}

// ─── Computed ────────────────────────────────────────────────────────────────

const filteredConversations = computed(() => {
    const q = searchQuery.value.trim().toLowerCase()
    if (!q) return conversations.value
    return conversations.value.filter(c => (c.title || '').toLowerCase().includes(q))
})

const groupedConversations = computed(() => {
    const groups = new Map()
    for (const c of filteredConversations.value) {
        const label = dayjs(c.updated_at).format('MMMM YYYY').toUpperCase()
        if (!groups.has(label)) groups.set(label, [])
        groups.get(label).push(c)
    }
    return Array.from(groups, ([label, items]) => ({ label, items }))
})

function truncate(text, len = 55) {
    if (!text) return ''
    const flat = String(text).replace(/\s+/g, ' ').trim()
    return flat.length > len ? flat.slice(0, len) + '…' : flat
}

function formatCost(c) {
    const n = Number(c)
    if (!isFinite(n) || n <= 0) return ''
    if (n < 0.01) return '<$0.01'
    return '$' + n.toFixed(n < 1 ? 3 : 2)
}

// ─── Init ─────────────────────────────────────────────────────────────────────

watch(activeKey, () => {
    if (exportMode.value) cancelExport()
})

onMounted(async () => {
    await loadConfig()
    await loadConversations()

    // O întrebare venită din pagina unui rol: tab nou de chat, cu textul completat, netrimis.
    if (pendingPrompt.value) {
        subTab.value = 'chat'
        openNewTab()
        currentTab.value.draft = pendingPrompt.value
        pendingPrompt.value = null
    }
})
</script>
