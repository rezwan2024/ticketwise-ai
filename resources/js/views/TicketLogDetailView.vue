<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useApi } from '@/composables/useApi.js'

const route  = useRoute()
const router = useRouter()
const api    = useApi()

const loading = ref(true)
const error   = ref(null)
const ticket  = ref(null)
const toast   = ref('')
let   toastTimer = null

async function load() {
  loading.value = true
  error.value   = null
  const res = await api.get(`ticket-log/${route.params.id}`)
  loading.value = false
  if (res.success) {
    ticket.value = res.data
  } else {
    error.value = res.message || 'Could not load this ticket.'
  }
}

onMounted(load)
onUnmounted(() => clearTimeout(toastTimer))

const pageTitle = computed(() => {
  if (!ticket.value) return 'Ticket log detail'
  const id = ticket.value.freescout_id || ticket.value.id
  return `#${id} – ${ticket.value.title}`
})

const pageSubtitle = computed(() => {
  if (!ticket.value) return 'FreeScout archived reference'
  const t = ticket.value
  const parts = []
  if (t.status && t.closed_date) {
    parts.push(`${t.status} on ${formatDate(t.closed_date)}`)
  } else if (t.status) {
    parts.push(t.status)
  }
  if (t.week_label)    parts.push(t.week_label)
  if (t.customer_name) parts.push(t.customer_name)
  return parts.join(' · ') || 'FreeScout archived reference'
})

const parsedTags = computed(() => {
  const raw = ticket.value?.tags || ''
  return raw.split(',').map(s => s.trim()).filter(Boolean)
})

function formatDate(d) {
  if (!d) return ''
  try {
    return new Date(d + 'T00:00:00').toLocaleDateString('en-US', {
      month: 'short', day: 'numeric', year: 'numeric',
    })
  } catch {
    return d
  }
}

function initials(name) {
  return (name || '??').slice(0, 2).toUpperCase()
}

// Returns a reliable display name for the bubble header.
// Guard against corrupted data where sender_name stores body text (> 60 chars
// or ends with sentence punctuation) — fall back to a role-based name instead.
function senderName(msg) {
  const n = msg.sender_name || ''
  if (n.length > 60 || /[.!?,;:]$/.test(n.trim())) {
    return msg.sender_role === 'agent' ? 'Rezwan' : (ticket.value?.customer_name || 'Customer')
  }
  return n || (msg.sender_role === 'agent' ? 'Rezwan' : (ticket.value?.customer_name || 'Customer'))
}

// Returns the sub-line shown under the sender name (email for customer, blank for agent).
function senderEmail(msg) {
  if (msg.sender_role === 'agent') return ''
  return ticket.value?.customer_email || ''
}

function capitalize(str) {
  if (!str) return ''
  return str.charAt(0).toUpperCase() + str.slice(1)
}

function statusBadgeStyle(status) {
  const solved = String(status || '').toLowerCase() === 'solved'
  return {
    background: solved ? 'var(--success-bg)' : 'var(--bg-tertiary)',
    color:      solved ? 'var(--success-text)' : 'var(--text-secondary)',
  }
}

function copyReference() {
  if (!ticket.value) return
  const t  = ticket.value
  const id = t.freescout_id || t.id
  const ref = [`#${id} – ${t.title}`, t.freescout_url || '', t.portfolio_note || '']
    .join('\n').trim()
  navigator.clipboard?.writeText(ref)
  showToast('Reference copied to clipboard')
}

function openFreeScout() {
  const url = ticket.value?.freescout_url
  if (url && url !== '—') window.open(url, '_blank')
}

function showToast(msg) {
  toast.value = msg
  clearTimeout(toastTimer)
  toastTimer = setTimeout(() => { toast.value = '' }, 4000)
}
</script>

<template>
  <div style="display:flex;flex-direction:column;height:100%;overflow:hidden;">

    <!-- ── Header ── -->
    <div class="tld-header">
      <button class="tld-btn tld-btn-ghost" @click="router.push('/ticket-log')">Back to log</button>

      <div style="min-width:0;flex:1;">
        <div class="tld-title">{{ pageTitle }}</div>
        <div class="tld-subtitle">{{ pageSubtitle }}</div>
      </div>

      <button class="tld-btn tld-btn-secondary" @click="copyReference">Copy reference</button>
      <button class="tld-btn tld-btn-primary" @click="openFreeScout">Open FreeScout</button>
    </div>

    <!-- ── Body ── -->
    <div class="tld-body">

      <!-- Loading skeleton -->
      <div v-if="loading" class="tld-shell">
        <div style="display:flex;flex-direction:column;gap:14px;min-width:0;">
          <div class="tld-card tld-skel" style="height:110px;"></div>
          <div class="tld-card tld-skel" style="height:180px;"></div>
          <div class="tld-card tld-skel" style="height:160px;"></div>
        </div>
        <aside style="display:flex;flex-direction:column;gap:14px;min-width:0;">
          <div class="tld-card tld-skel" style="height:268px;"></div>
          <div class="tld-card tld-skel" style="height:110px;"></div>
        </aside>
      </div>

      <!-- Error state -->
      <div v-else-if="error"
           style="display:flex;align-items:center;justify-content:center;min-height:200px;">
        <div style="text-align:center;">
          <div style="font-size:15px;font-weight:600;color:var(--text-primary);margin-bottom:8px;">
            {{ error }}
          </div>
          <button class="tld-btn tld-btn-secondary" @click="load">Retry</button>
        </div>
      </div>

      <!-- Content -->
      <div v-else-if="ticket" class="tld-shell">

        <!-- ── Left column ── -->
        <div style="display:flex;flex-direction:column;gap:14px;min-width:0;">

          <!-- Summary card -->
          <div class="tld-card">
            <div class="tld-card-header">
              <span class="tld-card-title">FreeScout conversation</span>
              <span class="tld-status-badge" :style="statusBadgeStyle(ticket.status)">
                {{ ticket.status }}
              </span>
            </div>
            <div v-if="ticket.ai_summary"
                 style="font-size:13px;line-height:1.65;color:var(--text-secondary);margin-bottom:12px;">
              {{ ticket.ai_summary }}
            </div>
            <div v-if="parsedTags.length"
                 style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
              <span v-for="tag in parsedTags" :key="tag" class="tld-tag">{{ tag }}</span>
            </div>
            <div v-if="!ticket.ai_summary && !parsedTags.length"
                 style="font-size:13px;color:var(--text-tertiary);font-style:italic;">
              No summary available.
            </div>
          </div>

          <!-- Message cards -->
          <template v-if="ticket.messages?.length">
            <div v-for="msg in ticket.messages" :key="msg.id" class="tld-fs-message">
              <div class="tld-fs-header">
                <div style="display:flex;align-items:center;gap:10px;">
                  <div class="tld-avatar"
                       :style="{ background: msg.sender_role === 'agent' ? 'var(--accent)' : '#185FA5' }">
                    {{ msg.sender_role === 'agent' ? 'RA' : initials(senderName(msg)) }}
                  </div>
                  <div>
                    <div class="tld-sender-name">{{ senderName(msg) }}</div>
                    <div v-if="senderEmail(msg)" class="tld-sender-role">{{ senderEmail(msg) }}</div>
                  </div>
                </div>
                <div v-if="msg.sent_at" class="tld-msg-time">{{ msg.sent_at }}</div>
              </div>
              <div class="tld-fs-body">
                <template v-for="(line, li) in msg.body.split('\n')" :key="li">
                  <br v-if="li > 0">{{ line }}
                </template>
              </div>
            </div>
          </template>

          <!-- Empty messages state -->
          <div v-else class="tld-card"
               style="text-align:center;padding:32px;color:var(--text-tertiary);font-size:13px;">
            No conversation messages stored for this ticket.
          </div>
        </div>

        <!-- ── Right aside ── -->
        <aside style="display:flex;flex-direction:column;gap:14px;min-width:0;">

          <!-- Ticket properties -->
          <div class="tld-card">
            <div class="tld-card-header">
              <span class="tld-card-title">Ticket properties</span>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">FreeScout ID</span>
              <strong>#{{ ticket.freescout_id || '—' }}</strong>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">Customer</span>
              <strong>{{ ticket.customer_name || '—' }}</strong>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">Status</span>
              <span class="tld-status-badge" :style="statusBadgeStyle(ticket.status)">
                {{ ticket.status }}
              </span>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">Priority</span>
              <strong>{{ ticket.priority || '—' }}</strong>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">Category</span>
              <strong>{{ ticket.category || '—' }}</strong>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">Closed</span>
              <strong>{{ ticket.closed_date ? formatDate(ticket.closed_date) : '—' }}</strong>
            </div>
            <div class="tld-side-row">
              <span class="tld-label">Replies</span>
              <strong>{{ ticket.messages?.length ?? ticket.replies_count }}</strong>
            </div>
            <div class="tld-side-row tld-side-last">
              <span class="tld-label">QA Review</span>
              <span v-if="ticket.qa_review"
                    style="font-size:11px;padding:2px 8px;border-radius:4px;font-weight:600;background:var(--success-bg);color:var(--success-text);">
                Score {{ ticket.qa_review.overall_score }}/100
              </span>
              <span v-else
                    style="font-size:11px;color:var(--text-tertiary);font-style:italic;">
                Not reviewed yet
              </span>
            </div>
          </div>

          <!-- Portfolio reference -->
          <div class="tld-card">
            <div class="tld-card-header">
              <span class="tld-card-title">Portfolio reference</span>
            </div>
            <div style="font-size:13px;line-height:1.65;color:var(--text-secondary);">
              {{ ticket.portfolio_note || '—' }}
            </div>
            <div style="margin-top:12px;padding:10px 12px;border-radius:8px;background:var(--bg-secondary);font-size:11px;color:var(--text-tertiary);word-break:break-all;">
              {{ ticket.freescout_url || '—' }}
            </div>
          </div>
        </aside>
      </div>
    </div>

    <!-- ── Toast ── -->
    <Transition name="tld-toast">
      <div v-if="toast" class="tld-toast">{{ toast }}</div>
    </Transition>
  </div>
</template>

<style scoped>
/* ── Layout ── */
.tld-header {
  height: 54px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-primary);
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 0 18px;
  flex-shrink: 0;
}

.tld-body {
  flex: 1;
  overflow-y: auto;
  padding: 18px;
  background: var(--bg-secondary);
}

.tld-shell {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 310px;
  gap: 16px;
  min-height: 0;
}

/* ── Header typography ── */
.tld-title {
  font-size: 14px;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  color: var(--text-primary);
}

.tld-subtitle {
  font-size: 11px;
  color: var(--text-tertiary);
  margin-top: 2px;
}

/* ── Buttons ── */
.tld-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 10px;
  border-radius: 8px;
  font-size: 11px;
  font-weight: 500;
  cursor: pointer;
  font-family: inherit;
  transition: all 0.12s;
  white-space: nowrap;
}

.tld-btn-ghost {
  background: none;
  color: var(--text-secondary);
  border: 1px solid transparent;
}
.tld-btn-ghost:hover { background: var(--bg-secondary); }

.tld-btn-secondary {
  background: var(--bg-primary);
  color: var(--text-primary);
  border: 1px solid var(--border);
}
.tld-btn-secondary:hover { background: var(--bg-secondary); }

.tld-btn-primary {
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  border: none;
  box-shadow: 0 1px 4px rgba(224,123,57,0.30);
}
.tld-btn-primary:hover {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
  box-shadow: 0 2px 8px rgba(224,123,57,0.40);
}

/* ── Cards ── */
.tld-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: 12px;
  padding: 18px;
  box-shadow: 0 1px 3px rgba(26,16,8,0.06);
}

.tld-card-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}

.tld-card-title {
  font-size: 14px;
  font-weight: 700;
  letter-spacing: -0.2px;
  color: var(--text-primary);
}

/* ── Status badge (Solved / Closed) ── */
.tld-status-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 20px;
}

/* ── Tags ── */
.tld-tag {
  font-size: 11px;
  padding: 4px 8px;
  border-radius: 12px;
  background: var(--bg-tertiary);
  color: var(--text-secondary);
  font-weight: 600;
}

/* ── FreeScout message card ── */
.tld-fs-message {
  border: 1px solid var(--border-light);
  border-radius: 12px;
  background: var(--bg-primary);
  overflow: hidden;
}

.tld-fs-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  background: var(--bg-secondary);
  border-bottom: 1px solid var(--border-light);
}

.tld-avatar {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 10px;
  font-weight: 600;
  flex-shrink: 0;
}

.tld-sender-name {
  font-size: 13px;
  font-weight: 700;
  color: var(--text-primary);
}

.tld-sender-role {
  font-size: 11px;
  color: var(--text-tertiary);
}

.tld-msg-time {
  font-size: 11px;
  color: var(--text-tertiary);
  white-space: nowrap;
}

.tld-fs-body {
  padding: 14px;
  font-size: 13px;
  line-height: 1.65;
  color: var(--text-primary);
}

/* ── Sidebar rows ── */
.tld-side-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  padding: 9px 0;
  border-bottom: 1px solid var(--border-light);
  font-size: 12px;
}
.tld-side-last { border-bottom: none; }

.tld-label {
  color: var(--text-tertiary);
  flex-shrink: 0;
}

/* ── Skeleton ── */
.tld-skel {
  background: linear-gradient(90deg, var(--bg-secondary) 25%, var(--border-light) 50%, var(--bg-secondary) 75%) !important;
  background-size: 400% 100% !important;
  animation: tld-shimmer 1.5s ease-in-out infinite;
  box-shadow: none !important;
}
@keyframes tld-shimmer {
  0%   { background-position: 100% 0; }
  100% { background-position: -100% 0; }
}

/* ── Toast ── */
.tld-toast {
  position: fixed;
  bottom: 24px;
  left: 50%;
  transform: translateX(-50%);
  background: var(--text-primary);
  color: #fff;
  font-size: 13px;
  font-weight: 500;
  padding: 10px 18px;
  border-radius: 8px;
  z-index: 9999;
  white-space: nowrap;
  box-shadow: 0 4px 16px rgba(0,0,0,0.18);
  pointer-events: none;
}

.tld-toast-enter-active,
.tld-toast-leave-active { transition: opacity 0.22s; }
.tld-toast-enter-from,
.tld-toast-leave-to     { opacity: 0; }
</style>
