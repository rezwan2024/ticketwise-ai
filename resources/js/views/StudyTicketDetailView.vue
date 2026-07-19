<template>
  <div class="sdd-root">

    <!-- ── Loading / Error full-screen states ─────────────────────── -->
    <div v-if="pageLoading" class="sdd-page-loading">
      <div class="sdd-spinner"></div>
    </div>
    <div v-else-if="pageError" class="sdd-page-error">
      <div class="sdd-page-error-text">{{ pageError }}</div>
      <button class="sdd-btn sdd-btn-secondary sdd-btn-sm" @click="loadPage">Retry</button>
    </div>

    <template v-else-if="ticket">

      <!-- ══════════════════════════════════════════════════════════
           HEADER
      ══════════════════════════════════════════════════════════ -->
      <div class="sdd-header">

        <!-- Single compact row: back + title + badges + context + action buttons -->
        <div class="sdd-header-top">

          <!-- Left: back + title + badges + context -->
          <div class="sdd-header-left">
            <button
              v-if="!isDesktop"
              class="sdd-btn sdd-btn-ghost sdd-btn-sm sdd-hamburger-btn"
              aria-label="Toggle sidebar"
              @click="toggleSidebar"
            >
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
              </svg>
            </button>
            <button class="sdd-btn sdd-btn-ghost sdd-btn-sm sdd-back-btn" @click="$router.push('/study-tickets')">
              ← Study tickets
            </button>
            <span class="sdd-sep">|</span>
            <h2 class="sdd-title">
              {{ ticket.freescout_id ? '#' + ticket.freescout_id + ' — ' : '' }}{{ ticket.title }}
            </h2>
            <span :class="['sdd-badge', statusClass(ticket.study_status)]" style="font-size:10px;flex-shrink:0;">{{ ticket.study_status }}</span>
            <span v-if="ticket.priority" :class="['sdd-badge', priorityClass(ticket.priority)]" style="font-size:10px;flex-shrink:0;">{{ ticket.priority }}</span>
            <span v-if="ticket.category" class="sdd-badge" :style="categoryStyle(ticket.category)" style="font-size:10px;flex-shrink:0;">{{ ticket.category }}</span>
            <span class="sdd-context-line">
              <template v-if="ticket.replies_count !== null"> · {{ ticket.replies_count }} {{ ticket.replies_count === 1 ? 'reply' : 'replies' }}</template>
              <template v-if="ticket.qa_score !== null"> · QA score {{ ticket.qa_score }}/100</template>
            </span>
          </div>

          <!-- Right: action buttons -->
          <div class="sdd-header-right">
            <button
              class="sdd-btn sdd-btn-secondary sdd-btn-sm"
              style="font-size:11px;"
              :disabled="creatingConv"
              @click="createConversation"
            >+ New chat</button>
            <button
              class="sdd-btn sdd-btn-secondary sdd-btn-sm"
              style="font-size:11px;"
              :disabled="ticket.study_status === 'Studied'"
              @click="markStudied"
            >✓ Mark studied</button>
            <a
              v-if="ticket.freescout_url"
              :href="ticket.freescout_url"
              target="_blank"
              rel="noopener"
              class="sdd-fs-link"
            >Open in FreeScout ↗</a>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════
           BODY
      ══════════════════════════════════════════════════════════ -->
      <div class="sdd-body">

        <!-- ── Right chat area ───────────────────────────────────── -->
        <div class="sdd-chat-area">
          <AiChatbox
            v-if="selectedConvId"
            :conversationId="selectedConvId"
            :parentTitle="ticket.title"
            :convTitle="selectedConv ? selectedConv.title : ''"
            :convModel="selectedConv ? selectedConv.model : 'claude-haiku-4-5-20251001'"
            :contextPillText="contextPill"
            :suggestions="SUGGESTIONS"
            hide-header
            @new-chat="createConversation"
            @conversation-updated="onConversationUpdated"
          />
          <div v-else class="sdd-no-conv">
            <div class="sdd-no-conv-text">
              {{ conversations.length === 0
                  ? 'Creating your first study session…'
                  : 'Select a conversation from the sidebar to begin.' }}
            </div>
          </div>
        </div>

        <!-- ── Sidebar (conversations + ticket info) ───────────────── -->
        <div class="sdd-sidebar">

          <!-- Conversations section -->
          <div class="sdd-sidebar-section-header">
            <span class="sdd-sidebar-section-title">Conversations</span>
            <button class="sdd-new-conv-btn" @click="createConversation" :disabled="creatingConv" title="New chat">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
              </svg>
            </button>
          </div>

          <div class="sdd-conv-list">
            <div
              v-for="conv in conversations"
              :key="conv.id"
              :class="['sdd-conv-item', selectedConvId === conv.id ? 'sdd-conv-active' : '']"
              @click="selectConv(conv)"
            >
              <div class="sdd-conv-item-body">
                <div class="sdd-conv-title">{{ conv.title }}</div>
                <div class="sdd-conv-date">{{ fmtConvDate(conv.created_at) }}</div>
              </div>
              <button
                class="sdd-conv-delete-btn"
                title="Delete conversation"
                @click.stop="deleteConversation(conv)"
              >✕</button>
            </div>
            <div v-if="conversations.length === 0" class="sdd-conv-empty">
              No conversations yet.
            </div>
          </div>

          <!-- Divider -->
          <div class="sdd-sidebar-divider"></div>

          <!-- Ticket metadata section -->
          <div class="sdd-sidebar-section-header" style="border-bottom:none;">
            <span class="sdd-sidebar-section-title">Ticket info</span>
          </div>
          <div class="sdd-meta-body">

            <!-- Study goal -->
            <div v-if="ticket.why_study" class="sdd-meta-block">
              <div class="sdd-meta-label">Study goal</div>
              <div class="sdd-meta-value">{{ ticket.why_study }}</div>
            </div>

            <!-- Key lesson -->
            <div v-if="ticket.key_lesson" class="sdd-meta-block">
              <div class="sdd-meta-label">Key lesson</div>
              <div class="sdd-meta-value">{{ ticket.key_lesson }}</div>
            </div>

            <!-- Tags -->
            <div v-if="ticket.tags" class="sdd-meta-block">
              <div class="sdd-meta-label">Tags</div>
              <div class="sdd-tags-wrap">
                <span
                  v-for="tag in parsedTags"
                  :key="tag"
                  class="sdd-tag"
                >{{ tag }}</span>
              </div>
            </div>

            <!-- FreeScout link -->
            <div v-if="ticket.freescout_url || ticket.freescout_id" class="sdd-meta-block">
              <div class="sdd-meta-label">FreeScout ticket</div>
              <a
                v-if="ticket.freescout_url"
                :href="ticket.freescout_url"
                target="_blank"
                rel="noopener"
                class="sdd-fs-inline-link"
              >#{{ ticket.freescout_id || 'Open' }} ↗</a>
              <span v-else class="sdd-meta-value sdd-mono">#{{ ticket.freescout_id }}</span>
            </div>

          </div>

          <!-- Meta panel — System prompt + Tokens + Model (matches TicketDetailView pattern) -->
          <div class="sdd-meta-panel">
            <div class="sdd-meta-row">
              <span class="sdd-meta-label">System prompt</span>
              <span
                class="sdd-meta-value"
                :style="selectedConv?.system_prompt_name ? 'color:var(--accent);' : ''"
              >{{ selectedConv?.system_prompt_name || 'None' }}</span>
            </div>
            <div class="sdd-meta-row">
              <span class="sdd-meta-label">Tokens</span>
              <span
                class="sdd-meta-value"
                style="font-family:var(--mono);font-size:10px;"
              >{{ formatTokens(selectedConv?.total_tokens || 0, selectedConv?.total_cost_usd || 0) }}</span>
            </div>
            <div class="sdd-meta-row">
              <span class="sdd-meta-label">Model</span>
              <span class="sdd-meta-value">{{ formatModel(selectedConv?.model) }}</span>
            </div>
            <div class="sdd-meta-row">
              <span class="sdd-meta-label">Effort</span>
              <span class="sdd-meta-value">{{ formatEffort(selectedConv?.effort) }}</span>
            </div>
          </div>

        </div>

      </div>
    </template>

  </div>
</template>

<script setup>
import { ref, computed, onMounted, inject } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useApi } from '@/composables/useApi.js'
import AiChatbox from '@/components/AiChatbox.vue'

const route  = useRoute()
const router = useRouter()

// AppTopbar is hidden on this page (hideTopbar route meta) — its hamburger
// button normally lives there, so borrow the toggle from App.vue directly.
const isDesktop     = inject('isDesktop', ref(true))
const toggleSidebar = inject('toggleSidebar', () => {})
const api    = useApi()

const SUGGESTIONS = [
  'What was the root cause?',
  'What should reply #1 have looked like?',
  'Build a checklist for this ticket type',
  'What QA score would I get if I redo this?',
]

// ── State ─────────────────────────────────────────────────────────────────────
const ticket       = ref(null)
const conversations = ref([])
const selectedConvId = ref(null)
const selectedConv   = ref(null)
const pageLoading    = ref(true)
const pageError      = ref('')
const creatingConv   = ref(false)

// ── Computed ───────────────────────────────────────────────────────────────────
const parsedTags = computed(() => {
  if (!ticket.value?.tags) return []
  return ticket.value.tags.split(',').map(t => t.trim()).filter(Boolean)
})

const contextPill = computed(() => {
  if (!ticket.value) return ''
  const parts = ['Ticket']
  if (ticket.value.freescout_id) parts[0] += ' #' + ticket.value.freescout_id
  parts[0] += ' loaded'
  if (ticket.value.category)    parts.push(ticket.value.category)
  if (ticket.value.priority)    parts.push(ticket.value.priority)
  if (ticket.value.replies_count !== null) parts.push(ticket.value.replies_count + ' replies')
  if (ticket.value.qa_score !== null)      parts.push('QA score ' + ticket.value.qa_score + '/100')
  return parts.join(' · ')
})

// ── Lifecycle ──────────────────────────────────────────────────────────────────
onMounted(() => loadPage())

async function loadPage() {
  pageLoading.value = true
  pageError.value   = ''
  try {
    const id  = parseInt(route.params.id, 10)
    const res = await api.get(`study-tickets/${id}`)
    if (!res.success) {
      pageError.value = res.message || 'Could not load study ticket.'
      return
    }
    ticket.value        = res.data.study_ticket
    conversations.value = res.data.conversations || []

    if (conversations.value.length > 0) {
      selectConv(conversations.value[0])
    } else {
      // Auto-create first conversation
      await createConversation()
    }
  } catch {
    pageError.value = 'Could not load study ticket.'
  } finally {
    pageLoading.value = false
  }
}

// ── Conversation selection ────────────────────────────────────────────────────
function selectConv(conv) {
  selectedConv.value   = conv
  selectedConvId.value = conv.id
}

async function deleteConversation(conv) {
  const res = await api.del(`conversations/${conv.id}`)
  if (!res.success) return

  conversations.value = conversations.value.filter(c => c.id !== conv.id)

  if (selectedConvId.value === conv.id) {
    if (conversations.value.length > 0) {
      selectConv(conversations.value[0])
    } else {
      selectedConvId.value = null
      selectedConv.value   = null
      await createConversation()
    }
  }
}

// Refreshes conversation-level meta (system prompt, model, running token/cost
// totals) in the left panel right after a message is sent, without a page reload.
function onConversationUpdated(convData) {
  if (!convData) return
  if (selectedConv.value && selectedConv.value.id === convData.id) {
    selectedConv.value = { ...selectedConv.value, ...convData }
  }
  const idx = conversations.value.findIndex(c => c.id === convData.id)
  if (idx !== -1) conversations.value[idx] = { ...conversations.value[idx], ...convData }
}

async function createConversation() {
  if (creatingConv.value) return
  creatingConv.value = true
  try {
    const id  = parseInt(route.params.id, 10)
    const res = await api.post(`study-tickets/${id}/conversations`, {
      model: 'claude-haiku-4-5-20251001',
    })
    if (res.success) {
      conversations.value.unshift(res.data)
      selectConv(res.data)
    }
  } finally {
    creatingConv.value = false
  }
}

// ── Mark studied ──────────────────────────────────────────────────────────────
async function markStudied() {
  if (!ticket.value || ticket.value.study_status === 'Studied') return
  const id  = parseInt(route.params.id, 10)
  const res = await api.put(`study-tickets/${id}`, { study_status: 'Studied' })
  if (res.success && res.data) {
    ticket.value.study_status = 'Studied'
  } else {
    // Optimistic update even if no update endpoint exists
    ticket.value.study_status = 'Studied'
  }
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function fmtConvDate(ts) {
  if (!ts) return ''
  const d = new Date(ts)
  if (isNaN(d.getTime())) return ''
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
}

function formatTokens(tokens, cost) {
  if (!tokens) return '0 tokens'
  const t = tokens.toLocaleString()
  const c = cost > 0 ? ` (~$${cost.toFixed(4)})` : ''
  return `${t}${c}`
}

function formatModel(model) {
  if (!model) return '—'
  const map = {
    'claude-haiku-4-5-20251001': 'Haiku 4.5',
    'claude-sonnet-4-6':         'Sonnet 4.6',
    'claude-sonnet-4-20250514':  'Sonnet 4',
    'claude-opus-4-6':           'Opus 4.6',
    'claude-opus-4-8':           'Opus 4',
  }
  return map[model] ?? model
}

function formatEffort(effort) {
  const map = { low: 'Normal', medium: 'Medium', high: 'High' }
  return map[effort] ?? 'Normal'
}

function priorityClass(p) {
  return { P1: 'sdd-badge-urgent', P2: 'sdd-badge-high', P3: 'sdd-badge-medium', P4: 'sdd-badge-low' }[p] || 'sdd-badge-medium'
}

function categoryStyle(cat) {
  const map = {
    'Bug':         'background:var(--danger-bg);color:var(--danger-text);',
    'How-to':      'background:#e8f4ff;color:#0052cc;',
    'Config':      'background:var(--success-bg);color:var(--success-text);',
    'Integration': 'background:var(--warning-bg);color:var(--warning-text);',
    'App':         'background:var(--purple-bg);color:var(--purple-text);',
    'General':     'background:var(--bg-tertiary);color:var(--text-secondary);',
  }
  return map[cat] || 'background:var(--bg-tertiary);color:var(--text-secondary);'
}

function statusClass(s) {
  return { 'Not studied': 'sdd-badge-danger', 'In progress': 'sdd-badge-warning', 'Studied': 'sdd-badge-success' }[s] || 'sdd-badge-danger'
}
</script>

<style scoped>
/* ── Root — full-height flex column (fullScreen meta gives height:100%; overflow:hidden) ── */
.sdd-root {
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow: hidden;
}

/* ── Page-level loading / error ───────────────────────────────────── */
.sdd-page-loading {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: 1;
}
.sdd-spinner {
  width: 32px; height: 32px;
  border: 3px solid var(--border);
  border-top-color: var(--accent);
  border-radius: 50%;
  animation: sdd-spin .7s linear infinite;
}
@keyframes sdd-spin { to { transform: rotate(360deg); } }
.sdd-page-error {
  display: flex; flex-direction: column; align-items: center;
  justify-content: center; gap: 12px; flex: 1;
}
.sdd-page-error-text { font-size: 14px; font-weight: 600; color: var(--danger); }

/* ── Header ───────────────────────────────────────────────────────── */
.sdd-header {
  padding: 10px 24px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-primary);
  flex-shrink: 0;
}
.sdd-header-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.sdd-header-left {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  flex-wrap: nowrap;
  overflow: hidden;
}
.sdd-header-right {
  display: flex;
  gap: 6px;
  flex-shrink: 0;
}
.sdd-back-btn {
  padding: 4px 10px;
  font-size: 11px;
  flex-shrink: 0;
}
.sdd-hamburger-btn {
  padding: 4px 6px;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
}
.sdd-sep { color: var(--border); font-size: 14px; flex-shrink: 0; }

.sdd-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-primary);
  margin: 0;
  line-height: 1.2;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  flex-shrink: 1;
  min-width: 0;
}
.sdd-context-line {
  font-size: 11px;
  color: var(--text-tertiary);
  white-space: nowrap;
  flex-shrink: 0;
}

/* Open in FreeScout link */
.sdd-fs-link {
  font-size: 11px;
  padding: 5px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--bg-primary);
  text-decoration: none;
  color: var(--text-secondary);
  display: inline-flex;
  align-items: center;
  gap: 4px;
  transition: background .12s;
  white-space: nowrap;
}
.sdd-fs-link:hover { background: var(--bg-secondary); }

/* ── Body ─────────────────────────────────────────────────────────── */
.sdd-body {
  display: flex;
  flex: 1;
  overflow: hidden;
}

/* ── Sidebar (now on the right) ──────────────────────────────────────── */
.sdd-sidebar {
  width: 240px;
  flex-shrink: 0;
  border-left: 1px solid var(--border);
  background: var(--bg-secondary);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.sdd-sidebar-section-header {
  padding: 10px 14px;
  border-bottom: 1px solid var(--border-light);
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.sdd-sidebar-section-title {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .05em;
}
.sdd-new-conv-btn {
  border: none;
  background: none;
  cursor: pointer;
  color: var(--text-tertiary);
  width: 22px;
  height: 22px;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background .12s, color .12s;
}
.sdd-new-conv-btn:hover { background: var(--bg-tertiary); color: var(--accent); }
.sdd-new-conv-btn:disabled { opacity: .4; cursor: not-allowed; }

/* Conversation list */
.sdd-conv-list {
  max-height: 160px;
  overflow-y: auto;
  flex-shrink: 0;
}
.sdd-conv-item {
  padding: 8px 10px 8px 14px;
  cursor: pointer;
  border-left: 3px solid transparent;
  border-bottom: 1px solid var(--border-light);
  transition: background .1s;
  display: flex;
  align-items: center;
  gap: 6px;
}
.sdd-conv-item:hover { background: var(--bg-primary); }
.sdd-conv-active {
  background: var(--bg-primary) !important;
  border-left-color: var(--accent) !important;
}
.sdd-conv-item-body { flex: 1; min-width: 0; }
.sdd-conv-title { font-size: 12px; font-weight: 500; color: var(--text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sdd-conv-date  { font-size: 10px; color: var(--text-tertiary); margin-top: 2px; }
.sdd-conv-empty { padding: 10px 14px; font-size: 11px; color: var(--text-tertiary); text-align: center; }
.sdd-conv-delete-btn {
  flex-shrink: 0;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: none;
  background: transparent;
  color: var(--text-tertiary);
  font-size: 10px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  opacity: 0;
  transition: opacity .15s, background .15s, color .15s;
}
.sdd-conv-item:hover .sdd-conv-delete-btn { opacity: 1; }
.sdd-conv-delete-btn:hover {
  background: var(--danger-bg);
  color: var(--danger);
}

/* Divider */
.sdd-sidebar-divider { height: 1px; background: var(--border); flex-shrink: 0; }

/* Metadata body */
.sdd-meta-body {
  flex: 1;
  overflow-y: auto;
  padding: 10px 14px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.sdd-meta-block { display: flex; flex-direction: column; gap: 4px; }
.sdd-meta-label {
  font-size: 10px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .05em;
}
.sdd-meta-value {
  font-size: 12px;
  color: var(--text-secondary);
  line-height: 1.5;
}
.sdd-mono { font-family: var(--mono); font-size: 11px; color: var(--accent); }

/* Tags */
.sdd-tags-wrap { display: flex; flex-wrap: wrap; gap: 4px; }
.sdd-tag {
  font-size: 10px;
  font-weight: 500;
  padding: 2px 8px;
  border-radius: 10px;
  background: var(--bg-primary);
  border: 1px solid var(--border);
  color: var(--text-secondary);
}

/* FreeScout inline link */
.sdd-fs-inline-link {
  font-size: 12px;
  font-weight: 500;
  color: var(--accent);
  text-decoration: none;
  font-family: var(--mono);
}
.sdd-fs-inline-link:hover { text-decoration: underline; }

/* Meta panel — System prompt + Tokens (mirrors TicketDetailView .td-meta-panel) */
.sdd-meta-panel {
  border-top: 1px solid var(--border);
  padding: 12px 14px;
  background: var(--bg-secondary);
  flex-shrink: 0;
}
.sdd-meta-row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  line-height: 1.8;
}
.sdd-meta-label {
  font-size: 11px;
  color: var(--text-tertiary);
}
.sdd-meta-value {
  font-size: 11px;
  color: var(--text-primary);
  font-weight: 500;
  max-width: 140px;
  text-align: right;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ── Right chat area ──────────────────────────────────────────────── */
.sdd-chat-area {
  flex: 1;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  background: var(--bg-primary);
  min-width: 0;
}
.sdd-no-conv {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: 1;
}
.sdd-no-conv-text {
  font-size: 13px;
  color: var(--text-tertiary);
}

/* ── Badges ───────────────────────────────────────────────────────── */
.sdd-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 20px;
  white-space: nowrap;
}
.sdd-badge-urgent  { background: var(--danger);    color: #fff; }
.sdd-badge-high    { background: var(--danger-bg);  color: var(--danger-text); }
.sdd-badge-medium  { background: var(--warning-bg); color: var(--warning-text); }
.sdd-badge-low     { background: var(--success-bg); color: var(--success-text); }
.sdd-badge-success { background: var(--success-bg); color: var(--success-text); font-weight: 600; }
.sdd-badge-warning { background: var(--warning-bg); color: var(--warning-text); }
.sdd-badge-danger  { background: var(--danger-bg);  color: var(--danger-text); }

/* ── Buttons ──────────────────────────────────────────────────────── */
.sdd-btn {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: var(--radius);
  font-size: 12px; font-weight: 500; cursor: pointer;
  border: none; font-family: var(--font); transition: all .12s;
}
.sdd-btn-secondary {
  background: var(--bg-primary); color: var(--text-primary);
  border: 1px solid var(--border);
}
.sdd-btn-secondary:hover:not(:disabled) { background: var(--bg-secondary); }
.sdd-btn-secondary:disabled { opacity: .4; cursor: not-allowed; }
.sdd-btn-ghost {
  background: none; color: var(--text-secondary);
  border: 1px solid transparent;
}
.sdd-btn-ghost:hover { background: var(--bg-secondary); }
.sdd-btn-sm { padding: 5px 10px; font-size: 11px; }
</style>
