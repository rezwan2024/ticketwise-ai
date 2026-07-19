<template>
  <!-- Full-height, no-scroll container — App.vue gives us flex-1 overflow-hidden -->
  <div class="td-root">

    <!-- ── Loading state ───────────────────────────────────────── -->
    <div v-if="pageLoading" class="td-loading">
      <div class="td-loading-spinner"></div>
    </div>

    <!-- ── Not found ──────────────────────────────────────────── -->
    <div v-else-if="notFound" class="td-not-found">
      <div style="font-size:32px;margin-bottom:8px;">🎫</div>
      <div style="font-size:16px;font-weight:700;color:var(--text-primary);">Ticket not found</div>
      <div style="font-size:13px;color:var(--text-tertiary);margin-top:4px;">
        This ticket may have been deleted.
      </div>
      <button class="td-back-btn" style="margin-top:16px;" @click="$router.push('/tickets')">← Back to tickets</button>
    </div>

    <!-- ── Main layout ─────────────────────────────────────────── -->
    <template v-else-if="ticket">

      <!-- Top header — single row: back · badges · title · url -->
      <div class="td-header">
        <div class="td-header-row">
          <button class="td-back-btn" @click="$router.push('/tickets')">← Tickets</button>
          <span class="td-header-sep">|</span>
          <span
            :style="priorityBadgeStyle(ticket.priority)"
            style="padding:3px 10px;border-radius:20px;font-size:10px;font-weight:600;display:inline-flex;align-items:center;flex-shrink:0;"
          >{{ ticket.priority }}</span>
          <span
            v-if="ticket.category"
            style="padding:3px 10px;border-radius:20px;font-size:10px;font-weight:600;display:inline-flex;align-items:center;flex-shrink:0;background:var(--purple-bg);color:var(--purple-text);"
          >{{ ticket.category }}</span>
          <span
            :style="statusBadgeStyle(ticket.status)"
            style="padding:3px 10px;border-radius:20px;font-size:10px;font-weight:600;display:inline-flex;align-items:center;flex-shrink:0;"
          >{{ ticket.status }}</span>
          <span class="td-header-sep">|</span>
          <span class="td-header-title">{{ ticket.title }}</span>
          <a
            v-if="ticket.freescout_url"
            :href="ticket.freescout_url"
            target="_blank"
            class="td-header-url"
            :title="ticket.freescout_url"
          >{{ ticket.freescout_url }}</a>
          <template v-if="selectedConvTitle">
            <span class="td-header-sep">|</span>
            <span class="td-header-conv">{{ selectedConvTitle }}</span>
          </template>
          <button
            class="td-new-chat-btn"
            :disabled="creatingConv"
            @click="createNewConv"
          >{{ creatingConv ? '…' : '+ New chat' }}</button>
        </div>
      </div>

      <!-- Body: chatbox (left) + sidebar (right) -->
      <div style="display:flex;flex:1;overflow:hidden;">

        <!-- ── Left: AI chatbox ── -->
        <AiChatbox
          :conversation-id="selectedConvId"
          :parent-title="ticket.title"
          :conv-title="selectedConvTitle"
          :conv-model="selectedConvModel"
          :context-pill-text="contextPillText"
          :hide-header="true"
          @new-chat="createNewConv"
        />

        <!-- ── Right sidebar: conversation list + ticket meta ── -->
        <div class="td-sidebar">

          <!-- Conversations label -->
          <div class="td-sidebar-label-row">
            <span class="td-sidebar-label">Conversations</span>
          </div>

          <!-- Conversations list -->
          <div class="td-conv-list">
            <div
              v-if="convListLoading"
              style="padding:16px 14px;font-size:12px;color:var(--text-tertiary);"
            >Loading…</div>

            <div
              v-else-if="conversations.length === 0"
              style="padding:16px 14px;font-size:12px;color:var(--text-tertiary);"
            >No conversations yet.</div>

            <div
              v-else
              v-for="conv in conversations"
              :key="conv.id"
              class="td-conv-item"
              :class="{ 'td-conv-item-active': conv.id === selectedConvId }"
              @click="selectConv(conv)"
            >
              <div class="td-conv-item-body">
                <div
                  class="td-conv-item-title"
                  :class="conv.id === selectedConvId ? 'td-conv-item-title-active' : 'td-conv-item-title-inactive'"
                >{{ conv.title }}</div>
                <div class="td-conv-item-time">{{ timeAgo(conv.updated_at) }}</div>
              </div>
              <button
                class="td-conv-delete-btn"
                title="Delete conversation"
                @click.stop="deleteConv(conv)"
              >✕</button>
            </div>
          </div>

          <!-- Ticket meta at bottom -->
          <div class="td-meta-panel">
            <div class="td-meta-row">
              <span class="td-meta-label">Customer</span>
              <span class="td-meta-value">{{ ticket.customer_name || '—' }}</span>
            </div>
            <div class="td-meta-row">
              <span class="td-meta-label">FreeScout</span>
              <span class="td-meta-value">{{ ticket.freescout_id ? '#' + ticket.freescout_id : '—' }}</span>
            </div>
            <div class="td-meta-row">
              <span class="td-meta-label">System prompt</span>
              <span
                class="td-meta-value"
                :style="ticket.system_prompt_name ? 'color:var(--accent);' : ''"
              >{{ ticket.system_prompt_name || 'None' }}</span>
            </div>
            <div class="td-meta-row">
              <span class="td-meta-label">Model</span>
              <span class="td-meta-value td-meta-model">{{ formatModelName(selectedConvModel) }}</span>
            </div>
            <div class="td-meta-row">
              <span class="td-meta-label">Replies</span>
              <span class="td-meta-value">{{ ticket.replies_count }} / target 3.5</span>
            </div>
            <div class="td-meta-row">
              <span class="td-meta-label">Tokens</span>
              <span
                class="td-meta-value"
                style="font-family:var(--mono);font-size:10px;"
              >{{ formatTokens(ticket.total_tokens, ticket.total_cost_usd) }}</span>
            </div>
          </div>

        </div>

      </div>
    </template>

  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useApi } from '@/composables/useApi.js'
import AiChatbox from '@/components/AiChatbox.vue'

const route  = useRoute()
const router = useRouter()
const api    = useApi()

const ticket          = ref(null)
const conversations   = ref([])
const selectedConvId  = ref(null)
const pageLoading     = ref(true)
const notFound        = ref(false)
const convListLoading = ref(false)
const creatingConv    = ref(false)

const ticketId = computed(() => Number(route.params.id))

const selectedConv = computed(() =>
  conversations.value.find(c => c.id === selectedConvId.value) || null
)
const selectedConvTitle = computed(() => selectedConv.value?.title || 'Conversation')
const selectedConvModel = computed(() => selectedConv.value?.model || 'claude-haiku-4-5-20251001')

const contextPillText = computed(() => {
  if (!ticket.value) return ''
  const parts = []
  if (ticket.value.freescout_id) parts.push(`Ticket #${ticket.value.freescout_id} loaded`)
  if (ticket.value.replies_count > 0) parts.push(`${ticket.value.replies_count} replies`)
  if (ticket.value.total_tokens > 0) parts.push(`${ticket.value.total_tokens.toLocaleString()} tokens used`)
  return parts.join(' · ')
})

// ── Load on mount ──────────────────────────────────────────────────────

onMounted(async () => {
  await loadPage()
})

async function loadPage() {
  pageLoading.value = true
  notFound.value    = false

  const [ticketRes, convRes] = await Promise.all([
    api.get(`tickets/${ticketId.value}`),
    api.get(`tickets/${ticketId.value}/conversations`),
  ])

  pageLoading.value = false

  if (!ticketRes.success) {
    notFound.value = true
    return
  }

  ticket.value = ticketRes.data

  if (convRes.success) {
    conversations.value = convRes.data || []
  }

  if (conversations.value.length > 0) {
    // Select the most recent (first in list — server orders by desc)
    selectedConvId.value = conversations.value[0].id
  } else {
    // Auto-create a first conversation so the chatbox is ready
    await createNewConv()
  }
}

// ── Conversation management ────────────────────────────────────────────

function selectConv(conv) {
  selectedConvId.value = conv.id
}

async function deleteConv(conv) {
  const res = await api.del(`conversations/${conv.id}`)
  if (!res.success) return

  conversations.value = conversations.value.filter(c => c.id !== conv.id)

  if (selectedConvId.value === conv.id) {
    if (conversations.value.length > 0) {
      selectConv(conversations.value[0])
    } else {
      selectedConvId.value = null
      await createNewConv()
    }
  }
}

async function createNewConv() {
  if (creatingConv.value) return
  creatingConv.value = true

  const res = await api.post(`tickets/${ticketId.value}/conversations`, {
    model: 'claude-haiku-4-5-20251001',
    system_prompt_id: ticket.value?.system_prompt_id || 0,
  })

  creatingConv.value = false

  if (res.success) {
    conversations.value.unshift(res.data)
    selectedConvId.value = res.data.id
  }
}

// ── Formatting helpers ─────────────────────────────────────────────────

function priorityBadgeStyle(priority) {
  const map = {
    Urgent: 'background:var(--danger-bg);color:var(--danger-text);',
    High:   'background:var(--danger-bg);color:var(--danger-text);',
    Medium: 'background:var(--warning-bg);color:var(--warning-text);',
    Low:    'background:var(--success-bg);color:var(--success-text);',
  }
  return map[priority] || 'background:var(--bg-tertiary);color:var(--text-tertiary);'
}

function statusBadgeStyle(status) {
  const map = {
    Open:     'background:var(--success-bg);color:var(--success-text);',
    Pending:  'background:var(--warning-bg);color:var(--warning-text);',
    Resolved: 'background:var(--purple-bg);color:var(--purple-text);',
    Closed:   'background:var(--bg-tertiary);color:var(--text-tertiary);',
  }
  return map[status] || 'background:var(--bg-tertiary);color:var(--text-tertiary);'
}

function formatModelName(modelId) {
  if (!modelId) return '—'
  if (modelId.includes('haiku-4-5'))  return 'Haiku 4.5'
  if (modelId.includes('haiku-4'))    return 'Haiku 4'
  if (modelId.includes('sonnet-4-6')) return 'Sonnet 4.6'
  if (modelId.includes('sonnet-4'))   return 'Sonnet 4'
  if (modelId.includes('opus-4-8'))   return 'Opus 4.8'
  if (modelId.includes('opus-4-6'))   return 'Opus 4.6'
  if (modelId.includes('opus-4'))     return 'Opus 4'
  return modelId
}

function formatTokens(tokens, cost) {
  if (!tokens) return '0 tokens'
  const t = tokens.toLocaleString()
  const c = cost > 0 ? ` (~$${cost.toFixed(4)})` : ''
  return `${t}${c}`
}

function timeAgo(dateStr) {
  if (!dateStr) return ''
  const now  = Date.now()
  const then = new Date(dateStr).getTime()
  const diff = Math.floor((now - then) / 1000)
  if (diff < 60)   return 'just now'
  if (diff < 3600) return `${Math.floor(diff / 60)} min ago`
  if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`
  return `${Math.floor(diff / 86400)}d ago`
}
</script>

<style scoped>
/* ── Root ───────────────────────────────────────────────────── */
.td-root {
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow: hidden;
  background: var(--bg-primary);
}

/* ── Loading / not found ─────────────────────────────────────── */
.td-loading {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: 1;
}
.td-loading-spinner {
  width: 32px;
  height: 32px;
  border: 3px solid var(--border);
  border-top-color: var(--accent);
  border-radius: 50%;
  animation: spin .7s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
.td-not-found {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  flex: 1;
  text-align: center;
}

/* ── Header ──────────────────────────────────────────────────── */
.td-header {
  padding: 10px 20px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-primary);
  flex-shrink: 0;
}
.td-header-row {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  flex-wrap: nowrap;
  overflow: hidden;
}
.td-header-sep {
  color: var(--border);
  flex-shrink: 0;
}
.td-header-title {
  font-size: 13px;
  font-weight: 700;
  color: var(--text-primary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  flex-shrink: 1;
  min-width: 60px;
}
.td-header-url {
  font-size: 11px;
  color: var(--text-tertiary);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  flex-shrink: 2;
  min-width: 40px;
}
.td-header-url:hover { text-decoration: underline; }
.td-header-conv {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  white-space: nowrap;
  flex-shrink: 0;
}
.td-new-chat-btn {
  margin-left: auto;
  flex-shrink: 0;
  padding: 5px 14px;
  font-size: 12px;
  font-weight: 600;
  border: none;
  border-radius: var(--radius);
  background: var(--accent);
  color: #fff;
  cursor: pointer;
  font-family: var(--font);
  transition: background .15s;
  white-space: nowrap;
}
.td-new-chat-btn:hover:not(:disabled) { background: var(--accent-hover); }
.td-new-chat-btn:disabled { opacity: .6; cursor: not-allowed; }
.td-back-btn {
  padding: 4px 8px;
  font-size: 11px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: transparent;
  cursor: pointer;
  color: var(--text-secondary);
  font-family: var(--font);
  transition: all .15s;
}
.td-back-btn:hover { background: var(--bg-secondary); }
.td-btn-secondary {
  padding: 5px 10px;
  font-size: 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--bg-secondary);
  cursor: pointer;
  color: var(--text-secondary);
  font-family: var(--font);
  transition: all .15s;
}
.td-btn-secondary:hover { background: var(--bg-tertiary); }
.td-btn-primary {
  padding: 5px 12px;
  font-size: 12px;
  border: none;
  border-radius: var(--radius);
  background: var(--accent);
  color: #fff;
  cursor: pointer;
  font-family: var(--font);
  font-weight: 600;
  transition: background .15s;
}
.td-btn-primary:hover:not(:disabled) { background: var(--accent-hover); }
.td-btn-primary:disabled { opacity: .6; cursor: not-allowed; }

/* ── Left sidebar ────────────────────────────────────────────── */
.td-sidebar {
  width: 260px;
  flex-shrink: 0;
  border-left: 1px solid var(--border);
  background: var(--bg-secondary);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.td-sidebar-label-row {
  padding: 10px 12px;
  border-bottom: 1px solid var(--border-light);
  flex-shrink: 0;
}
.td-sidebar-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .05em;
}
.td-conv-list {
  flex: 1;
  height: 0;
  overflow-y: auto;
}
.td-conv-item {
  padding: 10px 10px 10px 14px;
  border-bottom: 1px solid var(--border-light);
  cursor: pointer;
  transition: background .12s;
  background: transparent;
  border-left: 3px solid transparent;
  display: flex;
  align-items: center;
  gap: 6px;
}
.td-conv-item-active {
  background: var(--bg-primary);
  border-left-color: var(--accent);
}
.td-conv-item:not(.td-conv-item-active):hover {
  background: var(--bg-tertiary);
}
.td-conv-item-body {
  flex: 1;
  min-width: 0;
}
.td-conv-item-title {
  margin-bottom: 3px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.td-conv-item-title-active   { font-size: 12px; font-weight: 600; color: var(--text-primary); }
.td-conv-item-title-inactive { font-size: 12px; font-weight: 500; color: var(--text-primary); }
.td-conv-item-time {
  font-size: 11px;
  color: var(--text-tertiary);
}
.td-conv-delete-btn {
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
.td-conv-item:hover .td-conv-delete-btn { opacity: 1; }
.td-conv-delete-btn:hover {
  background: var(--danger-bg);
  color: var(--danger);
}

/* ── Ticket meta panel ───────────────────────────────────────── */
.td-meta-panel {
  border-top: 1px solid var(--border);
  padding: 12px 14px;
  background: var(--bg-secondary);
  flex-shrink: 0;
}
.td-meta-row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  line-height: 1.8;
}
.td-meta-label {
  font-size: 11px;
  color: var(--text-tertiary);
}
.td-meta-value {
  font-size: 11px;
  color: var(--text-primary);
  font-weight: 500;
  max-width: 140px;
  text-align: right;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.td-meta-model {
  background: var(--purple-bg);
  color: var(--purple-text);
  padding: 2px 8px;
  border-radius: 10px;
  font-size: 10px;
  font-weight: 600;
  font-family: var(--mono);
}
</style>
