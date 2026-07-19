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
      <div class="grid gap-3 mb-4" style="grid-template-columns:repeat(4,1fr);">
        <div v-for="i in 4" :key="i" class="h-[80px] rounded-xl bg-[var(--bg-tertiary)]"></div>
      </div>
      <div class="flex items-center gap-2 mb-[14px]">
        <div class="h-8 rounded-lg bg-[var(--bg-tertiary)]" style="flex:1;max-width:320px;"></div>
        <div class="h-8 w-28 rounded-lg bg-[var(--bg-tertiary)]"></div>
        <div class="h-8 w-24 rounded-lg bg-[var(--bg-tertiary)]"></div>
        <div class="h-8 w-24 rounded-lg bg-[var(--bg-tertiary)]"></div>
        <div class="h-8 w-28 rounded-lg bg-[var(--bg-tertiary)]"></div>
        <div class="h-8 w-28 rounded-lg bg-[var(--bg-tertiary)]"></div>
        <div class="ml-auto h-8 w-32 rounded-lg bg-[var(--bg-tertiary)]"></div>
      </div>
      <div class="rounded-xl border border-[var(--border-light)]" style="background:var(--bg-primary);">
        <div class="h-10 rounded-t-xl border-b border-[var(--border)]" style="background:var(--bg-secondary);"></div>
        <div v-for="i in 6" :key="i" class="h-[53px] border-b border-[var(--border-light)] last:border-0"></div>
      </div>
    </div>

    <!-- ── Error state ─────────────────────────────────────────────────────── -->
    <div v-else-if="error" class="flex flex-col items-center justify-center py-16 text-center">
      <svg class="mb-3" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <div style="font-size:14px;font-weight:600;color:var(--text-primary);" class="mb-1">Failed to load ticket log</div>
      <div style="font-size:12px;color:var(--text-tertiary);" class="mb-4">{{ error }}</div>
      <button @click="load" class="tl-btn-primary">Retry</button>
    </div>

    <!-- ── Page content ────────────────────────────────────────────────────── -->
    <template v-else>

      <!-- ── Page header ─────────────────────────────────────────────────── -->
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:16px;flex-wrap:wrap;">
        <div>
          <div style="font-size:13px;color:var(--text-secondary);line-height:1.55;max-width:760px;">Manual archive for solved / closed FreeScout tickets. Add one row per ticket each week now; later this same table can be filled automatically from FreeScout.</div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
          <button class="tl-btn-secondary" @click="importCsv">Import CSV</button>
          <button class="tl-btn-primary" @click="openAddModal">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add ticket
          </button>
        </div>
      </div>

      <!-- ── 4 Metric cards ──────────────────────────────────────────────── -->
      <div class="metrics-row" style="margin-bottom:16px;">

        <div class="metric-card" style="border-left:3px solid var(--success);padding-left:12px;">
          <div class="tl-metric-label">Logged this week</div>
          <div class="tl-metric-value" style="color:var(--success);">{{ metrics.logged_this_week }}</div>
          <div class="tl-metric-target">Closed / solved tickets</div>
        </div>

        <div class="metric-card" style="border-left:3px solid var(--accent);padding-left:12px;">
          <div class="tl-metric-label">Total references</div>
          <div class="tl-metric-value">{{ metrics.total_references }}</div>
          <div class="tl-metric-target">Portfolio archive</div>
        </div>

        <div class="metric-card" style="border-left:3px solid var(--purple);padding-left:12px;">
          <div class="tl-metric-label">Top category</div>
          <div class="tl-metric-value" style="color:var(--purple);">{{ metrics.top_category || '—' }}</div>
          <div class="tl-metric-target">Most logged work</div>
        </div>

        <div class="metric-card" style="border-left:3px solid var(--warning);padding-left:12px;">
          <div class="tl-metric-label">Needs note</div>
          <div class="tl-metric-value" style="color:var(--warning);">{{ metrics.needs_note }}</div>
          <div class="tl-metric-target">Add portfolio summary</div>
        </div>

      </div>

      <!-- ── Filter bar ───────────────────────────────────────────────────── -->
      <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;flex-wrap:wrap;">

        <!-- Search -->
        <div style="position:relative;flex:1;min-width:220px;max-width:320px;">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2"
            style="position:absolute;left:9px;top:50%;transform:translateY(-50%);pointer-events:none;">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
          <input
            v-model="filters.search"
            type="text"
            placeholder="Search title, ID, customer..."
            class="tl-filter-input"
            style="padding-left:28px;"
          >
        </div>

        <!-- Period -->
        <select v-model="filters.period" class="tl-filter-select">
          <option value="all">All time</option>
          <option value="week">Weekly</option>
          <option value="month">Monthly</option>
          <option value="quarter">Quarterly</option>
        </select>

        <!-- Date range -->
        <input v-model="filters.date_from" type="date" class="tl-filter-date">
        <span style="font-size:11px;color:var(--text-tertiary);">to</span>
        <input v-model="filters.date_to" type="date" class="tl-filter-date">

        <!-- Status -->
        <select v-model="filters.status" class="tl-filter-select">
          <option value="">All statuses</option>
          <option>Solved</option>
          <option>Closed</option>
        </select>

        <!-- Category -->
        <select v-model="filters.category" class="tl-filter-select">
          <option value="">All categories</option>
          <option>Bug</option>
          <option>How-to</option>
          <option>Config</option>
          <option>Integration</option>
          <option>App</option>
          <option>General</option>
        </select>

        <!-- Clear -->
        <button class="tl-btn-secondary" @click="clearFilters">Clear</button>

        <!-- Export archive — margin-left:auto pushes to right -->
        <button class="tl-btn-secondary" style="margin-left:auto;" @click="exportArchive">Export archive</button>

      </div>

      <!-- ── Table card ────────────────────────────────────────────────────── -->
      <div class="tl-table-wrap">
        <table class="tl-table">
          <thead>
            <tr>
              <th>FreeScout ID</th>
              <th>Ticket title</th>
              <th>Status</th>
              <th>Closed date</th>
              <th style="text-align:right;">Replies</th>
              <th>QA Review</th>
              <th style="width:172px;min-width:172px;">Actions</th>
            </tr>
          </thead>
          <tbody>

            <!-- Empty state -->
            <tr v-if="!entries.length" class="no-hover">
              <td colspan="7" style="padding:32px;text-align:center;color:var(--text-tertiary);font-size:13px;cursor:default;">
                No ticket logs match the current filters.
                <button
                  v-if="hasActiveFilters"
                  @click="clearFilters"
                  style="color:var(--accent);background:none;border:none;cursor:pointer;font-size:13px;margin-left:4px;font-family:var(--font);"
                >Clear filters</button>
              </td>
            </tr>

            <!-- Rows -->
            <tr
              v-for="entry in entries"
              :key="entry.id"
              class="tl-row"
              @click="goToDetail(entry)"
            >

              <!-- FreeScout ID -->
              <td style="font-family:var(--mono);font-size:12px;font-weight:700;color:var(--text-secondary);white-space:nowrap;">
                {{ entry.freescout_id ? '#' + entry.freescout_id : '—' }}
              </td>

              <!-- Ticket title + link -->
              <td>
                <div style="font-weight:600;font-size:13px;color:var(--text-primary);">{{ entry.title }}</div>
                <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">{{ entry.freescout_url || '' }}</div>
              </td>

              <!-- Status badge -->
              <td>
                <span
                  class="tl-status-badge"
                  :class="entry.status === 'Solved' ? 'tl-status-solved' : 'tl-status-closed'"
                >{{ entry.status }}</span>
              </td>

              <!-- Closed date -->
              <td style="font-size:12px;color:var(--text-secondary);white-space:nowrap;">{{ formatDate(entry.closed_date) }}</td>

              <!-- Replies -->
              <td style="text-align:right;font-weight:700;font-size:13px;color:var(--text-primary);">{{ entry.replies_count }}</td>

              <!-- QA Review status -->
              <td>
                <span v-if="entry.qa_status" class="tl-qa-badge" :class="'tl-qa-' + entry.qa_status">
                  {{ entry.qa_status.charAt(0).toUpperCase() + entry.qa_status.slice(1) }}
                </span>
                <span v-else style="font-size:11px;color:var(--text-tertiary);font-style:italic;">Not reviewed</span>
              </td>

              <!-- Actions — stop row-click propagation -->
              <td style="white-space:nowrap;width:172px;min-width:172px;" @click.stop>
                <button
                  class="tl-action-btn"
                  :class="entry.qa_status === 'sent' ? 'tl-action-qa-done' : 'tl-action-qa'"
                  :disabled="qaRunning.has(entry.id) || entry.qa_status === 'sent'"
                  @click.stop="openQaPopover(entry, $event)"
                  :title="entry.qa_status === 'sent' ? 'QA review completed' : 'Run QA review'"
                >{{ qaRunning.has(entry.id) ? '…' : (entry.qa_status === 'sent' ? '✓ Done' : 'QA') }}</button>
                <button class="tl-action-btn" @click.stop="openEditModal(entry)" style="margin-left:4px;">Edit</button>
                <button class="tl-action-btn tl-action-delete" @click.stop="confirmDelete(entry)" style="margin-left:4px;">Delete</button>
              </td>

            </tr>

          </tbody>
        </table>
      </div>

      <!-- ── Bottom bar ────────────────────────────────────────────────────── -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;font-size:12px;color:var(--text-tertiary);">
        <span>Showing {{ entries.length }} of {{ pagination.total }} archived tickets</span>
        <div v-if="pagination.last_page > 1" style="display:flex;gap:6px;align-items:center;">
          <button class="tl-btn-secondary" :disabled="pagination.page === 1" @click="goToPage(pagination.page - 1)">Previous</button>
          <template v-for="p in visiblePages" :key="p">
            <button
              class="tl-btn-secondary"
              :style="p === pagination.page ? 'background:var(--accent);color:#fff;border-color:var(--accent);' : ''"
              @click="goToPage(p)"
            >{{ p }}</button>
          </template>
          <button class="tl-btn-secondary" :disabled="pagination.page === pagination.last_page" @click="goToPage(pagination.page + 1)">Next</button>
        </div>
        <span v-else>Ready for future FreeScout automation</span>
      </div>

    </template>

    <!-- ══════════════════════════════════════════════════════════════════════
         QA Model Popover (teleported to body to escape overflow constraints)
    ══════════════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div
        v-if="qaPopover.show"
        class="qa-model-popover"
        :style="qaPopover.style"
        @click.stop
      >
        <div class="qap-title">Select model for QA</div>
        <div class="qap-options">
          <label v-for="m in QA_MODELS" :key="m.value" class="qap-option">
            <input type="radio" :value="m.value" v-model="qaPopover.model">
            <span>{{ m.label }}</span>
          </label>
        </div>
        <div class="qap-actions">
          <button class="qap-cancel" @click="closeQaPopover">Cancel</button>
          <button class="qap-run" @click="confirmQaRun">Run QA</button>
        </div>
      </div>
    </Teleport>

    <!-- ══════════════════════════════════════════════════════════════════════
         Add / Edit Ticket Log Modal
    ══════════════════════════════════════════════════════════════════════ -->
    <Transition name="modal-fade">
      <div
        v-if="showModal"
        style="position:fixed;inset:0;background:rgba(10,16,28,0.42);z-index:1000;display:flex;align-items:center;justify-content:center;padding:22px;"
        @click.self="closeModal"
      >
        <div class="tl-modal">

          <!-- Modal header — 54px tall, border-bottom -->
          <div style="height:54px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:12px;padding:0 16px;flex-shrink:0;">
            <div>
              <div style="font-size:15px;font-weight:700;color:var(--text-primary);">{{ editingEntry ? 'Edit FreeScout ticket' : 'Add FreeScout ticket' }}</div>
              <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">Paste the full ticket, then save it to the archive database.</div>
            </div>
            <button @click="closeModal" style="border:none;background:none;cursor:pointer;padding:4px;color:var(--text-tertiary);border-radius:6px;line-height:0;transition:color .15s;">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>

          <!-- Modal body — scrollable -->
          <div style="padding:16px;overflow-y:auto;flex:1;">

            <!-- Inline API error -->
            <div v-if="modal.error" style="padding:10px 14px;border-radius:8px;font-size:12px;background:var(--danger-bg);color:var(--danger-text);border:1px solid rgba(212,43,43,0.20);margin-bottom:12px;">
              {{ modal.error }}
            </div>

            <!-- Row 1 (3-col): FreeScout ID / Week / Closed date -->
            <div class="tl-form-grid">
              <div class="tl-form-group">
                <label class="tl-form-label">FreeScout ID</label>
                <input v-model="modal.form.freescout_id" class="tl-form-input" placeholder="141999" style="font-family:var(--mono);">
              </div>
              <div class="tl-form-group">
                <label class="tl-form-label">Week</label>
                <input v-model="modal.form.week_label" class="tl-form-input" placeholder="W21 2026">
              </div>
              <div class="tl-form-group">
                <label class="tl-form-label">Closed date</label>
                <input v-model="modal.form.closed_date" class="tl-form-input" placeholder="May 27, 2026">
              </div>
            </div>

            <!-- Row 2 (3-col): Customer / Customer email / FreeScout link -->
            <div class="tl-form-grid" style="margin-top:12px;">
              <div class="tl-form-group">
                <label class="tl-form-label">Customer</label>
                <input v-model="modal.form.customer_name" class="tl-form-input" placeholder="Customer name">
              </div>
              <div class="tl-form-group">
                <label class="tl-form-label">Customer email</label>
                <input v-model="modal.form.customer_email" class="tl-form-input" placeholder="customer@example.com">
              </div>
              <div class="tl-form-group">
                <label class="tl-form-label">FreeScout link</label>
                <input v-model="modal.form.freescout_url" class="tl-form-input" placeholder="https://...">
              </div>
            </div>

            <!-- Row 3 (2-col wide): Title | Status+Category+Priority (inner 3-col) -->
            <div class="tl-form-grid-wide" style="margin-top:12px;">

              <div class="tl-form-group">
                <label class="tl-form-label">Ticket title <span style="color:var(--danger);">*</span></label>
                <input
                  v-model="modal.form.title"
                  class="tl-form-input"
                  placeholder="Ticket title"
                  :style="modal.fieldErrors.title ? 'border-color:var(--danger);' : ''"
                >
                <div v-if="modal.fieldErrors.title" style="font-size:11px;color:var(--danger);margin-top:2px;">{{ modal.fieldErrors.title }}</div>
              </div>

              <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
                <div class="tl-form-group">
                  <label class="tl-form-label">Status</label>
                  <select v-model="modal.form.status" class="tl-form-input">
                    <option>Solved</option>
                    <option>Closed</option>
                  </select>
                </div>
                <div class="tl-form-group">
                  <label class="tl-form-label">Category</label>
                  <select v-model="modal.form.category" class="tl-form-input">
                    <option>Bug</option>
                    <option>How-to</option>
                    <option>Config</option>
                    <option>Integration</option>
                    <option>App</option>
                    <option>General</option>
                  </select>
                </div>
                <div class="tl-form-group">
                  <label class="tl-form-label">Priority</label>
                  <select v-model="modal.form.priority" class="tl-form-input">
                    <option>Low</option>
                    <option>Medium</option>
                    <option>High</option>
                    <option>Urgent</option>
                  </select>
                </div>
              </div>

            </div>

            <!-- QA Review status -->
            <div class="tl-form-group" style="margin-top:12px;">
              <label class="tl-form-label" style="display:flex;align-items:center;gap:6px;">
                QA Review status
                <span style="font-size:10px;font-weight:500;padding:2px 6px;border-radius:4px;background:var(--purple-bg);color:var(--purple);border:1px solid var(--purple);">AI-triggered</span>
              </label>
              <select v-model="modal.form.qa_status" class="tl-form-input">
                <option value="">— Not reviewed yet —</option>
                <option value="sent">Sent for QA review</option>
                <option value="open">Open</option>
                <option value="pending">Pending</option>
                <option value="waiting">Waiting</option>
                <option value="closed">Closed</option>
              </select>
              <div style="font-size:11px;color:var(--text-tertiary);margin-top:4px;">Set automatically by the QA Reviewer system prompt when this ticket status is completed. You can also update it manually.</div>
            </div>

            <!-- Row 4 (2-col wide): Tags | Portfolio note -->
            <div class="tl-form-grid-wide" style="margin-top:12px;">
              <div class="tl-form-group">
                <label class="tl-form-label">Tags</label>
                <input v-model="modal.form.tags" class="tl-form-input" placeholder="BuddyBoss, App, Bug">
              </div>
              <div class="tl-form-group">
                <label class="tl-form-label">Portfolio note</label>
                <input v-model="modal.form.portfolio_note" class="tl-form-input" placeholder="Short reference note">
              </div>
            </div>

            <!-- Row 5: Short summary -->
            <div class="tl-form-group" style="margin-top:12px;">
              <label class="tl-form-label">Short summary</label>
              <textarea
                v-model="modal.form.ai_summary"
                class="tl-form-input tl-form-textarea"
                rows="3"
                placeholder="What happened, what you did, and the outcome."
              ></textarea>
            </div>

            <!-- Row 6: Raw paste (10 rows, monospace) -->
            <div class="tl-form-group" style="margin-top:12px;">
              <label class="tl-form-label">Paste full FreeScout ticket / conversation</label>
              <textarea
                v-model="modal.form.raw_paste"
                class="tl-form-input tl-form-textarea tl-form-input-mono"
                rows="10"
                placeholder="Paste the full FreeScout ticket here. Message blocks with customer/support names, dates, or blank line separation will become separate conversation cards."
                @input="parsePasteDebounced"
              ></textarea>
            </div>

            <!-- Row 7: Parse preview + buttons -->
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:12px;">
              <div class="tl-parser-preview" style="flex:1;">{{ parsePreviewText }}</div>
              <div style="display:flex;gap:8px;flex-shrink:0;">
                <button class="tl-btn-secondary" @click="runParsePreview">Parse preview</button>
                <button class="tl-btn-primary" :disabled="modal.saving" @click="saveEntry">
                  {{ modal.saving ? 'Saving…' : (editingEntry ? 'Update ticket' : 'Save ticket') }}
                </button>
              </div>
            </div>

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

// ── QA model list ──────────────────────────────────────────────────────────
const QA_MODELS = [
  { value: 'claude-haiku-4-5-20251001', label: 'Haiku 4.5' },
  { value: 'claude-sonnet-4-6',         label: 'Sonnet 4.6' },
  { value: 'claude-opus-4-6',           label: 'Opus 4.6' },
]

// ── State ──────────────────────────────────────────────────────────────────
const entries      = ref([])
const loading      = ref(true)
const error        = ref(null)
const qaRunning    = ref(new Set())
const showModal    = ref(false)
const editingEntry = ref(null)
const toast        = reactive({ show: false, type: 'success', message: '' })

const qaPopover = reactive({
  show:  false,
  entry: null,
  model: 'claude-haiku-4-5-20251001',
  style: {},
})

const parsePreviewText = ref('Paste a ticket, then click Parse preview to check conversation separation.')

let toastTimer     = null
let searchTimer    = null
let pasteTimer     = null

const pagination = reactive({ page: 1, per_page: 20, total: 0, last_page: 1 })

const metrics = reactive({
  logged_this_week: 0,
  total_references: 0,
  top_category:     '—',
  needs_note:       0,
})

const filters = reactive({
  search:    '',
  period:    'all',
  date_from: '',
  date_to:   '',
  status:    '',
  category:  '',
})

const modal = reactive({
  saving:      false,
  error:       null,
  fieldErrors: {},
  form: {
    freescout_id:   '',
    week_label:     '',
    closed_date:    '',
    customer_name:  '',
    customer_email: '',
    freescout_url:  '',
    title:          '',
    status:         'Solved',
    category:       'General',
    priority:       'Medium',
    qa_status:      '',
    tags:           '',
    portfolio_note: '',
    ai_summary:     '',
    raw_paste:      '',
  },
})

// ── Watchers ───────────────────────────────────────────────────────────────
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { pagination.page = 1; load() }, 300)
})

watch(
  () => [filters.period, filters.date_from, filters.date_to, filters.status, filters.category],
  () => { pagination.page = 1; load() },
)

// ── Computed ───────────────────────────────────────────────────────────────
const hasActiveFilters = computed(() =>
  !!(filters.search || filters.period !== 'all' || filters.date_from || filters.date_to || filters.status || filters.category),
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

function handleDocumentClick(e) {
  if (qaPopover.show && !e.target.closest('.qa-model-popover')) {
    closeQaPopover()
  }
}

onUnmounted(() => {
  clearTimeout(toastTimer)
  clearTimeout(searchTimer)
  clearTimeout(pasteTimer)
  document.removeEventListener('click', handleDocumentClick)
})

// ── Load ───────────────────────────────────────────────────────────────────
async function load() {
  loading.value = true
  error.value   = null

  const params = new URLSearchParams({ page: String(pagination.page) })
  if (filters.search)           params.set('search',    filters.search)
  if (filters.period !== 'all') params.set('period',    filters.period)
  if (filters.date_from)        params.set('date_from', filters.date_from)
  if (filters.date_to)          params.set('date_to',   filters.date_to)
  if (filters.status)           params.set('status',    filters.status)
  if (filters.category)         params.set('category',  filters.category)

  const res = await api.get(`ticket-log?${params}`)
  loading.value = false

  if (res.success) {
    entries.value        = res.data?.data      ?? []
    pagination.total     = res.data?.total     ?? 0
    pagination.page      = res.data?.page      ?? 1
    pagination.per_page  = res.data?.per_page  ?? 20
    pagination.last_page = res.data?.last_page ?? 1
    if (res.data?.metrics) {
      Object.assign(metrics, res.data.metrics)
    }
  } else {
    error.value = res.message || 'Could not load ticket log.'
  }
}

onMounted(() => {
  load()
  document.addEventListener('click', handleDocumentClick)
})

// ── Navigation ─────────────────────────────────────────────────────────────
function goToDetail(entry) { router.push(`/ticket-log/${entry.id}`) }

function goToPage(p) {
  if (p < 1 || p > pagination.last_page) return
  pagination.page = p
  load()
}

// ── QA Popover ─────────────────────────────────────────────────────────────
function openQaPopover(entry, event) {
  if (entry.qa_status === 'sent' || qaRunning.value.has(entry.id)) return
  const rect = event.currentTarget.getBoundingClientRect()
  // Position below the button, right-aligned with it
  qaPopover.style = {
    position: 'fixed',
    top:   `${rect.bottom + 6}px`,
    right: `${window.innerWidth - rect.right}px`,
    zIndex: 9999,
  }
  qaPopover.entry = entry
  qaPopover.model = 'claude-haiku-4-5-20251001'
  qaPopover.show  = true
}

function closeQaPopover() {
  qaPopover.show  = false
  qaPopover.entry = null
}

function confirmQaRun() {
  const entry = qaPopover.entry
  const model = qaPopover.model
  closeQaPopover()
  if (entry) runQaReview(entry, model)
}

// ── QA Review trigger ──────────────────────────────────────────────────────
async function runQaReview(entry, model = 'claude-haiku-4-5-20251001') {
  if (qaRunning.value.has(entry.id)) return
  qaRunning.value = new Set([...qaRunning.value, entry.id])
  try {
    await api.post('/qa-reviews', { ticket_log_id: entry.id, model })
    // Update local qa_status to 'sent' so button flips to "✓ Done" immediately
    const idx = entries.value.findIndex(e => e.id === entry.id)
    if (idx !== -1) {
      entries.value[idx] = { ...entries.value[idx], qa_status: 'sent' }
    }
    showToast('success', 'QA review completed.')
  } catch (e) {
    showToast('error', e.message || 'Could not run QA review. Check API key in Settings.')
  } finally {
    const next = new Set(qaRunning.value)
    next.delete(entry.id)
    qaRunning.value = next
  }
}

// ── Delete ─────────────────────────────────────────────────────────────────
async function confirmDelete(entry) {
  const label = entry.freescout_id ? `#${entry.freescout_id}` : `#${entry.id}`
  if (!window.confirm(`Delete ticket ${label} from the Ticket log? This cannot be undone.`)) return
  const res = await api.del(`ticket-log/${entry.id}`)
  if (res.success) {
    entries.value    = entries.value.filter(e => e.id !== entry.id)
    pagination.total = Math.max(0, pagination.total - 1)
    metrics.total_references = Math.max(0, metrics.total_references - 1)
    showToast('success', `Ticket ${label} deleted.`)
  } else {
    showToast('error', res.message || 'Could not delete ticket log entry.')
  }
}

// ── Filters ────────────────────────────────────────────────────────────────
function clearFilters() {
  Object.assign(filters, { search: '', period: 'all', date_from: '', date_to: '', status: '', category: '' })
}

// ── Export archive (CSV) ───────────────────────────────────────────────────
function exportArchive() {
  if (!entries.value.length) return
  const cols = ['ID','FreeScout ID','Title','Customer','Email','Category','Priority','Status','Week','Closed','Replies','Tags','Portfolio Note']
  const rows = entries.value.map(e => [
    e.id,
    e.freescout_id,
    `"${(e.title || '').replace(/"/g, '""')}"`,
    e.customer_name,
    e.customer_email,
    e.category,
    e.priority,
    e.status,
    e.week_label,
    e.closed_date,
    e.replies_count,
    `"${(e.tags || '').replace(/"/g, '""')}"`,
    `"${(e.portfolio_note || '').replace(/"/g, '""')}"`,
  ])
  const csv  = [cols, ...rows].map(r => r.join(',')).join('\n')
  const blob = new Blob([csv], { type: 'text/csv' })
  const url  = URL.createObjectURL(blob)
  const a    = Object.assign(document.createElement('a'), {
    href:     url,
    download: `ticket-log-${new Date().toISOString().slice(0, 10)}.csv`,
  })
  a.click()
  URL.revokeObjectURL(url)
}

function importCsv() {
  showToast('success', 'CSV import coming soon.')
}

// ── Modal helpers ──────────────────────────────────────────────────────────
function currentWeekLabel() {
  const now    = new Date()
  const oneJan = new Date(now.getFullYear(), 0, 1)
  const week   = Math.ceil(((now - oneJan) / 86400000 + oneJan.getDay() + 1) / 7)
  return `W${week} ${now.getFullYear()}`
}

function currentDateLabel() {
  return new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
}

function resetForm() {
  Object.assign(modal.form, {
    freescout_id:   '',
    week_label:     currentWeekLabel(),
    closed_date:    currentDateLabel(),
    customer_name:  '',
    customer_email: '',
    freescout_url:  '',
    title:          '',
    status:         'Solved',
    category:       'General',
    priority:       'Medium',
    qa_status:      '',
    tags:           '',
    portfolio_note: '',
    ai_summary:     '',
    raw_paste:      '',
  })
  modal.error       = null
  modal.fieldErrors = {}
  modal.saving      = false
  parsePreviewText.value = 'Paste a ticket, then click Parse preview to check conversation separation.'
}

function openAddModal() {
  editingEntry.value = null
  resetForm()
  showModal.value = true
}

function openEditModal(entry) {
  editingEntry.value = entry
  Object.assign(modal.form, {
    freescout_id:   entry.freescout_id   ?? '',
    week_label:     entry.week_label     ?? '',
    closed_date:    entry.closed_date    ? formatDate(entry.closed_date) : '',
    customer_name:  entry.customer_name  ?? '',
    customer_email: entry.customer_email ?? '',
    freescout_url:  entry.freescout_url  ?? '',
    title:          entry.title          ?? '',
    status:         entry.status         ?? 'Solved',
    category:       entry.category       ?? 'General',
    priority:       entry.priority       ?? 'Medium',
    qa_status:      entry.qa_status      ?? '',
    tags:           entry.tags           ?? '',
    portfolio_note: entry.portfolio_note ?? '',
    ai_summary:     entry.ai_summary     ?? '',
    raw_paste:      '',
  })
  modal.error       = null
  modal.fieldErrors = {}
  modal.saving      = false
  parsePreviewText.value = 'Paste new conversation text to replace existing messages, or leave blank to keep them.'
  showModal.value = true
}

function closeModal() {
  showModal.value    = false
  editingEntry.value = null
}

async function saveEntry() {
  modal.fieldErrors = {}
  modal.error       = null

  if (!modal.form.title.trim()) {
    modal.fieldErrors.title = 'Ticket title is required.'
    return
  }

  modal.saving = true

  const body = {
    freescout_id:   modal.form.freescout_id.trim(),
    freescout_url:  modal.form.freescout_url.trim(),
    title:          modal.form.title.trim(),
    customer_name:  modal.form.customer_name.trim(),
    customer_email: modal.form.customer_email.trim(),
    category:       modal.form.category,
    priority:       modal.form.priority,
    status:         modal.form.status,
    week_label:     modal.form.week_label.trim(),
    closed_date:    modal.form.closed_date.trim(),
    portfolio_note: modal.form.portfolio_note.trim(),
    ai_summary:     modal.form.ai_summary.trim(),
    tags:           modal.form.tags.trim(),
    qa_status:      modal.form.qa_status,
    raw_paste:      modal.form.raw_paste.trim(),
  }

  const res = editingEntry.value
    ? await api.put(`ticket-log/${editingEntry.value.id}`, body)
    : await api.post('ticket-log', body)

  modal.saving = false

  if (res.success) {
    if (editingEntry.value) {
      const idx = entries.value.findIndex(e => e.id === editingEntry.value.id)
      if (idx !== -1) entries.value[idx] = res.data
      showToast('success', 'Ticket log entry updated.')
    } else {
      entries.value.unshift(res.data)
      pagination.total         += 1
      metrics.total_references += 1
      showToast('success', 'Ticket log entry added.')
    }
    showModal.value    = false
    editingEntry.value = null
    load()
  } else if (res.data?.errors || res.errors) {
    const errs = res.data?.errors || res.errors || {}
    modal.fieldErrors = Object.fromEntries(
      Object.entries(errs).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]),
    )
  } else {
    modal.error = res.message || 'Could not save ticket log entry.'
  }
}

// ── Raw paste parser (client-side preview) ─────────────────────────────────
// Port of the prototype's parseTicketLogPaste() for instant UX without API call.

function looksLikeDate(line) {
  return /(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2},?\s+\d{4}|\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{2,4}|\d{1,3}\s+(?:min|mins|minute|minutes|hour|hours|hr|hrs|day|days|week|weeks)\s+ago|(?:today|yesterday)\s+at\s+\d{1,2}:\d{2}|\d{1,2}:\d{2}\s*(?:AM|PM)|(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun),?\s+\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)/i.test(line)
}

// Exclude AI Bot blocks (sender starts with "AI Bot") and FreeScout feedback reminder blocks.
function isBotBlock(block) {
  const lines = block.trimStart().split('\n').map(l => l.trim()).filter(Boolean)
  const sender = lines[0] || ''
  // Sender starts with "AI Bot" (FreeScout appends timestamp: "AI Bot 23 hours ago")
  if (/^AI\s+Bot\b/i.test(sender)) return true
  // Content-based: feedback reminder blocks (sender may be info@... or emoji title)
  if (/Generated\s+by\s+FreeScout\s+AI\s+Agent|feedback\s+reminder|Rate\s+AI\s+Analysis/i.test(block)) return true
  return false
}

// Returns true if a blank-line-separated block starts with a FreeScout sender header.
function hasMessageHeader(block) {
  const lines = block.split('\n').map(l => l.trim()).filter(Boolean)
  if (!lines.length) return false
  // AI Bot lines always start their own block — even single-line blocks.
  if (/^AI\s+Bot\b/i.test(lines[0])) return true
  if (lines.length < 2) return false
  // Check up to 5 lines — FreeScout headers follow Name / From: / To: / Timestamp,
  // so 3 lines is not enough to catch the date on line 4.
  const first5 = lines.slice(0, 5)
  let hasRole = false, hasDate = false, hasName = false
  first5.forEach((line, i) => {
    if (/^(customer|support|agent|you|me|pending)$/i.test(line)) hasRole = true
    if (looksLikeDate(line)) hasDate = true
    if (i === 0 && line.length <= 50 && /^[A-Za-z][\w\s.'-]{0,49}$/.test(line) && !/[.!?,;:]$/.test(line.trim())) hasName = true
  })
  return hasName && (hasRole || hasDate)
}

function parseRawPaste(raw, fallbackCustomer) {
  raw = (raw || '').replace(/\r/g, '').trim()
  if (!raw) return []

  // Step 1: Split by blank lines
  let roughBlocks = raw.split(/\n\s*\n+/).map(b => b.trim()).filter(Boolean)
  if (!roughBlocks.length) roughBlocks = [raw]

  // Step 2: Inline split — FreeScout sometimes appends AI Bot notes directly after
  // an agent reply with no blank line. Split each rough block at any "AI Bot" line
  // that is not the very first line of that block.
  const expanded = []
  for (const block of roughBlocks) {
    const bLines = block.split('\n')
    let current = []
    for (const bLine of bLines) {
      const t = bLine.trim()
      if (current.length > 0 && /^AI\s+Bot\b/i.test(t)) {
        const sub = current.join('\n').trim()
        if (sub) expanded.push(sub)
        current = []
      }
      current.push(bLine)
    }
    if (current.length) {
      const sub = current.join('\n').trim()
      if (sub) expanded.push(sub)
    }
  }
  roughBlocks = expanded.filter(Boolean)

  // Step 3: Merge blocks without a message header into the previous block
  // (handles multi-paragraph replies where blank lines are paragraph breaks)
  let blocks
  if (roughBlocks.length > 1) {
    blocks = []
    for (const block of roughBlocks) {
      if (blocks.length > 0 && !hasMessageHeader(block)) {
        blocks[blocks.length - 1] += '\n\n' + block
      } else {
        blocks.push(block)
      }
    }
  } else {
    const alt = raw
      .split(/\n(?=(?:Customer|Support|Agent|You|Me|Rezwan|Pending|[A-Z][A-Za-z .'-]{1,45})\s*(?:-|–|\|)|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2})/u)
      .map(b => b.trim()).filter(Boolean)
    blocks = alt.length > 1 ? alt : roughBlocks
  }

  return blocks.map((block, idx) => {
    const lines = block.split('\n').map(l => l.trim()).filter(Boolean)
    if (!lines.length) return null

    let dateIndex = -1, roleIndex = -1
    lines.forEach((line, i) => {
      if (dateIndex === -1 && looksLikeDate(line)) dateIndex = i
      if (roleIndex === -1 && /^(customer|support|agent|you|me|pending)$/i.test(line)) roleIndex = i
    })

    const roleLine = roleIndex >= 0 ? lines[roleIndex] : ''
    const isAgent  = /\b(support|agent|you|me|rezwan|pending)\b/i.test(roleLine + ' ' + (lines[0] || ''))
    const role     = isAgent ? 'Support' : 'Customer'

    const fromLine = lines.find((line, i) =>
      i !== dateIndex && i !== roleIndex &&
      !looksLikeDate(line) &&
      !/^(from|to|cc|bcc|status|assigned|mailbox|created|closed|solved|reply)$/i.test(line) &&
      !/^https?:/i.test(line),
    ) || (isAgent ? 'Rezwan' : fallbackCustomer || 'Customer')

    let from = fromLine.replace(/\s*<[^>]+>/g, '').replace(/\s*[-–|].*$/u, '').trim()
    if (!from) from = isAgent ? 'Rezwan' : fallbackCustomer || 'Customer'

    // FreeScout shows the logged-in agent's messages as "you", "me", or "Pending"
    if (/^(you|me|pending)$/i.test(from)) { from = 'Rezwan' }

    const time = dateIndex >= 0 ? lines[dateIndex] : `Conversation ${idx + 1}`

    return { from, role, time }
  }).filter(Boolean)
}

function autofillFromPaste() {
  const raw = modal.form.raw_paste
  if (!raw) return
  const lines = raw.split('\n').map(l => l.trim()).filter(Boolean)

  if (!modal.form.freescout_id) {
    const m = raw.match(/#?(\d{5,})/)
    if (m) modal.form.freescout_id = m[1]
  }
  if (!modal.form.freescout_url) {
    const m = raw.match(/https?:\/\/\S+/i)
    if (m) modal.form.freescout_url = m[0].replace(/[),.]+$/, '')
  }
  if (!modal.form.customer_email) {
    const m = raw.match(/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i)
    if (m) modal.form.customer_email = m[0]
  }
  if (!modal.form.title) {
    const titleLine = lines.find(line =>
      !/^#?\d{5,}$/.test(line) &&
      !/^(customer|support|status|assigned|mailbox|created|closed|solved|https?:)/i.test(line) &&
      !/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i.test(line) &&
      !looksLikeDate(line),
    )
    if (titleLine) modal.form.title = titleLine
  }
}

function runParsePreview() {
  autofillFromPaste()
  const messages = parseRawPaste(modal.form.raw_paste, modal.form.customer_name)
  if (!messages.length) {
    parsePreviewText.value = 'No conversation found yet.'
    return
  }
  parsePreviewText.value =
    `${messages.length} conversation card${messages.length === 1 ? '' : 's'} detected.\n` +
    messages.slice(0, 4).map((m, i) => `${i + 1}. ${m.from} · ${m.role} · ${m.time}`).join('\n')
}

function parsePasteDebounced() {
  clearTimeout(pasteTimer)
  pasteTimer = setTimeout(() => autofillFromPaste(), 600)
}

// ── Format helpers ─────────────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return '—'
  try {
    return new Date(d + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
  } catch {
    return d
  }
}
</script>

<style scoped>
/* ── Metric row grid (prototype .metrics-row) ────────────────────────── */
.metrics-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 12px;
  align-items: stretch;
}

/* ── Metric card box (prototype .metric-card) ────────────────────────── */
.metric-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: 12px;
  padding: 16px 18px;
  box-shadow: 0 1px 3px rgba(26,16,8,0.06);
  min-width: 0;
}

/* ── Metric card typography (matches prototype exactly) ──────────────── */
.tl-metric-label  { font-size: 13px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 500; }
.tl-metric-value  { font-size: 30px; font-weight: 800; letter-spacing: -1px; color: var(--text-primary); }
.tl-metric-target { font-size: 11px; color: var(--text-tertiary); margin-top: 4px; }

/* ── Filter bar inputs ────────────────────────────────────────────────── */
.tl-filter-input {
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
.tl-filter-input:focus  { border-color: var(--accent); }

.tl-filter-select {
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
.tl-filter-select:focus { border-color: var(--accent); }

.tl-filter-date {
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
.tl-filter-date:focus { border-color: var(--accent); }

/* ── Table card wrapper ───────────────────────────────────────────────── */
.tl-table-wrap {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  overflow-x: auto;
  padding: 0;
}

/* ── Data table ── matches .data-table from prototype exactly ────────── */
.tl-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 14px;
}
.tl-table thead th {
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
.tl-table thead th:first-child { border-radius: 8px 0 0 0; }
.tl-table thead th:last-child  { border-radius: 0 8px 0 0; }
.tl-table tbody td {
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}
.tl-table tbody tr.tl-row { cursor: pointer; transition: background 0.12s; }
.tl-table tbody tr.tl-row:hover { background: var(--accent-bg); }
.tl-table tbody tr.no-hover { cursor: default; }
.tl-table tbody tr.no-hover:hover { background: transparent; }
.tl-table tbody tr:last-child td { border-bottom: none; }

/* ── Status badges ────────────────────────────────────────────────────── */
.tl-status-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 20px;
}
.tl-status-solved { background: var(--success-bg); color: var(--success-text); }
.tl-status-closed { background: var(--bg-tertiary); color: var(--text-secondary); }

/* ── QA Review status badge (prototype tlQaStatusBadge) ─────────────── */
.tl-qa-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 4px;
}
.tl-qa-sent    { background: var(--purple-bg);  color: var(--purple-text); }
.tl-qa-open    { background: var(--accent-bg);  color: var(--accent); }
.tl-qa-pending { background: var(--warning-bg); color: var(--warning-text); }
.tl-qa-waiting { background: var(--bg-tertiary); color: var(--text-secondary); }
.tl-qa-closed  { background: var(--success-bg); color: var(--success-text); }

/* ── Action buttons ── matches .tl-action-btn from prototype ─────────── */
.tl-action-btn {
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--bg-primary);
  color: var(--text-secondary);
  cursor: pointer;
  font-family: var(--font);
  font-size: 11px;
  font-weight: 600;
  padding: 5px 8px;
  transition: border-color 0.12s, color 0.12s;
}
.tl-action-btn:hover      { border-color: var(--accent); color: var(--accent); }
.tl-action-delete         { color: var(--danger); }
.tl-action-delete:hover   { border-color: var(--danger); color: var(--danger); }
.tl-action-qa             { color: var(--purple); border-color: var(--purple); font-weight: 600; }
.tl-action-qa:hover:not(:disabled) { background: var(--purple-bg); }
.tl-action-qa:disabled    { opacity: 0.5; cursor: not-allowed; }
.tl-action-qa-done        { color: var(--success-text); border-color: var(--success); background: var(--success-bg); font-weight: 600; cursor: default; font-size: 11px; }
.tl-action-qa-done:hover  { border-color: var(--success); color: var(--success-text); background: var(--success-bg); }

/* ── Buttons ──────────────────────────────────────────────────────────── */
.tl-btn-primary {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 10px;
  font-size: 11px;
  font-weight: 600;
  border-radius: 7px;
  border: none;
  cursor: pointer;
  font-family: var(--font);
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  box-shadow: 0 1px 4px rgba(224,123,57,0.30);
  transition: all 0.12s;
  letter-spacing: 0.1px;
}
.tl-btn-primary:hover    { background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%); box-shadow: 0 2px 8px rgba(224,123,57,0.40); }
.tl-btn-primary:disabled { opacity: 0.65; cursor: not-allowed; }

.tl-btn-secondary {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 10px;
  font-size: 11px;
  font-weight: 500;
  border-radius: 7px;
  border: 1px solid var(--border);
  cursor: pointer;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  transition: all 0.12s;
}
.tl-btn-secondary:hover    { background: var(--bg-secondary); }
.tl-btn-secondary:disabled { opacity: 0.5; cursor: not-allowed; }

/* ── Modal ── matches .tl-modal from prototype ────────────────────────── */
.tl-modal {
  width: min(980px, 96vw);
  max-height: 92vh;
  background: var(--bg-primary);
  border-radius: var(--radius-lg);
  box-shadow: 0 18px 60px rgba(13,27,62,0.22);
  border: 1px solid var(--border-light);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

/* ── Modal form layout ────────────────────────────────────────────────── */
.tl-form-grid      { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.tl-form-grid-wide { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.tl-form-group     { display: flex; flex-direction: column; gap: 6px; }
.tl-form-label     { font-size: 12px; font-weight: 500; color: var(--text-primary); }

.tl-form-input {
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
.tl-form-input:focus      { border-color: var(--accent); }
.tl-form-textarea         { min-height: 80px; resize: vertical; line-height: 1.6; }
.tl-form-input-mono       { font-family: var(--mono); font-size: 12px; }

/* ── Parse preview ── matches .tl-parser-preview from prototype ───────── */
.tl-parser-preview {
  border: 1px solid var(--border-light);
  border-radius: var(--radius);
  background: var(--bg-secondary);
  padding: 10px;
  font-size: 12px;
  color: var(--text-secondary);
  line-height: 1.55;
  white-space: pre-line;
  min-height: 54px;
}

/* ── Transitions ──────────────────────────────────────────────────────── */
.banner-fade-enter-active, .banner-fade-leave-active { transition: opacity 0.2s ease; }
.banner-fade-enter-from,   .banner-fade-leave-to     { opacity: 0; }
.modal-fade-enter-active,  .modal-fade-leave-active  { transition: opacity 0.15s ease; }
.modal-fade-enter-from,    .modal-fade-leave-to      { opacity: 0; }

/* ── QA Model Popover (teleported to body) ───────────────────────────── */
</style>

<style>
.qa-model-popover {
  background: var(--bg-primary);
  border: 1px solid var(--border);
  border-radius: 10px;
  box-shadow: 0 8px 28px rgba(13,27,62,0.18);
  padding: 13px 15px;
  min-width: 190px;
}

.qap-title {
  font-size: 10px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: 0.6px;
  margin-bottom: 10px;
}

.qap-options {
  display: flex;
  flex-direction: column;
  gap: 7px;
  margin-bottom: 13px;
}

.qap-option {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--text-primary);
  cursor: pointer;
  font-family: var(--font);
}

.qap-option input[type="radio"] {
  accent-color: var(--accent);
  width: 14px;
  height: 14px;
  cursor: pointer;
  flex-shrink: 0;
}

.qap-actions {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: flex-end;
  border-top: 1px solid var(--border-light);
  padding-top: 10px;
}

.qap-cancel {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  background: none;
  border: none;
  cursor: pointer;
  font-family: var(--font);
  padding: 4px 6px;
  border-radius: 5px;
  transition: color 0.12s;
}

.qap-cancel:hover { color: var(--text-primary); }

.qap-run {
  font-size: 11px;
  font-weight: 700;
  color: #fff;
  background: var(--accent);
  border: none;
  cursor: pointer;
  font-family: var(--font);
  padding: 5px 14px;
  border-radius: 6px;
  transition: background 0.12s;
  letter-spacing: 0.1px;
}

.qap-run:hover { background: var(--accent-hover); }
</style>
