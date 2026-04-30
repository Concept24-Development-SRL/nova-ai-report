<template>
    <div class="narp-tab">
        <!-- Toolbar -->
        <div class="narp-toolbar">
            <input v-model="search" class="narp-search" :placeholder="__('Search prompts…')" />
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
                    <div
                        v-for="p in filtered"
                        :key="p.id"
                        class="narp-item"
                        :class="{ 'narp-item--active': selectedId === p.id }"
                        @click="selectPrompt(p)"
                    >
                        <div class="narp-item-title">{{ p.title }}</div>
                        <div class="narp-item-preview">{{ p.content.substring(0, 90) }}{{ p.content.length > 90 ? '…' : '' }}</div>
                    </div>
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
                            <label class="narp-label">{{ __('Content') }}</label>
                            <textarea v-model="form.content" class="narp-textarea" rows="12" maxlength="5000" />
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
                        <div class="narp-view-header">
                            <h3 class="narp-view-title">{{ selected.title }}</h3>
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
const search     = ref('')
const selectedId = ref(null)
const editMode   = ref(false)
const editingId  = ref(null)
const form       = ref({ title: '', content: '' })

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase()
    if (!q) return prompts.value
    return prompts.value.filter(p =>
        p.title.toLowerCase().includes(q) || p.content.toLowerCase().includes(q)
    )
})

const selected = computed(() => prompts.value.find(p => p.id === selectedId.value) || null)

async function load() {
    loading.value = true
    try {
        const r = await fetch(API)
        const j = await r.json()
        prompts.value = j.prompts || []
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
    form.value       = { title: '', content: '' }
    editMode.value   = true
}

function editPrompt(p) {
    editingId.value = p.id
    form.value      = { title: p.title, content: p.content }
    editMode.value  = true
}

function cancelEdit() {
    editMode.value  = false
    editingId.value = null
}

async function savePrompt() {
    if (saving.value) return
    saving.value = true
    try {
        const url    = editingId.value ? `${API}/${editingId.value}` : API
        const method = editingId.value ? 'PATCH' : 'POST'
        const r = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(form.value),
        })
        const j = await r.json()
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
