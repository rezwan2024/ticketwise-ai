<template>
  <div class="st-root">

    <!-- ── Toast ──────────────────────────────────────────────────── -->
    <Transition name="st-toast-fade">
      <div
        v-if="toast.show"
        :class="['st-toast', toast.type === 'error' ? 'st-toast-error' : 'st-toast-success']"
      >{{ toast.message }}</div>
    </Transition>

    <!-- ── 4 Stat cards ────────────────────────────────────────────── -->
    <div class="st-metric-grid">

      <!-- Added for Study -->
      <div class="st-metric-card st-metric-neutral">
        <div class="st-metric-icon-row">
          <div class="st-metric-icon" style="background:var(--accent-light);">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2">
              <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/>
              <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>
            </svg>
          </div>
          <span class="st-metric-label">Added for Study</span>
        </div>
        <div class="st-metric-value" style="color:var(--text-primary);">{{ metrics.total }}</div>
        <div class="st-metric-sub">tickets in queue</div>
      </div>

      <!-- Studied -->
      <div class="st-metric-card st-metric-on-track">
        <div class="st-metric-icon-row">
          <div class="st-metric-icon" style="background:var(--success-bg);">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2">
              <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
              <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
          </div>
          <span class="st-metric-label">Studied</span>
        </div>
        <div class="st-metric-value" style="color:var(--success);">{{ metrics.studied }}</div>
        <div class="st-metric-sub">tickets completed</div>
      </div>

      <!-- In Progress -->
      <div class="st-metric-card st-metric-neutral">
        <div class="st-metric-icon-row">
          <div class="st-metric-icon" style="background:var(--warning-bg);">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--warning)" stroke-width="2">
              <circle cx="12" cy="12" r="10"/>
              <polyline points="12 6 12 12 16 14"/>
            </svg>
          </div>
          <span class="st-metric-label">In Progress</span>
        </div>
        <div class="st-metric-value" style="color:var(--warning-text);">{{ metrics.in_progress }}</div>
        <div class="st-metric-sub">currently studying</div>
      </div>

      <!-- Study Rate -->
      <div class="st-metric-card st-metric-neutral">
        <div class="st-metric-icon-row">
          <div class="st-metric-icon" style="background:var(--purple-bg);">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--purple)" stroke-width="2">
              <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
            </svg>
          </div>
          <span class="st-metric-label">Study Rate</span>
        </div>
        <div class="st-metric-value" style="color:var(--purple);">{{ metrics.study_rate }}%</div>
        <div class="st-metric-sub">completion this week</div>
      </div>

    </div>

    <!-- ── Filter bar ──────────────────────────────────────────────── -->
    <div class="st-filter-bar">

      <!-- Search -->
      <div class="st-search-wrap">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2" class="st-search-icon">
          <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
        </svg>
        <input
          v-model="searchInput"
          @input="debouncedSearch"
          type="text"
          placeholder="Search by title or ticket ID..."
          class="st-search-input"
          @focus="e => e.target.style.borderColor = 'var(--accent)'"
          @blur="e => e.target.style.borderColor = 'var(--border)'"
        />
      </div>

      <!-- Date range -->
      <div class="st-date-wrap">
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2">
          <rect x="3" y="4" width="18" height="18" rx="2"/>
          <line x1="16" y1="2" x2="16" y2="6"/>
          <line x1="8" y1="2" x2="8" y2="6"/>
          <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <input type="date" v-model="dateFrom" @change="load" class="st-date-input" />
        <span class="st-date-sep">–</span>
        <input type="date" v-model="dateTo" @change="load" class="st-date-input" />
      </div>

      <!-- Category filter -->
      <select v-model="filterCategory" @change="load" class="st-filter-select">
        <option value="">All categories</option>
        <option>Bug</option>
        <option>How-to</option>
        <option>Config</option>
        <option>Integration</option>
        <option>App</option>
        <option>General</option>
      </select>

      <!-- Status filter -->
      <select v-model="filterStatus" @change="load" class="st-filter-select">
        <option value="">All statuses</option>
        <option>Not studied</option>
        <option>In progress</option>
        <option>Studied</option>
      </select>

      <!-- Add button -->
      <div style="margin-left:auto;">
        <button class="st-btn st-btn-primary st-btn-sm" @click="openAddModal">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
          </svg>
          Add to Study
        </button>
      </div>
    </div>

    <!-- ── Study Queue table card ──────────────────────────────────── -->
    <div class="st-table-card">

      <!-- Card header -->
      <div class="st-table-card-header">
        <span class="st-table-card-title">Study Queue</span>
        <span class="st-table-count">{{ total }} ticket{{ total !== 1 ? 's' : '' }}</span>
      </div>

      <!-- Skeleton -->
      <div v-if="loading" class="st-skeleton"></div>

      <!-- Error -->
      <div v-else-if="error" class="st-error-state">
        <div class="st-error-text">{{ error }}</div>
        <button class="st-btn st-btn-secondary st-btn-sm" @click="load">Retry</button>
      </div>

      <!-- Table -->
      <div v-else style="overflow-x:auto;">
        <table class="st-data-table">
          <thead>
            <tr>
              <th style="width:90px;">Ticket ID</th>
              <th>Title / Study goal</th>
              <th style="width:100px;">FreeScout URL</th>
              <th style="width:90px;">Category</th>
              <th style="width:75px;">Priority</th>
              <th style="width:90px;">Added</th>
              <th style="width:105px;">Status</th>
              <th style="width:88px;text-align:center;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <!-- Empty state -->
            <tr v-if="tickets.length === 0">
              <td colspan="8" class="st-empty-cell">
                No study tickets yet. Add your first ticket to begin.
              </td>
            </tr>

            <!-- Rows -->
            <tr
              v-for="st in tickets"
              :key="st.id"
              class="st-table-row"
              @click="goToDetail(st.id)"
            >
              <!-- Ticket ID — clickable link when freescout_url is set -->
              <td class="st-ticket-id-cell" @click.stop>
                <a
                  v-if="st.freescout_url && st.freescout_id"
                  :href="st.freescout_url"
                  target="_blank"
                  rel="noopener"
                  class="st-ticket-id-link"
                >#{{ st.freescout_id }}</a>
                <span v-else-if="st.freescout_id" class="st-ticket-id-plain">#{{ st.freescout_id }}</span>
                <span v-else class="st-cell-muted">—</span>
              </td>

              <!-- Title / Study goal -->
              <td>
                <strong class="st-title">{{ st.title }}</strong>
                <span v-if="st.why_study" class="st-goal">{{ st.why_study }}</span>
              </td>

              <!-- FreeScout URL -->
              <td @click.stop>
                <a
                  v-if="st.freescout_url"
                  :href="st.freescout_url"
                  target="_blank"
                  rel="noopener"
                  class="st-fs-link"
                >View ↗</a>
                <span v-else class="st-cell-muted">—</span>
              </td>

              <!-- Category -->
              <td>
                <span v-if="st.category" class="st-badge" :style="categoryStyle(st.category)">{{ st.category }}</span>
                <span v-else class="st-cell-muted">—</span>
              </td>

              <!-- Priority -->
              <td>
                <span v-if="st.priority" :class="['st-badge', priorityClass(st.priority)]">{{ st.priority }}</span>
                <span v-else class="st-cell-muted">—</span>
              </td>

              <!-- Added -->
              <td class="st-added-cell">{{ st.added_label || '—' }}</td>

              <!-- Status -->
              <td>
                <span :class="['st-badge', statusClass(st.study_status)]">
                  {{ st.study_status === 'Studied' ? 'Studied ✓' : st.study_status }}
                </span>
              </td>

              <!-- Actions — stops row-click propagation -->
              <td class="st-actions-cell" @click.stop>
                <button
                  class="st-action-btn"
                  title="Edit"
                  @mouseenter="e => e.currentTarget.style.color = 'var(--accent)'"
                  @mouseleave="e => e.currentTarget.style.color = 'var(--text-tertiary)'"
                  @click="openEditModal(st)"
                >
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                  </svg>
                </button>
                <button
                  class="st-action-btn"
                  title="Delete"
                  @mouseenter="e => e.currentTarget.style.color = 'var(--danger)'"
                  @mouseleave="e => e.currentTarget.style.color = 'var(--text-tertiary)'"
                  @click="deleteTicket(st)"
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
      <div v-if="lastPage > 1" class="st-pagination">
        <button :disabled="page === 1" @click="goPage(page - 1)" class="st-page-btn">Previous</button>
        <span class="st-page-info">Page {{ page }} of {{ lastPage }}</span>
        <button :disabled="page === lastPage" @click="goPage(page + 1)" class="st-page-btn">Next</button>
      </div>

    </div>

    <!-- ══════════════════════════════════════════════════════════════
         ADD TO STUDY MODAL
    ══════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div
        v-if="showModal"
        class="st-modal-overlay"
        @click.self="closeModal"
      >
        <div class="st-modal-box">

          <!-- Header -->
          <div class="st-modal-header">
            <div>
              <div class="st-modal-title">Add Ticket to Study</div>
              <div class="st-modal-sub">Add a FreeScout ticket to your study queue for AI-assisted review</div>
            </div>
            <button type="button" class="st-modal-close" @click="closeModal">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
              </svg>
            </button>
          </div>

          <!-- Error banner -->
          <div v-if="modalError" class="st-modal-error">{{ modalError }}</div>

          <!-- Body -->
          <div class="st-modal-body">

            <!-- FreeScout Ticket ID + URL (2-col) -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="st-form-group">
                <label class="st-form-label">FreeScout Ticket ID</label>
                <input
                  v-model="form.freescout_id"
                  type="text"
                  placeholder="e.g. 142500"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
              <div class="st-form-group">
                <label class="st-form-label">FreeScout URL</label>
                <input
                  v-model="form.freescout_url"
                  type="url"
                  placeholder="https://support…"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
            </div>

            <!-- Title (required) -->
            <div class="st-form-group">
              <label class="st-form-label">
                Ticket title <span style="color:var(--danger);">*</span>
              </label>
              <input
                v-model="form.title"
                type="text"
                placeholder="e.g. iOS release builds failing"
                class="st-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Study Goal -->
            <div class="st-form-group">
              <label class="st-form-label">Study Goal</label>
              <input
                v-model="form.why_study"
                type="text"
                placeholder="What do you want to learn from this ticket?"
                class="st-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
              <div class="st-form-hint">e.g. "Why did this take 8 replies — what was the escalation decision point?"</div>
            </div>

            <!-- Category + Priority (2-col) -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="st-form-group">
                <label class="st-form-label">Category</label>
                <select v-model="form.category" class="st-form-input">
                  <option value="">— Select —</option>
                  <option>Bug</option>
                  <option>How-to</option>
                  <option>Config</option>
                  <option>Integration</option>
                  <option>App</option>
                  <option>General</option>
                </select>
              </div>
              <div class="st-form-group">
                <label class="st-form-label">Priority</label>
                <select v-model="form.priority" class="st-form-input">
                  <option value="">— Select —</option>
                  <option>P1</option>
                  <option>P2</option>
                  <option>P3</option>
                  <option>P4</option>
                </select>
              </div>
            </div>

          </div><!-- end body -->

          <!-- Footer -->
          <div class="st-modal-footer">
            <button type="button" class="st-btn st-btn-secondary st-btn-sm" @click="closeModal">Cancel</button>
            <button class="st-btn st-btn-primary st-btn-sm" :disabled="saving" @click="submitModal">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
              </svg>
              {{ saving ? 'Saving…' : 'Add to Study Queue' }}
            </button>
          </div>

        </div>
      </div>
    </Teleport>

    <!-- ══════════════════════════════════════════════════════════════
         EDIT STUDY TICKET MODAL
    ══════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div
        v-if="showEditModal"
        class="st-modal-overlay"
        @click.self="closeEditModal"
      >
        <div class="st-modal-box">

          <!-- Header -->
          <div class="st-modal-header">
            <div>
              <div class="st-modal-title">Edit Study Ticket</div>
              <div class="st-modal-sub">Update details for this study ticket</div>
            </div>
            <button type="button" class="st-modal-close" @click="closeEditModal">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
              </svg>
            </button>
          </div>

          <!-- Error banner -->
          <div v-if="editModalError" class="st-modal-error">{{ editModalError }}</div>

          <!-- Body -->
          <div class="st-modal-body">

            <!-- Title (required) -->
            <div class="st-form-group">
              <label class="st-form-label">
                Ticket title <span style="color:var(--danger);">*</span>
              </label>
              <input
                v-model="editForm.title"
                type="text"
                placeholder="e.g. iOS release builds failing"
                class="st-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- FreeScout Ticket ID + URL (2-col) -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="st-form-group">
                <label class="st-form-label">FreeScout Ticket ID</label>
                <input
                  v-model="editForm.freescout_id"
                  type="text"
                  placeholder="e.g. 142500"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
              <div class="st-form-group">
                <label class="st-form-label">FreeScout URL</label>
                <input
                  v-model="editForm.freescout_url"
                  type="url"
                  placeholder="https://support…"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
            </div>

            <!-- Study Goal -->
            <div class="st-form-group">
              <label class="st-form-label">Study Goal</label>
              <input
                v-model="editForm.why_study"
                type="text"
                placeholder="What do you want to learn from this ticket?"
                class="st-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Key Lesson -->
            <div class="st-form-group">
              <label class="st-form-label">Key Lesson</label>
              <input
                v-model="editForm.key_lesson"
                type="text"
                placeholder="What was the main takeaway?"
                class="st-form-input"
                @focus="e => e.target.style.borderColor = 'var(--accent)'"
                @blur="e => e.target.style.borderColor = 'var(--border)'"
              />
            </div>

            <!-- Category + Priority (2-col) -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="st-form-group">
                <label class="st-form-label">Category</label>
                <select v-model="editForm.category" class="st-form-input">
                  <option value="">— Select —</option>
                  <option>Bug</option>
                  <option>How-to</option>
                  <option>Config</option>
                  <option>Integration</option>
                  <option>App</option>
                  <option>General</option>
                </select>
              </div>
              <div class="st-form-group">
                <label class="st-form-label">Priority</label>
                <select v-model="editForm.priority" class="st-form-input">
                  <option value="">— Select —</option>
                  <option>P1</option>
                  <option>P2</option>
                  <option>P3</option>
                  <option>P4</option>
                </select>
              </div>
            </div>

            <!-- Status + QA Score (2-col) -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="st-form-group">
                <label class="st-form-label">Status</label>
                <select v-model="editForm.study_status" class="st-form-input">
                  <option>Not studied</option>
                  <option>In progress</option>
                  <option>Studied</option>
                </select>
              </div>
              <div class="st-form-group">
                <label class="st-form-label">QA Score (0–100)</label>
                <input
                  v-model.number="editForm.qa_score"
                  type="number"
                  min="0" max="100"
                  placeholder="e.g. 74"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
            </div>

            <!-- Replies + Tags (2-col) -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="st-form-group">
                <label class="st-form-label">Replies count</label>
                <input
                  v-model.number="editForm.replies_count"
                  type="number"
                  min="0"
                  placeholder="e.g. 4"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
              <div class="st-form-group">
                <label class="st-form-label">Tags</label>
                <input
                  v-model="editForm.tags"
                  type="text"
                  placeholder="ios, signing, xcode"
                  class="st-form-input"
                  @focus="e => e.target.style.borderColor = 'var(--accent)'"
                  @blur="e => e.target.style.borderColor = 'var(--border)'"
                />
              </div>
            </div>

          </div><!-- end body -->

          <!-- Footer -->
          <div class="st-modal-footer">
            <button type="button" class="st-btn st-btn-secondary st-btn-sm" @click="closeEditModal">Cancel</button>
            <button class="st-btn st-btn-primary st-btn-sm" :disabled="editSaving" @click="submitEditModal">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="20 6 9 17 4 12"/>
              </svg>
              {{ editSaving ? 'Saving…' : 'Save changes' }}
            </button>
          </div>

        </div>
      </div>
    </Teleport>

  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useApi } from '@/composables/useApi.js'

const router = useRouter()
const api    = useApi()

// ── State — list ─────────────────────────────────────────────────────────────
const tickets  = ref([])
const loading  = ref(false)
const error    = ref('')
const total    = ref(0)
const page     = ref(1)
const lastPage = ref(1)
const metrics  = reactive({ total: 0, studied: 0, in_progress: 0, study_rate: 0 })

// ── Filters ───────────────────────────────────────────────────────────────────
const searchInput    = ref('')
const filterCategory = ref('')
const filterStatus   = ref('')
const dateFrom       = ref('')
const dateTo         = ref('')

// ── Add modal ─────────────────────────────────────────────────────────────────
const showModal  = ref(false)
const saving     = ref(false)
const modalError = ref('')

const form = reactive({
  freescout_id:  '',
  freescout_url: '',
  title:         '',
  why_study:     '',
  category:      '',
  priority:      '',
})

// ── Edit modal ────────────────────────────────────────────────────────────────
const showEditModal  = ref(false)
const editSaving     = ref(false)
const editModalError = ref('')
const editingTicket  = ref(null)

const editForm = reactive({
  freescout_id:  '',
  freescout_url: '',
  title:         '',
  why_study:     '',
  key_lesson:    '',
  category:      '',
  priority:      '',
  study_status:  'Not studied',
  qa_score:      '',
  replies_count: '',
  tags:          '',
})

// ── Toast ─────────────────────────────────────────────────────────────────────
const toast     = reactive({ show: false, type: 'success', message: '' })
let toastTimer  = null
let searchTimer = null

// ── Lifecycle ─────────────────────────────────────────────────────────────────
onMounted(() => load())

// ── Data load ─────────────────────────────────────────────────────────────────
async function load() {
  loading.value = true
  error.value   = ''
  try {
    const params = new URLSearchParams()
    if (searchInput.value)    params.set('search',       searchInput.value)
    if (filterCategory.value) params.set('category',     filterCategory.value)
    if (filterStatus.value)   params.set('study_status', filterStatus.value)
    if (dateFrom.value)       params.set('date_from',    dateFrom.value)
    if (dateTo.value)         params.set('date_to',      dateTo.value)
    params.set('page', String(page.value))

    const res = await api.get(`study-tickets?${params}`)
    if (res.success) {
      tickets.value  = res.data.data      || []
      total.value    = res.data.total     || 0
      lastPage.value = res.data.last_page || 1
      const m = res.data.metrics || {}
      metrics.total       = m.total       || 0
      metrics.studied     = m.studied     || 0
      metrics.in_progress = m.in_progress || 0
      metrics.study_rate  = m.study_rate  || 0
    } else {
      error.value = res.message || 'Could not load study tickets.'
    }
  } catch {
    error.value = 'Could not load study tickets.'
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

// ── Navigation ────────────────────────────────────────────────────────────────
function goToDetail(id) {
  router.push(`/study-tickets/${id}`)
}

// ── Modal ─────────────────────────────────────────────────────────────────────
function openAddModal() {
  Object.assign(form, { freescout_id: '', freescout_url: '', title: '', why_study: '', category: '', priority: '' })
  modalError.value = ''
  showModal.value  = true
}

function closeModal() {
  showModal.value = false
}

async function submitModal() {
  if (!form.title.trim()) {
    modalError.value = 'Ticket title is required.'
    return
  }
  saving.value     = true
  modalError.value = ''
  try {
    const payload = {
      freescout_id:  form.freescout_id.trim(),
      freescout_url: form.freescout_url.trim(),
      title:         form.title.trim(),
      why_study:     form.why_study.trim(),
      category:      form.category  || null,
      priority:      form.priority  || null,
    }
    const res = await api.post('study-tickets', payload)
    if (res.success) {
      tickets.value.unshift(res.data)
      total.value++
      metrics.total++
      showToast('Study ticket added.')
      closeModal()
    } else {
      modalError.value = res.message || 'Could not add study ticket.'
    }
  } finally {
    saving.value = false
  }
}

async function deleteTicket(st) {
  if (!window.confirm(`Delete "${st.title}"? This cannot be undone.`)) return
  const res = await api.del(`study-tickets/${st.id}`)
  if (res.success) {
    tickets.value = tickets.value.filter(t => t.id !== st.id)
    total.value   = Math.max(0, total.value - 1)
    metrics.total = Math.max(0, metrics.total - 1)
    if (st.study_status === 'Studied')     metrics.studied     = Math.max(0, metrics.studied - 1)
    if (st.study_status === 'In progress') metrics.in_progress = Math.max(0, metrics.in_progress - 1)
    showToast('Study ticket deleted.')
  }
}

function openEditModal(st) {
  editingTicket.value = st
  Object.assign(editForm, {
    freescout_id:  st.freescout_id  || '',
    freescout_url: st.freescout_url || '',
    title:         st.title         || '',
    why_study:     st.why_study     || '',
    key_lesson:    st.key_lesson    || '',
    category:      st.category      || '',
    priority:      st.priority      || '',
    study_status:  st.study_status  || 'Not studied',
    qa_score:      st.qa_score      !== null && st.qa_score !== undefined ? st.qa_score : '',
    replies_count: st.replies_count !== null && st.replies_count !== undefined ? st.replies_count : '',
    tags:          st.tags          || '',
  })
  editModalError.value = ''
  showEditModal.value  = true
}

function closeEditModal() {
  showEditModal.value = false
  editingTicket.value = null
}

async function submitEditModal() {
  if (!editForm.title.trim()) {
    editModalError.value = 'Ticket title is required.'
    return
  }
  editSaving.value     = true
  editModalError.value = ''
  try {
    const payload = {
      freescout_id:  editForm.freescout_id.trim(),
      freescout_url: editForm.freescout_url.trim(),
      title:         editForm.title.trim(),
      why_study:     editForm.why_study.trim(),
      key_lesson:    editForm.key_lesson.trim(),
      category:      editForm.category     || null,
      priority:      editForm.priority     || null,
      study_status:  editForm.study_status || 'Not studied',
      qa_score:      editForm.qa_score     !== '' ? editForm.qa_score     : null,
      replies_count: editForm.replies_count !== '' ? editForm.replies_count : null,
      tags:          editForm.tags.trim(),
    }
    const id  = editingTicket.value.id
    const res = await api.put(`study-tickets/${id}`, payload)
    if (res.success) {
      const idx = tickets.value.findIndex(t => t.id === id)
      if (idx !== -1) tickets.value[idx] = res.data
      showToast('Study ticket updated.')
      closeEditModal()
    } else {
      editModalError.value = res.message || 'Could not update study ticket.'
    }
  } finally {
    editSaving.value = false
  }
}

// ── Toast ─────────────────────────────────────────────────────────────────────
function showToast(message, type = 'success') {
  clearTimeout(toastTimer)
  toast.message = message
  toast.type    = type
  toast.show    = true
  toastTimer    = setTimeout(() => { toast.show = false }, 4000)
}

// ── Style helpers ─────────────────────────────────────────────────────────────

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

function priorityClass(priority) {
  return { P1: 'st-badge-urgent', P2: 'st-badge-high', P3: 'st-badge-medium', P4: 'st-badge-low' }[priority] || 'st-badge-medium'
}

function statusClass(status) {
  return { 'Not studied': 'st-badge-danger', 'In progress': 'st-badge-warning', 'Studied': 'st-badge-success' }[status] || 'st-badge-danger'
}

</script>

<style scoped>
.st-root { position: relative; }

/* ── Toast ────────────────────────────────────────────────────────── */
.st-toast {
  position: fixed; top: 60px; left: 50%; transform: translateX(-50%);
  z-index: 300; padding: 10px 20px; border-radius: var(--radius-lg);
  font-size: 13px; font-weight: 500; white-space: nowrap; box-shadow: var(--shadow-md);
}
.st-toast-success { background: var(--success-bg); color: var(--success-text); border: 1px solid rgba(26,138,86,0.20); }
.st-toast-error   { background: var(--danger-bg);  color: var(--danger-text);  border: 1px solid rgba(212,43,43,0.20); }
.st-toast-fade-enter-active, .st-toast-fade-leave-active { transition: opacity .25s, transform .25s; }
.st-toast-fade-enter-from, .st-toast-fade-leave-to { opacity: 0; transform: translateX(-50%) translateY(-6px); }

/* ── Metric cards ─────────────────────────────────────────────────── */
.st-metric-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 16px;
}
.st-metric-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 14px 16px;
  box-shadow: var(--shadow-sm);
  position: relative;
  overflow: hidden;
}
.st-metric-card::before {
  content: ''; position: absolute;
  top: 0; left: 0; right: 0; height: 3px;
}
.st-metric-neutral::before  { background: var(--border); }
.st-metric-on-track::before { background: var(--success); }
.st-metric-icon-row {
  display: flex; align-items: center; gap: 8px; margin-bottom: 8px;
}
.st-metric-icon {
  width: 30px; height: 30px; border-radius: 8px;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.st-metric-label { font-size: 12px; color: var(--text-secondary); font-weight: 500; }
.st-metric-value { font-size: 28px; font-weight: 800; letter-spacing: -1px; }
.st-metric-sub   { font-size: 11px; color: var(--text-tertiary); margin-top: 3px; }

/* ── Filter bar ───────────────────────────────────────────────────── */
.st-filter-bar {
  display: flex; align-items: center; gap: 8px; margin-bottom: 14px;
  flex-wrap: wrap; background: var(--bg-primary);
  border: 1px solid var(--border-light); border-radius: var(--radius-lg);
  padding: 10px 14px; box-shadow: var(--shadow-sm);
}
.st-search-wrap { position: relative; flex: 1; min-width: 200px; max-width: 320px; }
.st-search-icon { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); pointer-events: none; }
.st-search-input {
  width: 100%; padding: 6px 10px 6px 28px;
  border: 1px solid var(--border); border-radius: var(--radius);
  font-size: 12px; font-family: var(--font); color: var(--text-primary);
  background: var(--bg-primary); outline: none; transition: border-color .15s;
}
.st-date-wrap {
  display: flex; align-items: center; gap: 5px;
  border: 1px solid var(--border); border-radius: var(--radius);
  padding: 4px 8px; background: var(--bg-primary);
}
.st-date-input {
  border: none; background: transparent; font-size: 11px;
  font-family: var(--font); color: var(--text-secondary); outline: none; width: 110px;
}
.st-date-sep { font-size: 10px; color: var(--text-tertiary); }
.st-filter-select {
  padding: 6px 10px; border: 1px solid var(--border); border-radius: var(--radius);
  font-size: 12px; font-family: var(--font); background: var(--bg-primary);
  color: var(--text-primary); outline: none;
}

/* ── Table card ───────────────────────────────────────────────────── */
.st-table-card {
  background: var(--bg-primary); border: 1px solid var(--border-light);
  border-radius: var(--radius-lg); overflow: hidden;
  margin-bottom: 14px; box-shadow: var(--shadow-sm);
}
.st-table-card-header {
  padding: 12px 16px; border-bottom: 1px solid var(--border-light);
  display: flex; align-items: center; justify-content: space-between;
}
.st-table-card-title { font-size: 13px; font-weight: 600; color: var(--text-primary); }
.st-table-count      { font-size: 11px; color: var(--text-tertiary); }

.st-skeleton { height: 280px; background: var(--bg-tertiary); animation: st-pulse 1.4s ease-in-out infinite; }
@keyframes st-pulse { 0%,100%{opacity:1} 50%{opacity:.45} }

.st-error-state { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 60px 0; }
.st-error-text  { font-size: 14px; font-weight: 600; color: var(--danger); }

/* ── Data table ───────────────────────────────────────────────────── */
.st-data-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 14px; }
.st-data-table thead th {
  font-size: 11px; font-weight: 500; color: var(--text-tertiary);
  text-align: left; padding: 10px 12px;
  text-transform: uppercase; letter-spacing: 0.5px;
  border-bottom: 1px solid var(--border); background: var(--bg-secondary);
  position: sticky; top: 0; white-space: nowrap;
}
.st-data-table thead th:first-child { border-radius: var(--radius) 0 0 0; }
.st-data-table thead th:last-child  { border-radius: 0 var(--radius) 0 0; }
.st-data-table tbody td {
  padding: 12px; border-bottom: 1px solid var(--border-light);
  font-size: 13px; vertical-align: middle;
}
.st-table-row { cursor: pointer; transition: background 0.1s; }
.st-table-row:hover { background: var(--accent-bg); }
.st-data-table tbody tr:last-child td { border-bottom: none; }

/* Cells */
.st-ticket-id-cell { font-family: var(--mono); font-size: 11px; font-weight: 600; white-space: nowrap; }
.st-ticket-id-link  { color: #0052cc; font-weight: 600; font-family: var(--mono); font-size: 11px; text-decoration: none; }
.st-ticket-id-link:hover { text-decoration: underline; }
.st-ticket-id-plain { color: var(--accent); }
.st-fs-link { color: var(--accent); font-weight: 600; font-size: 11px; text-decoration: none; }
.st-fs-link:hover { text-decoration: underline; }
.st-title      { display: block; font-size: 13px; font-weight: 600; color: var(--text-primary); }
.st-goal       { display: block; font-size: 11px; color: var(--text-tertiary); margin-top: 2px; }
.st-added-cell { font-size: 11px; color: var(--text-tertiary); white-space: nowrap; }
.st-cell-muted   { font-size: 11px; color: var(--text-tertiary); }
.st-actions-cell { text-align: center; }
.st-action-btn   { border: none; background: none; cursor: pointer; padding: 3px 5px; color: var(--text-tertiary); border-radius: 4px; transition: color .15s; }
.st-empty-cell   { padding: 48px 0; text-align: center; font-size: 13px; color: var(--text-tertiary); }

/* ── Badges ───────────────────────────────────────────────────────── */
.st-badge {
  display: inline-flex; align-items: center;
  font-size: 11px; font-weight: 500; padding: 3px 10px; border-radius: 20px; white-space: nowrap;
}
.st-badge-urgent  { background: var(--danger);    color: #fff; }
.st-badge-high    { background: var(--danger-bg);  color: var(--danger-text); }
.st-badge-medium  { background: var(--warning-bg); color: var(--warning-text); }
.st-badge-low     { background: var(--success-bg); color: var(--success-text); }
.st-badge-success { background: var(--success-bg); color: var(--success-text); font-weight: 600; }
.st-badge-warning { background: var(--warning-bg); color: var(--warning-text); }
.st-badge-danger  { background: var(--danger-bg);  color: var(--danger-text); }

/* ── Pagination ───────────────────────────────────────────────────── */
.st-pagination { display: flex; align-items: center; justify-content: center; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--border-light); }
.st-page-btn {
  padding: 5px 12px; border: 1px solid var(--border); border-radius: var(--radius);
  font-size: 12px; font-family: var(--font); background: var(--bg-primary);
  color: var(--text-secondary); cursor: pointer; transition: background .12s;
}
.st-page-btn:hover:not(:disabled) { background: var(--bg-secondary); }
.st-page-btn:disabled { opacity: .4; cursor: not-allowed; }
.st-page-info { font-size: 12px; color: var(--text-tertiary); }

/* ── Modal ────────────────────────────────────────────────────────── */
.st-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 9000; display: flex; align-items: center; justify-content: center; }
.st-modal-box { background: var(--bg-primary); border-radius: var(--radius-lg); width: 520px; max-width: 94vw; box-shadow: 0 12px 48px rgba(0,0,0,0.18); overflow: hidden; }
.st-modal-header { padding: 18px 22px 14px; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; justify-content: space-between; }
.st-modal-title { font-size: 15px; font-weight: 700; letter-spacing: -0.3px; color: var(--text-primary); }
.st-modal-sub   { font-size: 12px; color: var(--text-tertiary); margin-top: 2px; }
.st-modal-close {
  background: none; border: none; cursor: pointer;
  width: 28px; height: 28px; border-radius: 6px;
  display: flex; align-items: center; justify-content: center;
  color: var(--text-secondary); transition: background .12s; flex-shrink: 0;
}
.st-modal-close:hover { background: var(--bg-secondary); }
.st-modal-error { margin: 12px 22px 0; padding: 8px 12px; background: var(--danger-bg); color: var(--danger-text); border-radius: var(--radius); font-size: 12px; }
.st-modal-body   { padding: 20px 22px; display: flex; flex-direction: column; gap: 14px; }
.st-modal-footer { padding: 14px 22px; border-top: 1px solid var(--border-light); display: flex; gap: 8px; justify-content: flex-end; background: var(--bg-secondary); }

/* ── Form ─────────────────────────────────────────────────────────── */
.st-form-group { display: flex; flex-direction: column; gap: 6px; }
.st-form-label { font-size: 12px; font-weight: 500; color: var(--text-secondary); }
.st-form-hint  { font-size: 11px; color: var(--text-tertiary); }
.st-form-input {
  padding: 9px 12px; border: 1px solid var(--border); border-radius: var(--radius);
  font-size: 14px; font-family: var(--font); background: var(--bg-primary);
  color: var(--text-primary); outline: none; width: 100%;
  box-sizing: border-box; transition: border-color .15s;
}
.st-form-input:focus { border-color: var(--accent); }

/* ── Buttons ──────────────────────────────────────────────────────── */
.st-btn {
  display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px;
  border-radius: var(--radius); font-size: 12px; font-weight: 500;
  cursor: pointer; border: none; font-family: var(--font); transition: all .12s;
}
.st-btn-primary { background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%); color: #fff; box-shadow: 0 1px 4px rgba(224,123,57,0.30); }
.st-btn-primary:hover:not(:disabled) { background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%); }
.st-btn-primary:disabled { opacity: .6; cursor: not-allowed; }
.st-btn-secondary { background: var(--bg-primary); color: var(--text-primary); border: 1px solid var(--border); }
.st-btn-secondary:hover { background: var(--bg-secondary); }
.st-btn-sm { padding: 5px 10px; font-size: 11px; }
</style>
