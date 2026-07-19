<template>
  <div class="je-root">

    <!-- ── Toast ─────────────────────────────────────────────────── -->
    <Transition name="je-toast-fade">
      <div
        v-if="toast.show"
        :class="['je-toast', toast.type === 'error' ? 'je-toast-error' : 'je-toast-success']"
      >{{ toast.message }}</div>
    </Transition>

    <!-- ── Filter bar ─────────────────────────────────────────────── -->
    <div class="je-filter-bar">

      <!-- Search -->
      <div class="je-search-wrap">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2" class="je-search-icon">
          <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
        </svg>
        <input
          v-model="searchInput"
          @input="debouncedSearch"
          type="text"
          placeholder="Search Jira ID, ticket..."
          class="je-search-input"
          @focus="e => e.target.style.borderColor = 'var(--accent)'"
          @blur="e => e.target.style.borderColor = 'var(--border)'"
        />
      </div>

      <!-- Weekly / Monthly toggle -->
      <div class="je-view-toggle">
        <button
          :class="['je-scv-btn', viewMode === 'weekly' ? 'je-scv-active' : '']"
          @click="setView('weekly')"
        >Weekly</button>
        <button
          :class="['je-scv-btn', 'je-scv-btn-last', viewMode === 'monthly' ? 'je-scv-active' : '']"
          @click="setView('monthly')"
        >Monthly</button>
      </div>

      <!-- Date range -->
      <input
        type="date"
        v-model="dateFrom"
        @change="load"
        class="je-date-input"
        @focus="e => e.target.style.borderColor = 'var(--accent)'"
        @blur="e => e.target.style.borderColor = 'var(--border)'"
      />
      <span class="je-date-sep">to</span>
      <input
        type="date"
        v-model="dateTo"
        @change="load"
        class="je-date-input"
        @focus="e => e.target.style.borderColor = 'var(--accent)'"
        @blur="e => e.target.style.borderColor = 'var(--border)'"
      />

      <!-- Status filter -->
      <select v-model="filterStatus" @change="load" class="je-filter-select">
        <option value="">All statuses</option>
        <option>Open</option>
        <option>In Progress</option>
        <option>Resolved</option>
        <option>Closed</option>
      </select>

      <!-- Export + Add -->
      <div class="je-filter-actions">
        <button class="je-btn je-btn-secondary je-btn-sm" @click="exportCsv">Export</button>
        <button class="je-btn je-btn-primary je-btn-sm" @click="openCreateModal">+ Add escalation</button>
      </div>
    </div>

    <!-- ── 4 Metric cards ────────────────────────────────────────── -->
    <div class="je-metric-grid">

      <div class="je-metric-card" style="border-left:3px solid var(--danger);padding-left:12px;">
        <div class="je-metric-label">Open escalations</div>
        <div class="je-metric-value" style="color:var(--danger);">{{ metrics.open }}</div>
        <div class="je-metric-target">Awaiting dev response</div>
      </div>

      <div class="je-metric-card" style="border-left:3px solid var(--warning);padding-left:12px;">
        <div class="je-metric-label">Avg days open</div>
        <div class="je-metric-value" style="color:var(--warning);">{{ metrics.avg_days_open }}d</div>
        <div class="je-metric-target">Since escalation</div>
      </div>

      <div class="je-metric-card" style="border-left:3px solid var(--success);padding-left:12px;">
        <div class="je-metric-label">Resolved this month</div>
        <div class="je-metric-value" style="color:var(--success);">{{ metrics.resolved_this_month }}</div>
        <div class="je-metric-target">Avg 5.1d to resolve</div>
      </div>

      <div class="je-metric-card" style="border-left:3px solid var(--text-tertiary);padding-left:12px;">
        <div class="je-metric-label">Total escalations</div>
        <div class="je-metric-value">{{ metrics.total }}</div>
        <div class="je-metric-target">Since tracking started</div>
      </div>

    </div>

    <!-- ══════════════════════════════════════════════════════════════
         WEEKLY VIEW
    ══════════════════════════════════════════════════════════════ -->
    <div v-show="viewMode === 'weekly'">

      <!-- Skeleton -->
      <div v-if="loading" class="je-skeleton-card"></div>

      <!-- Error -->
      <div v-else-if="error" class="je-error-state">
        <div class="je-error-text">{{ error }}</div>
        <button class="je-btn je-btn-secondary je-btn-sm" @click="load">Retry</button>
      </div>

      <!-- Table card -->
      <div v-else class="je-table-card">
        <div style="overflow-x:auto;">
          <table class="je-data-table">
            <thead>
              <tr>
                <th>Ticket ID</th>
                <th>Jira ID / link</th>
                <th>Issue title</th>
                <th>Jira status</th>
                <th>Jira created</th>
                <th>Days open</th>
                <th>My status</th>
                <th>Notes</th>
                <th style="width:72px;text-align:center;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <!-- Empty state -->
              <tr v-if="escalations.length === 0">
                <td colspan="9" class="je-empty-cell">
                  No Jira escalations found. Create one with the button above.
                </td>
              </tr>

              <!-- Rows -->
              <tr
                v-for="esc in escalations"
                :key="esc.id"
                class="je-table-row"
                @click="openEditModal(esc)"
              >
                <!-- Ticket ID — clickable link to FreeScout when freescout_url is set -->
                <td class="je-freescout-cell" @click.stop>
                  <a
                    v-if="esc.freescout_url && esc.freescout_id"
                    :href="esc.freescout_url"
                    target="_blank"
                    rel="noopener"
                    class="je-freescout-link"
                  >{{ esc.freescout_id }}</a>
                  <span v-else-if="esc.freescout_id" class="je-freescout-plain">{{ esc.freescout_id }}</span>
                  <span v-else class="je-cell-muted">—</span>
                </td>

                <!-- Jira ID / link — stops row-click propagation -->
                <td @click.stop>
                  <a
                    v-if="esc.jira_url && esc.jira_id"
                    :href="esc.jira_url"
                    target="_blank"
                    rel="noopener"
                    class="je-jira-link"
                  >{{ esc.jira_id }}</a>
                  <span v-else-if="esc.jira_id" class="je-jira-id-plain">{{ esc.jira_id }}</span>
                  <span v-else class="je-cell-muted">—</span>
                </td>

                <!-- Issue title -->
                <td class="je-title-cell">{{ esc.summary || '—' }}</td>

                <!-- Jira status badge -->
                <td>
                  <span class="je-badge" :style="jiraStatusStyle(esc.jira_status)">{{ esc.jira_status }}</span>
                </td>

                <!-- Jira created — "Apr 17" format -->
                <td class="je-created-cell">{{ fmtCreated(esc.jira_created_date) }}</td>

                <!-- Days open — colored by priority -->
                <td :style="daysOpenStyle(esc)" class="je-days-cell">
                  {{ esc.days_open !== null ? esc.days_open + 'd' : '—' }}
                </td>

                <!-- My status pills — stops propagation -->
                <td @click.stop class="je-status-pill-cell">
                  <template v-if="esc.my_statuses && esc.my_statuses.length">
                    <span
                      v-for="s in esc.my_statuses"
                      :key="s"
                      :class="['je-status-pill', pillClass(s)]"
                    >{{ s }}</span>
                  </template>
                  <span v-else class="je-cell-muted">—</span>
                </td>

                <!-- Notes -->
                <td class="je-notes-cell">{{ esc.notes || '' }}</td>

                <!-- Actions — stops propagation -->
                <td class="je-actions-cell" @click.stop>
                  <button
                    class="je-action-btn"
                    title="Edit"
                    @mouseenter="e => e.currentTarget.style.color = 'var(--accent)'"
                    @mouseleave="e => e.currentTarget.style.color = 'var(--text-tertiary)'"
                    @click="openEditModal(esc)"
                  >
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                      <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                      <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                    </svg>
                  </button>
                  <button
                    class="je-action-btn"
                    title="Delete"
                    @mouseenter="e => e.currentTarget.style.color = 'var(--danger)'"
                    @mouseleave="e => e.currentTarget.style.color = 'var(--text-tertiary)'"
                    @click="deleteEscalation(esc)"
                  >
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

        <!-- Pagination -->
        <div v-if="lastPage > 1" class="je-pagination">
          <button :disabled="page === 1" @click="goPage(page - 1)" class="je-page-btn">Previous</button>
          <span class="je-page-info">Page {{ page }} of {{ lastPage }}</span>
          <button :disabled="page === lastPage" @click="goPage(page + 1)" class="je-page-btn">Next</button>
        </div>
      </div>

    </div>

    <!-- ══════════════════════════════════════════════════════════════
         MONTHLY VIEW
    ══════════════════════════════════════════════════════════════ -->
    <div v-show="viewMode === 'monthly'">

      <div v-if="loadingMonthly" class="je-skeleton-card"></div>

      <div v-else class="je-table-card" style="overflow-x:auto;">
        <table class="je-scorecard-table">
          <thead>
            <tr>
              <th class="je-sc-first-col">Status</th>
              <th
                v-for="m in monthCols"
                :key="m.idx"
                :style="m.isFuture ? 'text-align:center;color:var(--text-tertiary);' : m.isCurrent ? 'text-align:center;font-weight:700;' : 'text-align:center;'"
              >{{ m.isCurrent ? m.name + ' ●' : m.name }}</th>
              <th style="text-align:center;color:var(--purple);font-weight:600;">Total</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in monthlyRows" :key="row.status">
              <td class="je-sc-first-col je-metric-name">{{ row.status }}</td>
              <td
                v-for="m in monthCols"
                :key="m.idx"
                :class="['je-week-cell', m.isCurrent && row.counts[m.idx] > 0 ? 'je-week-red' : '']"
                :style="m.isCurrent && row.counts[m.idx] > 0 ? 'font-weight:700;' : ''"
              >{{ m.isFuture ? '—' : (row.counts[m.idx] || 0) }}</td>
              <td class="je-week-cell" style="background:var(--purple-bg);color:var(--purple);font-weight:600;">{{ row.total }}</td>
            </tr>
            <!-- Total row -->
            <tr class="je-monthly-total-row">
              <td class="je-sc-first-col" style="font-weight:600;">Total escalations</td>
              <td
                v-for="m in monthCols"
                :key="m.idx"
                :class="['je-week-cell']"
                :style="m.isCurrent
                  ? 'font-weight:700;background:var(--warning-bg);color:var(--warning-text);'
                  : m.isFuture ? '' : 'font-weight:500;'"
              >{{ m.isFuture ? '—' : (monthlyColTotals[m.idx] || 0) }}</td>
              <td class="je-week-cell" style="background:var(--purple-bg);color:var(--purple);font-weight:600;">{{ monthlyGrandTotal }}</td>
            </tr>
          </tbody>
        </table>
      </div>

    </div>


    <!-- ══════════════════════════════════════════════════════════════
         CREATE / EDIT MODAL
    ══════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div
        v-if="showModal"
        class="je-modal-overlay"
        @click.self="closeModal"
      >
        <div class="je-modal-box">

          <!-- Modal header -->
          <div class="je-modal-header">
            <div>
              <div class="je-modal-title">{{ isEditMode ? 'Edit escalation' : '+ Add Jira escalation' }}</div>
              <div class="je-modal-sub">
                {{ isEditMode
                    ? (form.freescout_id ? form.freescout_id + ' · ' : '') + (form.jira_id || '')
                    : 'Link a FreeScout ticket to a Jira issue and track it' }}
              </div>
            </div>
            <button
              class="je-modal-close"
              @click="closeModal"
              @mouseover="e => e.currentTarget.style.background = 'var(--bg-tertiary)'"
              @mouseout="e => e.currentTarget.style.background = 'var(--bg-secondary)'"
            >✕</button>
          </div>

          <!-- Error banner -->
          <div v-if="modalError" class="je-modal-error">{{ modalError }}</div>

          <!-- Modal body — 2-column grid -->
          <div class="je-modal-body">

            <!-- FreeScout ticket ID -->
            <div class="je-form-group">
              <label class="je-form-label">Ticket ID</label>
              <input
                v-model="form.freescout_id"
                type="text"
                placeholder="136650"
                class="je-form-input je-form-mono"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Jira ID -->
            <div class="je-form-group">
              <label class="je-form-label">Jira ID</label>
              <input
                v-model="form.jira_id"
                type="text"
                placeholder="QUERY-xxxx"
                class="je-form-input je-form-mono"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- FreeScout URL (full width) -->
            <div class="je-form-group" style="grid-column:1/-1;">
              <label class="je-form-label">FreeScout ticket URL</label>
              <input
                v-model="form.freescout_url"
                type="url"
                placeholder="https://help.example.com/conversation/136650"
                class="je-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Jira URL (full width) -->
            <div class="je-form-group" style="grid-column:1/-1;">
              <label class="je-form-label">Jira URL</label>
              <input
                v-model="form.jira_url"
                type="url"
                placeholder="https://company.atlassian.net/browse/JIRA-xxxx"
                class="je-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Issue title (full width) -->
            <div class="je-form-group" style="grid-column:1/-1;">
              <label class="je-form-label">Issue title</label>
              <input
                v-model="form.summary"
                type="text"
                placeholder="Brief description of the bug or issue"
                class="je-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Priority -->
            <div class="je-form-group">
              <label class="je-form-label">Priority</label>
              <select v-model="form.priority" class="je-form-input">
                <option value="P1">P1 — Critical</option>
                <option value="P2">P2 — High</option>
                <option value="P3">P3 — Medium</option>
                <option value="P4">P4 — Low</option>
              </select>
            </div>

            <!-- Jira status -->
            <div class="je-form-group">
              <label class="je-form-label">Jira status</label>
              <select v-model="form.jira_status" class="je-form-input">
                <option>Open</option>
                <option>In Progress</option>
                <option>In Review</option>
                <option>Resolved</option>
                <option>Closed</option>
              </select>
            </div>

            <!-- Jira created date -->
            <div class="je-form-group">
              <label class="je-form-label">Jira created date</label>
              <input
                v-model="form.jira_created_date"
                type="date"
                class="je-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Last replied date -->
            <div class="je-form-group">
              <label class="je-form-label">Last replied</label>
              <input
                v-model="form.last_replied_date"
                type="date"
                class="je-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- My status multi-select (full width) -->
            <div class="je-form-group" style="grid-column:1/-1;">
              <label class="je-form-label" style="display:flex;align-items:center;justify-content:space-between;">
                <span>
                  My status
                  <span style="font-size:10px;color:var(--text-tertiary);font-weight:400;">(select multiple)</span>
                </span>
                <button
                  type="button"
                  class="je-add-status-btn"
                  @click="showAddStatus = true"
                >+ Add option</button>
              </label>

              <!-- Picker -->
              <div class="je-status-picker">
                <div
                  v-for="opt in statusOptions"
                  :key="opt"
                  :class="['je-status-option', form.selected_statuses.includes(opt) ? 'je-status-selected' : '']"
                  @click="toggleStatusOption(opt)"
                >
                  {{ opt }}
                  <span
                    class="je-del-opt"
                    @click.stop="deleteStatusOption(opt)"
                    title="Remove option"
                  >✕</span>
                </div>
              </div>

              <!-- Add new status input row -->
              <div v-if="showAddStatus" class="je-add-status-row">
                <input
                  v-model="newStatusInput"
                  type="text"
                  placeholder="New status label..."
                  class="je-form-input"
                  style="flex:1;"
                  @keydown.enter="confirmAddStatus"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
                <button type="button" class="je-btn je-btn-primary je-btn-sm" @click="confirmAddStatus">Add</button>
                <button type="button" class="je-btn je-btn-ghost je-btn-sm" @click="cancelAddStatus">Cancel</button>
              </div>
            </div>

            <!-- Notes (full width) -->
            <div class="je-form-group" style="grid-column:1/-1;">
              <label class="je-form-label">Notes / workaround</label>
              <textarea
                v-model="form.notes"
                rows="2"
                placeholder="Customer-facing workaround, context, ticket links..."
                class="je-form-input je-form-textarea"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              ></textarea>
            </div>

          </div><!-- end body -->

          <!-- Modal footer -->
          <div class="je-modal-footer">
            <button class="je-btn je-btn-ghost je-btn-sm" @click="closeModal">Cancel</button>
            <button class="je-btn je-btn-primary je-btn-sm" :disabled="savingModal" @click="submitModal">
              {{ savingModal ? 'Saving…' : (isEditMode ? 'Save changes' : 'Save escalation') }}
            </button>
          </div>

        </div>
      </div>
    </Teleport>

  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useApi } from '@/composables/useApi.js'

const api = useApi()

// ── Default status options (matches prototype) ──────────────────────────────
const DEFAULT_STATUS_OPTIONS = ['Check tomorrow', 'Waiting dev', 'Needs reply', 'Resolved', 'On hold']

// ── State — list / filters ──────────────────────────────────────────────────
const escalations  = ref([])
const loading      = ref(false)
const error        = ref('')
const metrics      = reactive({ open: 0, avg_days_open: 0, resolved_this_month: 0, total: 0 })

const searchInput  = ref('')
const filterStatus = ref('')
const dateFrom     = ref('')
const dateTo       = ref('')
const page         = ref(1)
const lastPage     = ref(1)
const viewMode     = ref('weekly')

// ── State — monthly view ────────────────────────────────────────────────────
const allEscalations = ref([])
const loadingMonthly = ref(false)

// ── State — modal ───────────────────────────────────────────────────────────
const showModal    = ref(false)
const isEditMode   = ref(false)
const editingId    = ref(null)
const savingModal  = ref(false)
const modalError   = ref('')
const statusOptions    = ref([...DEFAULT_STATUS_OPTIONS])
const showAddStatus    = ref(false)
const newStatusInput   = ref('')

const form = reactive({
  freescout_id:      '',
  freescout_url:     '',
  jira_id:           '',
  jira_url:          '',
  summary:           '',
  priority:          'P3',
  jira_status:       'Open',
  jira_created_date: '',
  last_replied_date: '',
  selected_statuses: [],
  notes:             '',
})

// ── Toast ───────────────────────────────────────────────────────────────────
const toast    = reactive({ show: false, type: 'success', message: '' })
let toastTimer = null

let searchTimer = null

// ── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(() => load())

// ── Weekly table load ───────────────────────────────────────────────────────
async function load() {
  loading.value = true
  error.value   = ''
  try {
    const params = new URLSearchParams()
    if (searchInput.value)  params.set('search',    searchInput.value)
    if (filterStatus.value) params.set('status',    filterStatus.value)
    if (dateFrom.value)     params.set('date_from', dateFrom.value)
    if (dateTo.value)       params.set('date_to',   dateTo.value)
    params.set('page', String(page.value))

    const res = await api.get(`jira-escalations?${params}`)
    if (res.success) {
      escalations.value = res.data.data     || []
      lastPage.value    = res.data.last_page || 1
      const m = res.data.metrics || {}
      metrics.open                = m.open                || 0
      metrics.avg_days_open       = m.avg_days_open       || 0
      metrics.resolved_this_month = m.resolved_this_month || 0
      metrics.total               = m.total               || 0
    } else {
      error.value = res.message || 'Could not load Jira escalations.'
    }
  } catch {
    error.value = 'Could not load Jira escalations.'
  } finally {
    loading.value = false
  }
}

function debouncedSearch() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { page.value = 1; load() }, 300)
}

function goPage(n) {
  page.value = n
  load()
}

// ── Monthly view ────────────────────────────────────────────────────────────
async function loadAllForMonthly() {
  if (loadingMonthly.value) return
  loadingMonthly.value = true
  try {
    const res = await api.get('jira-escalations?page=1&per_page=500')
    if (res.success) allEscalations.value = res.data.data || []
  } finally {
    loadingMonthly.value = false
  }
}

function setView(v) {
  viewMode.value = v
  if (v === 'monthly' && allEscalations.value.length === 0) loadAllForMonthly()
}

const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const JIRA_STATUSES_ORDER = ['Open', 'In Progress', 'In Review', 'Resolved', 'Closed']

const monthCols = computed(() => {
  const now          = new Date()
  const currentMonth = now.getMonth()
  return MONTH_NAMES.map((name, idx) => ({
    name,
    idx,
    isCurrent: idx === currentMonth,
    isFuture:  idx > currentMonth,
  }))
})

const monthlyRows = computed(() => {
  const year = new Date().getFullYear()
  return JIRA_STATUSES_ORDER.map(status => {
    const counts = {}
    let total = 0
    monthCols.value.forEach(m => {
      if (m.isFuture) { counts[m.idx] = null; return }
      const cnt = allEscalations.value.filter(esc => {
        if (esc.jira_status !== status || !esc.jira_created_date) return false
        const d = new Date(esc.jira_created_date)
        return d.getFullYear() === year && d.getMonth() === m.idx
      }).length
      counts[m.idx] = cnt
      total += cnt
    })
    return { status, counts, total }
  })
})

const monthlyColTotals = computed(() => {
  const totals = {}
  monthCols.value.forEach(m => {
    if (m.isFuture) { totals[m.idx] = null; return }
    totals[m.idx] = monthlyRows.value.reduce((sum, row) => sum + (row.counts[m.idx] || 0), 0)
  })
  return totals
})

const monthlyGrandTotal = computed(() =>
  monthlyRows.value.reduce((sum, row) => sum + row.total, 0)
)

// ── Modal ───────────────────────────────────────────────────────────────────
function openCreateModal() {
  isEditMode.value = false
  editingId.value  = null
  modalError.value = ''
  showAddStatus.value  = false
  newStatusInput.value = ''
  statusOptions.value  = [...DEFAULT_STATUS_OPTIONS]
  Object.assign(form, {
    freescout_id: '', freescout_url: '', jira_id: '', jira_url: '', summary: '',
    priority: 'P3', jira_status: 'Open',
    jira_created_date: new Date().toISOString().slice(0, 10),
    last_replied_date: '',
    selected_statuses: [], notes: '',
  })
  showModal.value = true
}

function openEditModal(esc) {
  isEditMode.value = true
  editingId.value  = esc.id
  modalError.value = ''
  showAddStatus.value  = false
  newStatusInput.value = ''

  // Merge any existing status values into options if not already present
  const merged = [...DEFAULT_STATUS_OPTIONS]
  if (esc.my_statuses) {
    esc.my_statuses.forEach(s => { if (!merged.includes(s)) merged.push(s) })
  }
  statusOptions.value = merged

  Object.assign(form, {
    freescout_id:      esc.freescout_id       || '',
    freescout_url:     esc.freescout_url      || '',
    jira_id:           esc.jira_id            || '',
    jira_url:          esc.jira_url           || '',
    summary:           esc.summary            || '',
    priority:          esc.priority           || 'P3',
    jira_status:       esc.jira_status        || 'Open',
    jira_created_date: esc.jira_created_date  || '',
    last_replied_date: esc.last_replied_date  || '',
    selected_statuses: esc.my_statuses ? [...esc.my_statuses] : [],
    notes:             esc.notes              || '',
  })
  showModal.value = true
}

function closeModal() {
  showModal.value      = false
  showAddStatus.value  = false
  newStatusInput.value = ''
}

function toggleStatusOption(opt) {
  const idx = form.selected_statuses.indexOf(opt)
  if (idx === -1) form.selected_statuses.push(opt)
  else form.selected_statuses.splice(idx, 1)
}

function deleteStatusOption(opt) {
  if (!window.confirm(`Remove "${opt}" from options?`)) return
  statusOptions.value = statusOptions.value.filter(o => o !== opt)
  const idx = form.selected_statuses.indexOf(opt)
  if (idx !== -1) form.selected_statuses.splice(idx, 1)
}

function confirmAddStatus() {
  const val = newStatusInput.value.trim()
  if (!val) return
  if (!statusOptions.value.includes(val)) statusOptions.value.push(val)
  if (!form.selected_statuses.includes(val)) form.selected_statuses.push(val)
  newStatusInput.value = ''
  showAddStatus.value  = false
}

function cancelAddStatus() {
  newStatusInput.value = ''
  showAddStatus.value  = false
}

async function submitModal() {
  if (!form.summary.trim()) {
    modalError.value = 'Issue title is required.'
    return
  }
  savingModal.value = true
  modalError.value  = ''
  try {
    const payload = {
      freescout_id:      form.freescout_id.trim(),
      freescout_url:     form.freescout_url.trim(),
      jira_id:           form.jira_id.trim(),
      jira_url:          form.jira_url.trim(),
      summary:           form.summary.trim(),
      priority:          form.priority,
      jira_status:       form.jira_status,
      jira_created_date: form.jira_created_date || null,
      last_replied_date: form.last_replied_date || null,
      my_statuses:       form.selected_statuses.join(','),
      notes:             form.notes.trim(),
    }

    let res
    if (isEditMode.value) {
      res = await api.put(`jira-escalations/${editingId.value}`, payload)
    } else {
      res = await api.post('jira-escalations', payload)
    }

    if (res.success) {
      if (isEditMode.value) {
        const idx = escalations.value.findIndex(e => e.id === editingId.value)
        if (idx !== -1) escalations.value[idx] = res.data
        showToast('Jira escalation updated.')
      } else {
        escalations.value.unshift(res.data)
        metrics.total++
        if (!['Resolved', 'Closed'].includes(res.data.jira_status)) metrics.open++
        showToast('Jira escalation created.')
      }
      // Invalidate monthly cache so it refreshes on next view
      allEscalations.value = []
      closeModal()
    } else {
      modalError.value = res.message || 'Could not save escalation.'
    }
  } finally {
    savingModal.value = false
  }
}

async function deleteEscalation(esc) {
  if (!window.confirm(`Delete escalation "${esc.summary || esc.jira_id}"? This cannot be undone.`)) return
  const res = await api.del(`jira-escalations/${esc.id}`)
  if (res.success) {
    escalations.value = escalations.value.filter(e => e.id !== esc.id)
    metrics.total     = Math.max(0, metrics.total - 1)
    if (!['Resolved', 'Closed'].includes(esc.jira_status)) metrics.open = Math.max(0, metrics.open - 1)
    allEscalations.value = []
    showToast('Jira escalation deleted.')
  }
}

// ── Export CSV ──────────────────────────────────────────────────────────────
function exportCsv() {
  const headers = ['FreeScout ID', 'Jira ID', 'Summary', 'Priority', 'Jira Status', 'Jira Created', 'Days Open', 'My Status', 'Notes']
  const rows = escalations.value.map(e => [
    e.freescout_id, e.jira_id, e.summary, e.priority, e.jira_status,
    e.jira_created_date, e.days_open !== null ? e.days_open : '',
    e.my_statuses ? e.my_statuses.join('; ') : '', e.notes,
  ])
  const csv = [headers, ...rows].map(r => r.map(v => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\n')
  const a   = document.createElement('a')
  a.href    = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv)
  a.download = 'jira-escalations.csv'
  a.click()
}

// ── Toast ────────────────────────────────────────────────────────────────────
function showToast(message, type = 'success') {
  clearTimeout(toastTimer)
  toast.message = message
  toast.type    = type
  toast.show    = true
  toastTimer    = setTimeout(() => { toast.show = false }, 4000)
}

// ── Style helpers ─────────────────────────────────────────────────────────────

function priorityBadgeClass(priority) {
  return { P1: 'je-badge-urgent', P2: 'je-badge-high', P3: 'je-badge-medium', P4: 'je-badge-low' }[priority] || 'je-badge-medium'
}

function jiraStatusStyle(status) {
  const map = {
    'Open':        'background:#fce8e8;color:var(--danger);',
    'In Progress': 'background:#fff3cd;color:#856404;',
    'In Review':   'background:#fff3cd;color:#856404;',
    'Resolved':    'background:#d4edda;color:var(--success-text);',
    'Closed':      'background:var(--bg-secondary);color:var(--text-tertiary);',
  }
  return map[status] || 'background:var(--bg-secondary);color:var(--text-tertiary);'
}

// Days open text color based on priority (from prototype observation)
function daysOpenStyle(esc) {
  const colorMap = { P1: 'var(--danger)', P2: 'var(--warning)', P3: 'var(--warning)', P4: 'var(--success)' }
  return `font-weight:600;color:${colorMap[esc.priority] || 'var(--text-primary)' }`
}

// Last replied color by days since reply
function lastRepliedStyle(esc) {
  if (!esc.last_replied_date) return 'font-size:11px;color:var(--text-secondary);'
  const today = new Date()
  const d     = new Date(esc.last_replied_date)
  const days  = Math.floor((today - d) / 86400000)
  if (days >= 4) return 'font-size:11px;color:var(--danger);font-weight:500;'
  if (days >= 2) return 'font-size:11px;color:var(--warning);font-weight:500;'
  return 'font-size:11px;color:var(--text-secondary);'
}

// Status pill CSS class (table display)
function pillClass(status) {
  const map = {
    'Check tomorrow': 'je-pill-check',
    'Waiting dev':    'je-pill-waiting',
    'Needs reply':    'je-pill-reply',
    'Resolved':       'je-pill-done',
    'On hold':        'je-pill-default',
  }
  return map[status] || 'je-pill-default'
}

// "Apr 17" date format for Jira created column
function fmtCreated(dateStr) {
  if (!dateStr) return '—'
  const d = new Date(dateStr)
  if (isNaN(d.getTime())) return '—'
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
}
</script>

<style scoped>
/* ── Root ─────────────────────────────────────────────────────── */
.je-root {
  position: relative;
}

/* ── Toast ────────────────────────────────────────────────────── */
.je-toast {
  position: fixed;
  top: 60px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 300;
  padding: 10px 20px;
  border-radius: var(--radius-lg);
  font-size: 13px;
  font-weight: 500;
  white-space: nowrap;
  box-shadow: var(--shadow-md);
}
.je-toast-success {
  background: var(--success-bg);
  color: var(--success-text);
  border: 1px solid rgba(26,138,86,0.20);
}
.je-toast-error {
  background: var(--danger-bg);
  color: var(--danger-text);
  border: 1px solid rgba(212,43,43,0.20);
}
.je-toast-fade-enter-active, .je-toast-fade-leave-active { transition: opacity .25s, transform .25s; }
.je-toast-fade-enter-from, .je-toast-fade-leave-to { opacity: 0; transform: translateX(-50%) translateY(-6px); }

/* ── Filter bar ───────────────────────────────────────────────── */
.je-filter-bar {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 14px;
  flex-wrap: wrap;
}

/* Search */
.je-search-wrap {
  position: relative;
  flex: 1;
  min-width: 180px;
  max-width: 260px;
}
.je-search-icon {
  position: absolute;
  left: 9px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}
.je-search-input {
  width: 100%;
  padding: 6px 10px 6px 28px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  transition: border-color .15s;
}

/* Weekly/Monthly view toggle */
.je-view-toggle {
  display: flex;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  flex-shrink: 0;
}
.je-scv-btn {
  padding: 6px 14px;
  font-size: 12px;
  font-weight: 500;
  border: none;
  cursor: pointer;
  background: var(--bg-primary);
  color: var(--text-secondary);
  font-family: var(--font);
  border-right: 1px solid var(--border);
  transition: all .15s;
}
.je-scv-btn-last { border-right: none; }
.je-scv-btn:hover { background: var(--bg-tertiary); }
.je-scv-active { background: var(--accent) !important; color: #fff !important; }

/* Date inputs */
.je-date-input {
  padding: 5px 8px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  transition: border-color .15s;
}
.je-date-sep {
  font-size: 11px;
  color: var(--text-tertiary);
}

/* Status filter select */
.je-filter-select {
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  outline: none;
}

/* Action buttons group */
.je-filter-actions {
  margin-left: auto;
  display: flex;
  gap: 6px;
}

/* ── Metric cards ─────────────────────────────────────────────── */
.je-metric-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 16px;
}
.je-metric-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 16px 18px;
  box-shadow: var(--shadow-sm);
  position: relative;
  overflow: hidden;
}
.je-metric-label {
  font-size: 13px;
  color: var(--text-secondary);
  margin-bottom: 6px;
  font-weight: 500;
}
.je-metric-value {
  font-size: 30px;
  font-weight: 800;
  letter-spacing: -1px;
  color: var(--text-primary);
}
.je-metric-target {
  font-size: 12px;
  color: var(--text-tertiary);
  margin-top: 4px;
}

/* ── Table card ───────────────────────────────────────────────── */
.je-table-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 0;
  box-shadow: var(--shadow-sm);
  overflow: hidden;
}

/* Skeleton */
.je-skeleton-card {
  height: 320px;
  border-radius: var(--radius-lg);
  background: var(--bg-tertiary);
  animation: je-pulse 1.4s ease-in-out infinite;
}
@keyframes je-pulse { 0%,100%{opacity:1} 50%{opacity:.45} }

/* Error state */
.je-error-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: 60px 0;
}
.je-error-text {
  font-size: 14px;
  font-weight: 600;
  color: var(--danger);
}

/* ── Data table ───────────────────────────────────────────────── */
.je-data-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 14px;
}
.je-data-table thead th {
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
.je-data-table thead th:first-child { border-radius: var(--radius) 0 0 0; }
.je-data-table thead th:last-child  { border-radius: 0 var(--radius) 0 0; }
.je-data-table tbody td {
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}
.je-table-row { cursor: pointer; transition: background 0.1s; }
.je-table-row:hover { background: var(--accent-bg); }
.je-data-table tbody tr:last-child td { border-bottom: none; }

/* Cells */
.je-freescout-cell {
  white-space: nowrap;
}
.je-freescout-link {
  color: #0052cc;
  font-weight: 600;
  font-family: var(--mono);
  font-size: 11px;
  text-decoration: none;
}
.je-freescout-link:hover { text-decoration: underline; }
.je-freescout-plain {
  font-family: var(--mono);
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
}
.je-jira-link {
  color: #0052cc;
  font-weight: 600;
  font-family: var(--mono);
  font-size: 11px;
  text-decoration: none;
}
.je-jira-link:hover { text-decoration: underline; }
.je-jira-id-plain {
  font-family: var(--mono);
  font-size: 11px;
  font-weight: 500;
  color: var(--text-secondary);
}
.je-title-cell {
  font-size: 12px;
  max-width: 200px;
}
.je-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 20px;
  white-space: nowrap;
}
/* Priority badge variants */
.je-badge-urgent { background: var(--danger);    color: #fff; }
.je-badge-high   { background: var(--danger-bg);  color: var(--danger-text); }
.je-badge-medium { background: var(--warning-bg); color: var(--warning-text); }
.je-badge-low    { background: var(--success-bg); color: var(--success-text); }

.je-created-cell {
  font-size: 11px;
  color: var(--text-tertiary);
  white-space: nowrap;
}
.je-days-cell { white-space: nowrap; }
.je-cell-muted {
  font-size: 11px;
  color: var(--text-tertiary);
}

/* My status pills in table */
.je-status-pill-cell { white-space: nowrap; }
.je-status-pill {
  display: inline-flex;
  align-items: center;
  font-size: 10px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 10px;
  margin-right: 3px;
}
.je-pill-check   { background: var(--accent-light);  color: var(--accent);          border: 1px solid rgba(224,123,57,0.25); }
.je-pill-waiting { background: #eef2ff;               color: #4338ca;                border: 1px solid rgba(67,56,202,0.2); }
.je-pill-reply   { background: var(--danger-bg);      color: var(--danger-text);     border: 1px solid rgba(212,43,43,0.2); }
.je-pill-done    { background: var(--success-bg);     color: var(--success-text);    border: 1px solid rgba(26,138,86,0.2); }
.je-pill-default { background: var(--bg-tertiary);    color: var(--text-secondary);  border: 1px solid var(--border); }

/* Notes cell */
.je-notes-cell {
  font-size: 11px;
  color: var(--text-secondary);
  max-width: 220px;
}

/* Actions */
.je-actions-cell { text-align: center; }
.je-action-btn {
  border: none;
  background: none;
  cursor: pointer;
  padding: 3px 5px;
  color: var(--text-tertiary);
  border-radius: 4px;
  transition: color .15s;
}

/* Empty cell */
.je-empty-cell {
  padding: 48px 0;
  text-align: center;
  font-size: 13px;
  color: var(--text-tertiary);
}

/* ── Pagination ───────────────────────────────────────────────── */
.je-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 12px 16px;
  border-top: 1px solid var(--border-light);
}
.je-page-btn {
  padding: 5px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-secondary);
  cursor: pointer;
  transition: background .12s;
}
.je-page-btn:hover:not(:disabled) { background: var(--bg-secondary); }
.je-page-btn:disabled { opacity: .4; cursor: not-allowed; }
.je-page-info { font-size: 12px; color: var(--text-tertiary); }

/* ── Monthly / scorecard table ────────────────────────────────── */
.je-scorecard-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}
.je-scorecard-table th {
  text-align: left;
  font-size: 11px;
  padding: 8px 10px;
  color: var(--text-tertiary);
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
  white-space: nowrap;
}
.je-scorecard-table td {
  padding: 10px;
  font-size: 13px;
  border-bottom: 1px solid var(--border-light);
}
.je-scorecard-table tbody tr:last-child td { border-bottom: none; }
.je-sc-first-col {
  padding-left: 14px;
  min-width: 160px;
  text-align: left;
}
.je-metric-name { font-weight: 500; }
.je-week-cell {
  text-align: center;
  font-weight: 500;
}
.je-week-red {
  color: var(--danger);
  background: var(--danger-bg);
}
.je-monthly-total-row { font-weight: 600; }

/* ── Modal ────────────────────────────────────────────────────── */
.je-modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(26, 16, 8, 0.45);
  z-index: 9000;
  display: flex;
  align-items: center;
  justify-content: center;
}
.je-modal-box {
  background: var(--bg-primary);
  border-radius: var(--radius-lg);
  box-shadow: 0 8px 40px rgba(26, 16, 8, 0.22);
  width: 600px;
  max-width: 96vw;
  max-height: 92vh;
  overflow-y: auto;
  animation: jeModalIn .18s ease-out;
}
@keyframes jeModalIn {
  from { opacity: 0; transform: translateY(-10px) scale(0.97); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

/* Modal header */
.je-modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 18px 20px 14px;
  border-bottom: 1px solid var(--border);
}
.je-modal-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-primary);
  letter-spacing: -0.3px;
}
.je-modal-sub {
  font-size: 12px;
  color: var(--text-tertiary);
  margin-top: 2px;
}
.je-modal-close {
  background: var(--bg-secondary);
  border: none;
  cursor: pointer;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  font-size: 16px;
  color: var(--text-secondary);
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background .12s;
  flex-shrink: 0;
}

/* Modal error */
.je-modal-error {
  margin: 0 20px 0;
  padding: 8px 12px;
  background: var(--danger-bg);
  color: var(--danger-text);
  border-radius: var(--radius);
  font-size: 12px;
  margin-top: 12px;
}

/* Modal body — 2-column grid */
.je-modal-body {
  padding: 18px 20px;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

/* Modal footer */
.je-modal-footer {
  padding: 14px 20px 18px;
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  border-top: 1px solid var(--border-light);
}

/* ── Form elements ────────────────────────────────────────────── */
.je-form-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.je-form-label {
  font-size: 12px;
  font-weight: 500;
  color: var(--text-secondary);
}
.je-form-input {
  padding: 9px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 14px;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  outline: none;
  width: 100%;
  box-sizing: border-box;
  transition: border-color .15s;
}
.je-form-input:focus { border-color: var(--accent); }
.je-form-mono { font-family: var(--mono); font-size: 12px; }
.je-form-textarea {
  resize: vertical;
  line-height: 1.6;
  min-height: 64px;
}

/* ── My status picker ─────────────────────────────────────────── */
.je-add-status-btn {
  font-size: 10px;
  font-weight: 500;
  color: var(--accent);
  background: var(--accent-light);
  border: 1px solid rgba(224, 123, 57, 0.25);
  border-radius: 6px;
  padding: 2px 8px;
  cursor: pointer;
  transition: background .12s;
  flex-shrink: 0;
}
.je-add-status-btn:hover { background: #f5e4d4; }

.je-status-picker {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding: 8px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--bg-secondary);
  min-height: 38px;
}
.je-status-option {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 20px;
  background: var(--bg-primary);
  color: var(--text-secondary);
  border: 1.5px solid var(--border);
  cursor: pointer;
  transition: all .12s;
  user-select: none;
}
.je-status-option:hover {
  border-color: var(--accent);
  color: var(--accent);
}
.je-status-selected {
  background: var(--accent-light);
  color: var(--accent);
  border-color: rgba(224, 123, 57, 0.4);
  font-weight: 600;
}
.je-del-opt {
  display: none;
  font-size: 12px;
  line-height: 1;
  margin-left: 2px;
  opacity: 0.6;
}
.je-status-option:hover .je-del-opt { display: inline; }

.je-add-status-row {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 6px;
}

/* ── Buttons ──────────────────────────────────────────────────── */
.je-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 16px;
  border-radius: var(--radius);
  font-size: 12px;
  font-weight: 500;
  cursor: pointer;
  border: none;
  font-family: var(--font);
  transition: all .12s;
}
.je-btn-primary {
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  box-shadow: 0 1px 4px rgba(224,123,57,0.30);
}
.je-btn-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
}
.je-btn-primary:disabled { opacity: .6; cursor: not-allowed; }
.je-btn-secondary {
  background: var(--bg-primary);
  color: var(--text-primary);
  border: 1px solid var(--border);
}
.je-btn-secondary:hover:not(:disabled) { background: var(--bg-secondary); }
.je-btn-ghost {
  background: none;
  color: var(--text-secondary);
  border: 1px solid transparent;
}
.je-btn-ghost:hover { background: var(--bg-secondary); }
.je-btn-sm { padding: 5px 10px; font-size: 11px; }
</style>
