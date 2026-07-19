<template>
  <div>

    <!-- ── Toast ───────────────────────────────────────────────────────────── -->
    <Transition name="banner-fade">
      <div
        v-if="toast.show"
        :class="[
          'sticky top-0 z-10 mb-4 flex items-center gap-2 px-4 py-3 rounded-xl text-[13px] font-medium',
          toast.type === 'success'
            ? 'bg-[var(--success-bg)] text-[var(--success-text)] border border-[rgba(26,138,86,0.20)]'
            : 'bg-[var(--danger-bg)] text-[var(--danger-text)] border border-[rgba(212,43,43,0.20)]',
        ]"
      >
        <svg v-if="toast.type === 'success'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="flex-shrink-0"><polyline points="20 6 9 17 4 12"/></svg>
        <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="flex-shrink-0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        {{ toast.message }}
      </div>
    </Transition>

    <!-- ── Loading skeleton ────────────────────────────────────────────────── -->
    <div v-if="loading" class="animate-pulse">
      <div class="flex items-center gap-2 mb-[14px]">
        <div class="h-8 rounded-lg flex-1 bg-bg-tertiary" style="max-width:280px;"></div>
        <div class="h-8 w-28 rounded-lg bg-bg-tertiary"></div>
        <div class="h-8 w-28 rounded-lg bg-bg-tertiary"></div>
        <div class="h-8 w-36 rounded-lg bg-bg-tertiary"></div>
        <div class="ml-auto flex gap-2">
          <div class="h-8 w-24 rounded-lg bg-bg-tertiary"></div>
          <div class="h-8 w-24 rounded-lg bg-bg-tertiary"></div>
        </div>
      </div>
      <div class="rounded-xl border border-[var(--border-light)]" style="background:var(--bg-primary);">
        <div class="h-10 rounded-t-xl border-b border-[var(--border)]" style="background:var(--bg-secondary);"></div>
        <div v-for="i in 6" :key="i" class="h-[53px] border-b border-[var(--border-light)] last:border-0"></div>
      </div>
    </div>

    <!-- ── Error state ─────────────────────────────────────────────────────── -->
    <div v-else-if="error" class="flex flex-col items-center justify-center py-16 text-center">
      <svg class="mb-3" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <div class="text-[14px] font-semibold mb-1" style="color:var(--text-primary);">Failed to load tickets</div>
      <div class="text-[12px] mb-4" style="color:var(--text-tertiary);">{{ error }}</div>
      <button @click="load" class="btn-primary-sm">Retry</button>
    </div>

    <!-- ── Page content ────────────────────────────────────────────────────── -->
    <template v-else>

      <!-- ── Filter bar ─────────────────────────────────────────────────── -->
      <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;flex-wrap:wrap;">

        <!-- Search -->
        <div style="position:relative;flex:1;min-width:200px;max-width:280px;">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2"
            style="position:absolute;left:9px;top:50%;transform:translateY(-50%);pointer-events:none;">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
          <input
            v-model="filters.search"
            type="text"
            placeholder="Search tickets, FreeScout ID..."
            class="filter-input"
            style="padding-left:28px;"
          >
        </div>

        <!-- Status -->
        <select v-model="filters.status" class="filter-select">
          <option value="">All statuses</option>
          <option>Open</option>
          <option>Pending</option>
          <option>Resolved</option>
          <option>Closed</option>
        </select>

        <!-- Priority -->
        <select v-model="filters.priority" class="filter-select">
          <option value="">All priorities</option>
          <option>Urgent</option>
          <option>High</option>
          <option>Medium</option>
          <option>Low</option>
        </select>

        <!-- Category -->
        <select v-model="filters.category" class="filter-select">
          <option value="">All categories</option>
          <option>Bug</option>
          <option>How-to</option>
          <option>Config</option>
          <option>Integration</option>
          <option>App</option>
          <option>General</option>
        </select>

        <!-- Date range -->
        <div style="display:flex;align-items:center;gap:4px;">
          <input v-model="filters.date_from" type="date" class="filter-date">
          <span style="font-size:11px;color:var(--text-tertiary);">to</span>
          <input v-model="filters.date_to" type="date" class="filter-date">
        </div>

        <!-- Right actions -->
        <div style="margin-left:auto;display:flex;gap:8px;align-items:center;">
          <button @click="exportCsv" class="btn-secondary-sm">Export CSV</button>
          <button @click="openAddModal" class="btn-primary-sm">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New ticket
          </button>
        </div>
      </div>

      <!-- ── Table card ─────────────────────────────────────────────────── -->
      <div class="ticket-table-wrap">
        <table class="tickets-table">
          <thead>
            <tr>
              <th style="width:36px;"><input type="checkbox" @change="toggleAll" :checked="allChecked"></th>
              <th style="width:40px;"></th>
              <th>Subject / FreeScout ID</th>
              <th>Priority</th>
              <th>Status</th>
              <th>System prompt</th>
              <th style="text-align:right;">Replies</th>
              <th style="text-align:right;">Tokens</th>
              <th style="text-align:right;">Cost</th>
              <th style="text-align:right;">Avg. resolve</th>
              <th style="text-align:right;">Created</th>
              <th style="width:72px;text-align:center;">Actions</th>
            </tr>
          </thead>
          <tbody>

            <!-- Empty state -->
            <tr v-if="!tickets.length" class="no-hover">
              <td colspan="12" style="padding:40px;text-align:center;color:var(--text-tertiary);font-size:13px;cursor:default;">
                No tickets found.
                <button
                  v-if="hasActiveFilters"
                  @click="clearFilters"
                  style="color:var(--accent);background:none;border:none;cursor:pointer;font-size:13px;margin-left:4px;font-family:var(--font);"
                >Clear filters</button>
              </td>
            </tr>

            <!-- Rows -->
            <tr v-for="ticket in tickets" :key="ticket.id" @click="goToTicket(ticket)">

              <!-- Checkbox -->
              <td @click.stop style="cursor:default;">
                <input type="checkbox" :value="ticket.id" v-model="selected" @click.stop>
              </td>

              <!-- Avatar -->
              <td>
                <div class="t-avatar" :style="{ background: avatarColor(ticket.customer_name) }">
                  {{ avatarInitials(ticket.customer_name) }}
                </div>
              </td>

              <!-- Subject / FreeScout ID -->
              <td>
                <div style="font-weight:500;font-size:13px;color:var(--text-primary);">{{ ticket.title }}</div>
                <div style="font-size:11px;color:var(--text-tertiary);margin-top:1px;">
                  {{ ticket.customer_name || '—' }}<template v-if="ticket.freescout_id"> · <span style="font-family:var(--mono);">#{{ ticket.freescout_id }}</span></template>
                </div>
              </td>

              <!-- Priority -->
              <td>
                <span class="t-badge" :class="`t-badge-${ticket.priority?.toLowerCase()}`">
                  {{ ticket.priority?.toLowerCase() }}
                </span>
              </td>

              <!-- Status -->
              <td>
                <span style="display:inline-flex;align-items:center;gap:6px;">
                  <span class="t-dot" :class="`t-dot-${ticket.status?.toLowerCase()}`"></span>
                  {{ ticket.status }}
                </span>
              </td>

              <!-- System prompt -->
              <td>
                <span
                  v-if="ticket.system_prompt_name"
                  class="t-agent-pill"
                  :style="systemPromptPillStyle(ticket.system_prompt_slug)"
                >{{ ticket.system_prompt_name }}</span>
                <span v-else style="font-size:11px;color:var(--text-tertiary);">—</span>
              </td>

              <!-- Replies -->
              <td style="text-align:right;">
                <span style="font-weight:600;" :style="{ color: repliesColor(ticket.replies_count) }">{{ ticket.replies_count }}</span>
                <span style="font-size:10px;margin-left:3px;" :style="{ color: repliesColor(ticket.replies_count) }">/ 3.5</span>
              </td>

              <!-- Tokens -->
              <td style="text-align:right;font-family:var(--mono);font-size:11px;color:var(--text-primary);">
                {{ formatTokens(ticket.total_tokens) }}
              </td>

              <!-- Cost -->
              <td style="text-align:right;font-family:var(--mono);font-size:11px;" :style="{ color: costColor(ticket.total_cost_usd) }">
                {{ formatCost(ticket.total_cost_usd) }}
              </td>

              <!-- Avg. resolve -->
              <td style="text-align:right;font-size:12px;" :style="{ color: resolveColor(ticket.first_response_minutes) }">
                {{ formatMinutes(ticket.first_response_minutes) }}
              </td>

              <!-- Created -->
              <td style="text-align:right;font-size:12px;color:var(--text-tertiary);">
                {{ formatDate(ticket.created_at) }}
              </td>

              <!-- Actions -->
              <td style="text-align:center;cursor:default;" @click.stop>
                <button @click.stop="openEditModal(ticket)" class="t-act-btn t-act-edit" title="Edit">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                  </svg>
                </button>
                <button @click.stop="confirmDelete(ticket)" class="t-act-btn t-act-del" title="Delete">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"/>
                    <path d="M19 6l-1 14H6L5 6"/>
                    <path d="M10 11v6"/><path d="M14 11v6"/>
                    <path d="M9 6V4h6v2"/>
                  </svg>
                </button>
              </td>

            </tr>
          </tbody>
        </table>
      </div>

      <!-- ── Pagination ──────────────────────────────────────────────────── -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;font-size:12px;color:var(--text-tertiary);">
        <span>Showing {{ tickets.length }} of {{ pagination.total }} tickets</span>
        <div v-if="pagination.last_page > 1" style="display:flex;gap:6px;">
          <button class="btn-secondary-sm" :disabled="pagination.page === 1" @click="goToPage(pagination.page - 1)">Previous</button>
          <template v-for="p in visiblePages" :key="p">
            <button
              class="btn-secondary-sm"
              :style="p === pagination.page ? 'background:var(--accent);color:#fff;border-color:var(--accent);' : ''"
              @click="goToPage(p)"
            >{{ p }}</button>
          </template>
          <button class="btn-secondary-sm" :disabled="pagination.page === pagination.last_page" @click="goToPage(pagination.page + 1)">Next</button>
        </div>
      </div>

    </template>

    <!-- ══════════════════════════════════════════════════════════════════════
         Add Ticket Modal
    ══════════════════════════════════════════════════════════════════════ -->
    <Transition name="modal-fade">
      <div
        v-if="showModal"
        style="position:fixed;inset:0;background:rgba(0,0,0,0.42);z-index:9200;display:flex;align-items:center;justify-content:center;padding:22px;"
        @click.self="closeModal"
      >
        <div style="background:var(--bg-primary);border-radius:var(--radius-lg);width:560px;max-width:95vw;max-height:90vh;overflow-y:auto;box-shadow:0 8px 40px rgba(26,16,8,0.18);">

          <!-- Header -->
          <div style="display:flex;align-items:center;justify-content:space-between;padding:18px 20px 14px;border-bottom:1px solid var(--border);">
            <div>
              <div style="font-size:15px;font-weight:700;color:var(--text-primary);">{{ editingTicket ? 'Edit ticket' : 'Add ticket' }}</div>
              <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">
                {{ editingTicket ? 'Update ticket metadata and settings.' : 'Manually add a FreeScout ticket to the analysis queue.' }}
              </div>
            </div>
            <button @click="closeModal" style="border:none;background:none;cursor:pointer;padding:4px;color:var(--text-tertiary);border-radius:6px;line-height:0;transition:color .15s;" class="hover:text-text-primary">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>

          <!-- Body -->
          <div style="padding:20px;display:flex;flex-direction:column;gap:14px;">

            <!-- Inline API error -->
            <div v-if="modal.error" style="padding:10px 14px;border-radius:8px;font-size:12px;background:var(--danger-bg);color:var(--danger-text);border:1px solid rgba(212,43,43,0.20);">
              {{ modal.error }}
            </div>

            <!-- Title -->
            <div style="display:flex;flex-direction:column;gap:6px;">
              <label class="modal-label">Ticket title <span style="color:var(--danger);">*</span></label>
              <input
                v-model="modal.form.title"
                type="text"
                placeholder="e.g. Members appearing as group organisers"
                class="modal-input"
                :style="modal.fieldErrors.title ? 'border-color:var(--danger);' : ''"
              >
              <div v-if="modal.fieldErrors.title" style="font-size:11px;color:var(--danger);">{{ modal.fieldErrors.title }}</div>
            </div>

            <!-- FreeScout ID + URL -->
            <div style="display:flex;gap:12px;">
              <div style="flex:0 0 140px;display:flex;flex-direction:column;gap:6px;">
                <label class="modal-label">FreeScout ID</label>
                <input v-model="modal.form.freescout_id" type="text" placeholder="141644" class="modal-input" style="font-family:var(--mono);">
              </div>
              <div style="flex:1;display:flex;flex-direction:column;gap:6px;">
                <label class="modal-label">FreeScout URL</label>
                <input v-model="modal.form.freescout_url" type="url" placeholder="https://help.example.com/conversation/141644" class="modal-input">
              </div>
            </div>

            <!-- Customer name + email -->
            <div style="display:flex;gap:12px;">
              <div style="flex:1;display:flex;flex-direction:column;gap:6px;">
                <label class="modal-label">Customer name</label>
                <input v-model="modal.form.customer_name" type="text" placeholder="Kelly.lifewithlydia" class="modal-input">
              </div>
              <div style="flex:1;display:flex;flex-direction:column;gap:6px;">
                <label class="modal-label">Customer email</label>
                <input v-model="modal.form.customer_email" type="email" placeholder="customer@example.com" class="modal-input">
              </div>
            </div>

            <!-- Category + Priority -->
            <div style="display:flex;gap:12px;">
              <div style="flex:1;display:flex;flex-direction:column;gap:6px;">
                <label class="modal-label">Category</label>
                <select v-model="modal.form.category" class="modal-input">
                  <option>Bug</option>
                  <option>How-to</option>
                  <option>Config</option>
                  <option>Integration</option>
                  <option>App</option>
                  <option>General</option>
                </select>
              </div>
              <div style="flex:1;display:flex;flex-direction:column;gap:6px;">
                <label class="modal-label">Priority</label>
                <select v-model="modal.form.priority" class="modal-input">
                  <option>Low</option>
                  <option>Medium</option>
                  <option>High</option>
                  <option>Urgent</option>
                </select>
              </div>
            </div>

            <!-- Status (edit mode only) -->
            <div v-if="editingTicket" style="display:flex;flex-direction:column;gap:6px;">
              <label class="modal-label">Status</label>
              <select v-model="modal.form.status" class="modal-input">
                <option>Open</option>
                <option>Pending</option>
                <option>Resolved</option>
                <option>Closed</option>
              </select>
            </div>

            <!-- System prompt -->
            <div style="display:flex;flex-direction:column;gap:6px;">
              <label class="modal-label">System prompt</label>
              <select v-model="modal.form.system_prompt_id" class="modal-input">
                <option value="">No system prompt assigned</option>
                <option v-for="prompt in assignableSystemPrompts" :key="prompt.id" :value="prompt.id">{{ prompt.name }}</option>
              </select>
            </div>

          </div>

          <!-- Footer -->
          <div style="display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:14px 20px;border-top:1px solid var(--border);">
            <button @click="closeModal" class="btn-secondary-sm">Cancel</button>
            <button @click="saveTicket" :disabled="modal.saving" class="btn-primary-sm">
              {{ modal.saving ? 'Saving…' : (editingTicket ? 'Save changes' : 'Add ticket') }}
            </button>
          </div>

        </div>
      </div>
    </Transition>

  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useApi } from '../composables/useApi.js'

const router = useRouter()
const api    = useApi()

// ── Avatar palette ─────────────────────────────────────────────────────────
const AVATAR_COLORS = [
  '#185FA5', '#6c5ce7', '#1a9e6f', '#c48a12', '#d93636',
  '#e84393', '#0984e3', '#E07B39', '#8B5CF6', '#1a8a56',
  '#d85a30', '#0097b2', '#7a3010', '#4a0080',
]
function avatarColor(name) {
  if (!name) return '#9C8878'
  let h = 0
  for (let i = 0; i < name.length; i++) h = name.charCodeAt(i) + ((h << 5) - h)
  return AVATAR_COLORS[Math.abs(h) % AVATAR_COLORS.length]
}
function avatarInitials(name) {
  if (!name) return '?'
  return name.split(/[.\s_\-@]/).filter(Boolean).slice(0, 2).map(p => p[0].toUpperCase()).join('')
}

// ── State ──────────────────────────────────────────────────────────────────
const tickets        = ref([])
const systemPrompts  = ref([])
// Study tickets prompt auto-assigns only in the Study Tickets chatbox — not manually assignable here.
const assignableSystemPrompts = computed(() => systemPrompts.value.filter(p => p.slug !== 'study-ticket'))
const loading        = ref(true)
const error          = ref(null)
const selected       = ref([])
const showModal      = ref(false)
const editingTicket  = ref(null) // null = create mode, object = edit mode
const toast          = reactive({ show: false, type: 'success', message: '' })
let   toastTimer     = null

const pagination = reactive({ page: 1, per_page: 20, total: 0, last_page: 1 })

const filters = reactive({
  search: '', status: '', category: '', priority: '', date_from: '', date_to: '',
})

const modal = reactive({
  saving: false, error: null, fieldErrors: {},
  form: {
    title: '', freescout_id: '', freescout_url: '',
    customer_name: '', customer_email: '',
    category: 'General', priority: 'Medium', status: 'Open', system_prompt_id: '',
  },
})

// ── Search — debounced 300ms ────────────────────────────────────────────────
let searchTimer = null
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { pagination.page = 1; load() }, 300)
})

// Filter selects + dates — immediate
watch(
  () => [filters.status, filters.category, filters.priority, filters.date_from, filters.date_to],
  () => { pagination.page = 1; load() },
)

// ── Computed ───────────────────────────────────────────────────────────────
const allChecked = computed(() =>
  tickets.value.length > 0 && selected.value.length === tickets.value.length,
)
const hasActiveFilters = computed(() =>
  !!(filters.search || filters.status || filters.category || filters.priority || filters.date_from || filters.date_to),
)
const visiblePages = computed(() => {
  const total = pagination.last_page
  const cur   = pagination.page
  if (total <= 5) return Array.from({ length: total }, (_, i) => i + 1)
  const pages = new Set([1, total, cur])
  if (cur > 1) pages.add(cur - 1)
  if (cur < total) pages.add(cur + 1)
  return [...pages].sort((a, b) => a - b)
})

// ── Toast ──────────────────────────────────────────────────────────────────
function showToast(type, message) {
  clearTimeout(toastTimer)
  Object.assign(toast, { show: true, type, message })
  toastTimer = setTimeout(() => { toast.show = false }, 4000)
}
onUnmounted(() => { clearTimeout(toastTimer); clearTimeout(searchTimer) })

// ── Load ───────────────────────────────────────────────────────────────────
async function load() {
  loading.value = true
  error.value   = null
  const params = new URLSearchParams({ page: String(pagination.page) })
  if (filters.search)    params.set('search',    filters.search)
  if (filters.status)    params.set('status',    filters.status)
  if (filters.category)  params.set('category',  filters.category)
  if (filters.priority)  params.set('priority',  filters.priority)
  if (filters.date_from) params.set('date_from', filters.date_from)
  if (filters.date_to)   params.set('date_to',   filters.date_to)
  const res = await api.get(`tickets?${params}`)
  loading.value = false
  if (res.success) {
    tickets.value          = res.data?.data      ?? []
    pagination.total       = res.data?.total     ?? 0
    pagination.page        = res.data?.page      ?? 1
    pagination.per_page    = res.data?.per_page  ?? 20
    pagination.last_page   = res.data?.last_page ?? 1
  } else {
    error.value = res.message || 'Could not load tickets.'
  }
}

async function loadSystemPrompts() {
  const res = await api.get('system-prompts')
  if (res.success) systemPrompts.value = res.data ?? []
}

onMounted(() => { load(); loadSystemPrompts() })

// ── Navigation ─────────────────────────────────────────────────────────────
function goToTicket(ticket) { router.push(`/tickets/${ticket.id}`) }
function goToPage(p) {
  if (p < 1 || p > pagination.last_page) return
  pagination.page = p; load()
}

// ── Select all ─────────────────────────────────────────────────────────────
function toggleAll(e) {
  selected.value = e.target.checked ? tickets.value.map(t => t.id) : []
}

// ── Delete ─────────────────────────────────────────────────────────────────
async function confirmDelete(ticket) {
  if (!window.confirm(`Delete ticket "${ticket.title}"? This cannot be undone.`)) return
  const res = await api.del(`tickets/${ticket.id}`)
  if (res.success) {
    tickets.value      = tickets.value.filter(t => t.id !== ticket.id)
    pagination.total   = Math.max(0, pagination.total - 1)
    showToast('success', `"${ticket.title}" deleted.`)
  } else {
    showToast('error', res.message || 'Could not delete ticket.')
  }
}

// ── Clear filters ──────────────────────────────────────────────────────────
function clearFilters() {
  Object.assign(filters, { search: '', status: '', category: '', priority: '', date_from: '', date_to: '' })
}

// ── Export CSV ─────────────────────────────────────────────────────────────
function exportCsv() {
  if (!tickets.value.length) return
  const cols = ['ID','FreeScout ID','Title','Customer','Category','Priority','Status','Replies','Tokens','Cost','Agent','Created']
  const rows = tickets.value.map(t => [
    t.id, t.freescout_id, `"${(t.title || '').replace(/"/g,'""')}"`,
    t.customer_name, t.category, t.priority, t.status,
    t.replies_count, t.total_tokens, t.total_cost_usd, t.system_prompt_name, t.created_at,
  ])
  const csv  = [cols, ...rows].map(r => r.join(',')).join('\n')
  const blob = new Blob([csv], { type: 'text/csv' })
  const url  = URL.createObjectURL(blob)
  const a    = Object.assign(document.createElement('a'), { href: url, download: `tickets-${new Date().toISOString().slice(0,10)}.csv` })
  a.click(); URL.revokeObjectURL(url)
}

// ── Modal ──────────────────────────────────────────────────────────────────
function openAddModal() {
  editingTicket.value = null
  Object.assign(modal.form, {
    title: '', freescout_id: '', freescout_url: '',
    customer_name: '', customer_email: '',
    category: 'General', priority: 'Medium', status: 'Open', system_prompt_id: '',
  })
  modal.error = null; modal.fieldErrors = {}; modal.saving = false
  showModal.value = true
}

function openEditModal(ticket) {
  editingTicket.value = ticket
  Object.assign(modal.form, {
    title:          ticket.title          ?? '',
    freescout_id:   ticket.freescout_id   ?? '',
    freescout_url:  ticket.freescout_url  ?? '',
    customer_name:  ticket.customer_name  ?? '',
    customer_email: ticket.customer_email ?? '',
    category:       ticket.category       ?? 'General',
    priority:       ticket.priority       ?? 'Medium',
    status:         ticket.status         ?? 'Open',
    system_prompt_id: ticket.system_prompt_id ?? '',
  })
  modal.error = null; modal.fieldErrors = {}; modal.saving = false
  showModal.value = true
}

function closeModal() { showModal.value = false; editingTicket.value = null }

async function saveTicket() {
  modal.fieldErrors = {}; modal.error = null
  if (!modal.form.title.trim()) { modal.fieldErrors.title = 'Ticket title is required.'; return }
  modal.saving = true

  const body = {
    title:          modal.form.title.trim(),
    freescout_id:   modal.form.freescout_id.trim(),
    freescout_url:  modal.form.freescout_url.trim(),
    customer_name:  modal.form.customer_name.trim(),
    customer_email: modal.form.customer_email.trim(),
    category:       modal.form.category,
    priority:       modal.form.priority,
    system_prompt_id: modal.form.system_prompt_id || null,
  }

  let res
  if (editingTicket.value) {
    body.status = modal.form.status
    res = await api.put(`tickets/${editingTicket.value.id}`, body)
  } else {
    res = await api.post('tickets', body)
  }

  modal.saving = false

  if (res.success) {
    if (editingTicket.value) {
      const idx = tickets.value.findIndex(t => t.id === editingTicket.value.id)
      if (idx !== -1) tickets.value[idx] = res.data
      showToast('success', 'Ticket updated.')
    } else {
      tickets.value.unshift(res.data)
      pagination.total += 1
      showToast('success', 'Ticket added.')
    }
    showModal.value     = false
    editingTicket.value = null
  } else if (res.data?.errors || res.errors) {
    const errs = res.data?.errors || res.errors || {}
    modal.fieldErrors = Object.fromEntries(
      Object.entries(errs).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]),
    )
  } else {
    modal.error = res.message || 'Could not save ticket.'
  }
}

// ── Style helpers ──────────────────────────────────────────────────────────
function systemPromptPillStyle(slug) {
  if (slug === 'prod-bug-analyst')  return { background: '#fff4ee',          color: '#d85a30'          }
  if (slug === 'general-wordpress') return { background: 'var(--success-bg)', color: 'var(--success-text)' }
  return                                   { background: 'var(--accent-bg)',  color: 'var(--accent)'    }
}
function repliesColor(count) {
  if (count <= 3) return 'var(--success)'
  if (count <= 4) return 'var(--warning)'
  return 'var(--danger)'
}
function costColor(usd) {
  if (!usd || usd < 0.005) return 'var(--success)'
  if (usd < 0.010) return 'var(--warning)'
  return 'var(--danger)'
}
function resolveColor(mins) {
  if (!mins) return 'var(--text-tertiary)'
  if (mins <= 240) return 'var(--success)'
  if (mins <= 720) return 'var(--warning)'
  return 'var(--danger)'
}

// ── Format helpers ─────────────────────────────────────────────────────────
function formatTokens(n) { return n ? Number(n).toLocaleString() : '0' }
function formatCost(c)   { return c ? '$' + Number(c).toFixed(3) : '$0.000' }
function formatMinutes(mins) {
  if (!mins) return '—'
  const h = Math.floor(mins / 60), m = mins % 60
  if (h === 0) return `${m}m`
  if (m === 0) return `${h}h`
  return `${h}h ${String(m).padStart(2,'0')}m`
}
function formatDate(d) {
  if (!d) return '—'
  try { return new Date(d).toLocaleDateString('en-US', { month:'short', day:'numeric', year:'numeric' }) }
  catch { return d }
}
</script>

<style scoped>
/* ── Filter bar inputs ────────────────────────────────────────────────── */
.filter-input {
  width: 100%;
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  transition: border-color 0.12s;
}
.filter-input:focus  { border-color: var(--accent); }
.filter-select {
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  transition: border-color 0.12s;
}
.filter-select:focus { border-color: var(--accent); }
.filter-date {
  padding: 5px 8px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  transition: border-color 0.12s;
}
.filter-date:focus   { border-color: var(--accent); }

/* ── Table card wrapper ───────────────────────────────────────────────── */
.ticket-table-wrap {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  overflow-x: auto;
  padding: 0;
}

/* ── Data table — matches .data-table from prototype exactly ─────────── */
.tickets-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}
.tickets-table thead th {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  text-align: left;
  padding: 10px 12px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
  position: sticky;
  top: 0;
  white-space: nowrap;
}
.tickets-table thead th:first-child { border-radius: 8px 0 0 0; }
.tickets-table thead th:last-child  { border-radius: 0 8px 0 0; }
.tickets-table tbody td {
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}
.tickets-table tbody tr { cursor: pointer; transition: background 0.1s; }
.tickets-table tbody tr:hover { background: var(--accent-bg); }
.tickets-table tbody tr.no-hover { cursor: default; }
.tickets-table tbody tr.no-hover:hover { background: transparent; }
.tickets-table tbody tr:last-child td { border-bottom: none; }

/* ── Avatar ───────────────────────────────────────────────────────────── */
.t-avatar {
  width: 28px; height: 28px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 10px; font-weight: 600; flex-shrink: 0;
  user-select: none;
}

/* ── Priority badges ──────────────────────────────────────────────────── */
.t-badge {
  display: inline-flex; align-items: center;
  font-size: 11px; font-weight: 500;
  padding: 3px 10px; border-radius: 20px;
}
.t-badge-urgent { background: var(--danger);    color: #fff; }
.t-badge-high   { background: var(--danger-bg); color: var(--danger-text); }
.t-badge-medium { background: var(--warning-bg);color: var(--warning-text); }
.t-badge-low    { background: var(--success-bg);color: var(--success-text); }

/* ── Status dot ───────────────────────────────────────────────────────── */
.t-dot {
  width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0;
  display: inline-block;
}
.t-dot-open     { background: var(--success); }
.t-dot-pending  { background: var(--warning); }
.t-dot-resolved { background: #6c5ce7; }
.t-dot-closed   { background: var(--text-tertiary); }

/* ── Agent pill ───────────────────────────────────────────────────────── */
.t-agent-pill {
  font-size: 11px;
  padding: 2px 7px;
  border-radius: 4px;
  font-weight: 500;
}

/* ── Action buttons ───────────────────────────────────────────────────── */
.t-act-btn {
  border: none; background: none; cursor: pointer;
  padding: 3px 5px; border-radius: 4px;
  color: var(--text-tertiary);
  transition: color 0.15s;
}
.t-act-edit:hover { color: var(--accent); }
.t-act-del:hover  { color: var(--danger); }

/* ── Primary button ───────────────────────────────────────────────────── */
.btn-primary-sm {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 5px 10px; font-size: 11px; font-weight: 600;
  border-radius: 7px; border: none; cursor: pointer;
  font-family: var(--font);
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  box-shadow: 0 1px 4px rgba(224,123,57,0.30);
  transition: all 0.12s;
  letter-spacing: 0.1px;
}
.btn-primary-sm:hover {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
  box-shadow: 0 2px 8px rgba(224,123,57,0.40);
}
.btn-primary-sm:disabled { opacity: 0.65; cursor: not-allowed; }

/* ── Secondary button ─────────────────────────────────────────────────── */
.btn-secondary-sm {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 5px 10px; font-size: 11px; font-weight: 500;
  border-radius: 7px; border: 1px solid var(--border); cursor: pointer;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  transition: all 0.12s;
}
.btn-secondary-sm:hover    { background: var(--bg-secondary); }
.btn-secondary-sm:disabled { opacity: 0.5; cursor: not-allowed; }

/* ── Modal form fields ────────────────────────────────────────────────── */
.modal-label {
  font-size: 12px;
  font-weight: 500;
  color: var(--text-primary);
}
.modal-input {
  padding: 9px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 14px;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  outline: none;
  width: 100%;
  transition: border-color 0.12s;
}
.modal-input:focus { border-color: var(--accent); }

/* ── Transitions ──────────────────────────────────────────────────────── */
.banner-fade-enter-active, .banner-fade-leave-active { transition: opacity 0.2s ease; }
.banner-fade-enter-from,  .banner-fade-leave-to      { opacity: 0; }
.modal-fade-enter-active, .modal-fade-leave-active   { transition: opacity 0.15s ease; }
.modal-fade-enter-from,   .modal-fade-leave-to       { opacity: 0; }
</style>
