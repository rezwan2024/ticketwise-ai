<template>
  <div class="prod-root">

    <!-- ── Toast ──────────────────────────────────────────────────── -->
    <Transition name="toast-fade">
      <div
        v-if="toast.show"
        :class="['prod-toast', toast.type === 'error' ? 'prod-toast-error' : 'prod-toast-success']"
      >{{ toast.message }}</div>
    </Transition>

    <!-- ══════════════════════════════════════════════════════════════
         TABLE VIEW (default)
    ══════════════════════════════════════════════════════════════ -->
    <div v-show="!chatViewOpen" class="prod-table-view">

      <!-- Top bar -->
      <div class="prod-topbar">
        <div class="prod-page-title">PROD Issues</div>
        <button class="btn btn-primary btn-sm" @click="openCreateModal">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
          </svg>
          New PROD issue
        </button>
      </div>

      <!-- Scrollable content -->
      <div class="prod-scroll">

        <!-- Loading skeleton -->
        <div v-if="loading" class="prod-skeleton">
          <div class="prod-cards">
            <div v-for="i in 4" :key="i" class="prod-skeleton-card"></div>
          </div>
          <div class="prod-skeleton-table"></div>
        </div>

        <!-- Error state -->
        <div v-else-if="error" class="prod-error-state">
          <div class="prod-error-text">{{ error }}</div>
          <button class="btn btn-secondary btn-sm" @click="load">Retry</button>
        </div>

        <template v-else>

          <!-- 4 Stat cards -->
          <div class="prod-cards">
            <div class="prod-card">
              <div class="prod-card-strip" style="background:var(--accent);"></div>
              <div class="prod-card-label">Assigned</div>
              <div class="prod-card-value" style="color:var(--accent);">{{ metrics.assigned }}</div>
              <div class="prod-card-sub">Total to me</div>
            </div>
            <div class="prod-card">
              <div class="prod-card-strip" style="background:var(--warning);"></div>
              <div class="prod-card-label">In Progress</div>
              <div class="prod-card-value" style="color:var(--warning);">{{ metrics.in_progress }}</div>
              <div class="prod-card-sub">Active right now</div>
            </div>
            <div class="prod-card">
              <div class="prod-card-strip" style="background:var(--success);"></div>
              <div class="prod-card-label">Solved</div>
              <div class="prod-card-value" style="color:var(--success);">{{ metrics.solved_this_month }}</div>
              <div class="prod-card-sub">This month</div>
            </div>
            <div class="prod-card">
              <div class="prod-card-strip" style="background:var(--purple);"></div>
              <div class="prod-card-label">Released</div>
              <div class="prod-card-value" style="color:var(--purple);">{{ metrics.released }}</div>
              <div class="prod-card-sub">Fixes shipped</div>
            </div>
          </div>

          <!-- Filter + table card -->
          <div class="prod-table-card">

            <!-- Filter bar -->
            <div class="prod-filter-bar">
              <!-- Search -->
              <div class="prod-search-wrap">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2" class="prod-search-icon">
                  <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input
                  v-model="searchInput"
                  @input="debouncedSearch"
                  type="text"
                  placeholder="Search issues, JIRA ID..."
                  class="prod-search-input"
                  @focus="e => { e.target.style.borderColor='var(--accent)'; e.target.style.background='var(--bg-primary)' }"
                  @blur="e => { e.target.style.borderColor='var(--border)'; e.target.style.background='var(--bg-secondary)' }"
                />
              </div>
              <!-- Status filter -->
              <select v-model="filterStatus" @change="load" class="prod-filter-select">
                <option value="">All statuses</option>
                <option>In progress</option>
                <option>Blocked</option>
                <option>Resolved</option>
                <option>Released</option>
              </select>
              <!-- Severity filter -->
              <select v-model="filterSeverity" @change="load" class="prod-filter-select">
                <option value="">All severities</option>
                <option value="CRITICAL">Critical</option>
                <option value="HIGH">High</option>
                <option value="MEDIUM">Medium</option>
                <option value="LOW">Low</option>
              </select>
              <!-- Date range -->
              <div class="prod-date-range">
                <input
                  type="date" v-model="dateFrom" @change="load"
                  class="prod-date-input"
                  @focus="e => e.target.style.borderColor='var(--accent)'"
                  @blur="e => e.target.style.borderColor='var(--border)'"
                />
                <span class="prod-date-sep">–</span>
                <input
                  type="date" v-model="dateTo" @change="load"
                  class="prod-date-input"
                  @focus="e => e.target.style.borderColor='var(--accent)'"
                  @blur="e => e.target.style.borderColor='var(--border)'"
                />
              </div>
            </div>

            <!-- Data table -->
            <div style="overflow-x:auto;">
              <table class="prod-data-table">
                <thead>
                  <tr>
                    <th style="width:36px;"></th>
                    <th>Issue</th>
                    <th style="width:90px;">Severity</th>
                    <th style="width:110px;">Status</th>
                    <th style="width:90px;">JIRA</th>
                    <th style="width:90px;">Component</th>
                    <th style="width:80px;">Tickets</th>
                    <th style="width:90px;">Opened</th>
                    <th>Assignee</th>
                    <th style="width:72px;text-align:center;">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <!-- Empty state -->
                  <tr v-if="issues.length === 0">
                    <td colspan="10" class="prod-empty-cell">
                      No PROD issues found. Create one with the button above.
                    </td>
                  </tr>
                  <!-- Issue rows -->
                  <tr
                    v-for="issue in issues"
                    :key="issue.id"
                    class="prod-table-row"
                    :style="rowOpacity(issue)"
                    @click="openChat(issue)"
                  >
                    <!-- Status dot -->
                    <td>
                      <div class="prod-dot" :style="{ background: dotColor(issue) }"></div>
                    </td>
                    <!-- Issue title + description -->
                    <td>
                      <div class="prod-issue-title">{{ issue.title }}</div>
                      <div v-if="issue.jira_id || issue.component" class="prod-issue-sub">
                        {{ [issue.component, issue.affects_version].filter(Boolean).join(' · ') || '—' }}
                      </div>
                    </td>
                    <!-- Severity badge -->
                    <td>
                      <span class="prod-sev-badge" :style="sevBadgeStyle(issue.severity)">{{ issue.severity }}</span>
                    </td>
                    <!-- Status badge -->
                    <td>
                      <span class="prod-status-badge" :style="statusBadgeStyle(issue.status)">{{ statusLabel(issue.status) }}</span>
                    </td>
                    <!-- JIRA -->
                    <td>
                      <span v-if="issue.jira_id" class="prod-jira-id">{{ issue.jira_id }}</span>
                      <span v-else class="prod-cell-muted">—</span>
                    </td>
                    <!-- Component -->
                    <td class="prod-cell-secondary">{{ issue.component || '—' }}</td>
                    <!-- Tickets count -->
                    <td class="prod-cell-center prod-cell-count">{{ issue.affected_count }}</td>
                    <!-- Opened -->
                    <td class="prod-cell-tertiary">{{ timeSince(issue.created_at) }}</td>
                    <!-- Assignee -->
                    <td>
                      <div class="prod-avatar">RA</div>
                    </td>
                    <!-- Actions -->
                    <td style="text-align:center;" @click.stop>
                      <button
                        class="prod-action-btn"
                        title="Edit"
                        @mouseenter="e => e.currentTarget.style.color='var(--accent)'"
                        @mouseleave="e => e.currentTarget.style.color='var(--text-tertiary)'"
                        @click="openEditModal(issue)"
                      >
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                          <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                        </svg>
                      </button>
                      <button
                        class="prod-action-btn"
                        title="Delete"
                        @mouseenter="e => e.currentTarget.style.color='var(--danger)'"
                        @mouseleave="e => e.currentTarget.style.color='var(--text-tertiary)'"
                        @click="deleteIssue(issue)"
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
            <div v-if="lastPage > 1" class="prod-pagination">
              <button :disabled="page === 1" @click="goPage(page - 1)" class="prod-page-btn">Previous</button>
              <span class="prod-page-info">Page {{ page }} of {{ lastPage }}</span>
              <button :disabled="page === lastPage" @click="goPage(page + 1)" class="prod-page-btn">Next</button>
            </div>

          </div><!-- end table card -->
        </template>
      </div><!-- end scroll -->
    </div><!-- end table view -->


    <!-- ══════════════════════════════════════════════════════════════
         CHAT VIEW (opens when row clicked)
    ══════════════════════════════════════════════════════════════ -->
    <div v-show="chatViewOpen" class="prod-chat-view">

      <!-- Chat view top header -->
      <div class="prod-chat-header">
        <!-- Left: back + badges + title -->
        <div class="prod-chat-header-left">
          <button class="prod-back-btn" @click="closeChat">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>
            </svg>
            PROD issues
          </button>
          <span class="prod-header-sep">|</span>
          <span
            v-if="activeIssue"
            class="prod-header-sev"
            :style="sevBadgeStyle(activeIssue.severity)"
          >{{ activeIssue.severity }}</span>
          <span
            v-if="activeIssue"
            class="prod-header-status"
            :style="statusBadgeStyle(activeIssue.status)"
          >{{ statusLabel(activeIssue.status) }}</span>
          <span v-if="activeIssue" class="prod-header-title">{{ activeIssue.title }}</span>
        </div>
        <!-- Right: Jira link + status select + new chat -->
        <div class="prod-chat-header-right">
          <button class="tw-sidebar-toggle" @click="convSidebarOpen = !convSidebarOpen" :title="convSidebarOpen ? 'Hide conversations' : 'Show conversations'">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
            {{ convSidebarOpen ? 'Hide' : 'Show' }} list
          </button>
          <button
            class="btn btn-secondary btn-sm"
            @click="openJira"
            :disabled="!activeIssue?.jira_url"
          >View Jira ↗</button>
          <select
            v-if="activeIssue"
            v-model="activeIssueStatus"
            @change="updateStatus"
            class="prod-status-select"
          >
            <option>In progress</option>
            <option>Blocked</option>
            <option>Resolved</option>
            <option>Released</option>
          </select>
          <button class="btn btn-primary btn-sm" @click="newChat">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
              <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            New chat
          </button>
        </div>
      </div>

      <!-- Chat body: left sidebar + right chatbox -->
      <div class="prod-chat-body">

        <!-- LEFT: conversation list sidebar -->
        <div v-show="convSidebarOpen" class="prod-conv-sidebar">

          <!-- Section label -->
          <div class="prod-conv-label">
            <span>Conversations</span>
          </div>

          <!-- Conversation items -->
          <div class="prod-conv-list">
            <div v-if="loadingConvs" class="prod-conv-loading">Loading…</div>
            <div v-else-if="conversations.length === 0" class="prod-conv-empty">No conversations yet.</div>
            <div
              v-for="conv in conversations"
              :key="conv.id"
              class="prod-conv-item"
              :class="{ 'prod-conv-active': conv.id === activeConvId }"
              @click="selectConv(conv)"
            >
              <div class="prod-conv-item-title">{{ conv.title }}</div>
              <div class="prod-conv-item-sub">{{ convTimeLabel(conv) }}</div>
            </div>
          </div>

          <!-- Issue meta at bottom -->
          <div v-if="activeIssue" class="prod-meta-section">
            <div class="prod-meta-rows">
              <div class="prod-meta-row">
                <span>JIRA</span>
                <span class="prod-meta-val-mono">{{ activeIssue.jira_id || '—' }}</span>
              </div>
              <div class="prod-meta-row">
                <span>Jira link</span>
                <a
                  v-if="activeIssue.jira_url"
                  :href="activeIssue.jira_url"
                  target="_blank"
                  class="prod-meta-jira-link"
                  :title="activeIssue.jira_url"
                >Open in Jira ↗</a>
                <span v-else class="prod-meta-val">—</span>
              </div>
              <div class="prod-meta-row">
                <span>Component</span>
                <span class="prod-meta-val">{{ activeIssue.component || '—' }}</span>
              </div>
              <div class="prod-meta-row">
                <span>Affects</span>
                <span class="prod-meta-val">{{ activeIssue.affects_version || '—' }}</span>
              </div>
              <div class="prod-meta-row">
                <span>Workaround</span>
                <span class="prod-meta-val-success">{{ activeIssue.workaround || '—' }}</span>
              </div>
              <div class="prod-meta-row">
                <span>Fix target</span>
                <span class="prod-meta-val">{{ activeIssue.fix_target || '—' }}</span>
              </div>
            </div>

            <!-- Notes textarea -->
            <div class="prod-notes-section">
              <div class="prod-notes-header">
                <span>📝 My notes</span>
                <span v-if="noteSaved" class="prod-notes-saved">✓ Saved</span>
              </div>
              <textarea
                v-model="notesText"
                placeholder="Add your investigation notes here…"
                class="prod-notes-textarea"
                @focus="e => { e.target.style.boxShadow='0 0 0 2px rgba(224,123,57,0.12)' }"
                @blur="e => { e.target.style.boxShadow='none'; saveNotes() }"
              ></textarea>
            </div>
          </div>
        </div>

        <!-- RIGHT: AI chatbox -->
        <AiChatbox
          :conversation-id="activeConvId"
          :parent-title="activeIssue ? truncate(activeIssue.title, 30) : ''"
          :conv-title="activeConvTitle"
          :conv-model="activeConvModel"
          :context-pill-text="contextPill"
          :quick-actions="QUICK_ACTIONS"
          :suggestions="SUGGESTIONS"
          @new-chat="newChat"
        />

      </div>
    </div><!-- end chat view -->


    <!-- ══════════════════════════════════════════════════════════════
         CREATE / EDIT MODAL
    ══════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div
        v-if="showModal"
        class="prod-modal-overlay"
        @click.self="closeModal"
      >
        <div class="prod-modal-box">

          <!-- Modal header -->
          <div class="prod-modal-header">
            <div class="prod-modal-title">{{ isEditMode ? 'Edit PROD issue' : 'New PROD issue' }}</div>
            <button class="prod-modal-close" @click="closeModal">✕</button>
          </div>

          <!-- Error banner -->
          <div v-if="modalError" class="prod-modal-error">{{ modalError }}</div>

          <!-- Form -->
          <div class="prod-modal-form">

            <!-- Title -->
            <div class="prod-form-group">
              <label class="prod-form-label">Issue title</label>
              <input
                v-model="form.title"
                type="text"
                placeholder="Describe the issue briefly..."
                class="prod-form-input"
                @focus="e => e.target.style.borderColor='var(--accent)'"
                @blur="e => e.target.style.borderColor='var(--border)'"
              />
            </div>

            <!-- Severity + Component row -->
            <div class="prod-form-2col">
              <div class="prod-form-group">
                <label class="prod-form-label">Severity</label>
                <select v-model="form.severity" class="prod-form-select">
                  <option value="CRITICAL">CRITICAL</option>
                  <option value="HIGH">HIGH</option>
                  <option value="MEDIUM">MEDIUM</option>
                  <option value="LOW">LOW</option>
                </select>
              </div>
              <div class="prod-form-group">
                <label class="prod-form-label">Component</label>
                <select v-model="form.component" class="prod-form-select">
                  <option>BB Platform</option>
                  <option>App Builder</option>
                  <option>LearnDash</option>
                  <option>Other</option>
                </select>
              </div>
            </div>

            <!-- Status (edit mode only) -->
            <div v-if="isEditMode" class="prod-form-group">
              <label class="prod-form-label">Status</label>
              <select v-model="form.status" class="prod-form-select" style="width:100%;">
                <option>In progress</option>
                <option>Blocked</option>
                <option>Resolved</option>
                <option>Released</option>
              </select>
            </div>

            <!-- JIRA ID -->
            <div class="prod-form-group">
              <label class="prod-form-label">JIRA ticket ID</label>
              <input
                v-model="form.jira_id"
                type="text"
                placeholder="e.g. JIRA-4200"
                class="prod-form-input prod-form-mono"
                @focus="e => e.target.style.borderColor='var(--accent)'"
                @blur="e => e.target.style.borderColor='var(--border)'"
              />
            </div>

            <!-- Jira URL -->
            <div class="prod-form-group">
              <label class="prod-form-label">
                Jira issue URL
                <span class="prod-form-label-hint">— direct link to the Jira ticket</span>
              </label>
              <div style="position:relative;">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2" class="prod-url-icon">
                  <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
                  <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
                </svg>
                <input
                  v-model="form.jira_url"
                  type="url"
                  placeholder="https://yourcompany.atlassian.net/browse/JIRA-4200"
                  class="prod-form-input prod-form-url"
                  @focus="e => e.target.style.borderColor='var(--accent)'"
                  @blur="e => e.target.style.borderColor='var(--border)'"
                />
              </div>
            </div>

            <!-- Extra fields (edit mode) -->
            <template v-if="isEditMode">
              <div class="prod-form-2col">
                <div class="prod-form-group">
                  <label class="prod-form-label">Affects version</label>
                  <input
                    v-model="form.affects_version"
                    type="text"
                    placeholder="e.g. Xcode 15.3+"
                    class="prod-form-input"
                    @focus="e => e.target.style.borderColor='var(--accent)'"
                    @blur="e => e.target.style.borderColor='var(--border)'"
                  />
                </div>
                <div class="prod-form-group">
                  <label class="prod-form-label">Fix target</label>
                  <input
                    v-model="form.fix_target"
                    type="text"
                    placeholder="e.g. v2.8.0"
                    class="prod-form-input"
                    @focus="e => e.target.style.borderColor='var(--accent)'"
                    @blur="e => e.target.style.borderColor='var(--border)'"
                  />
                </div>
              </div>
              <div class="prod-form-group">
                <label class="prod-form-label">Workaround</label>
                <input
                  v-model="form.workaround"
                  type="text"
                  placeholder="Temporary workaround for affected customers"
                  class="prod-form-input"
                  @focus="e => e.target.style.borderColor='var(--accent)'"
                  @blur="e => e.target.style.borderColor='var(--border)'"
                />
              </div>
              <div class="prod-form-group">
                <label class="prod-form-label">Affected FreeScout IDs</label>
                <input
                  v-model="form.freescout_ids"
                  type="text"
                  placeholder="Comma-separated IDs, e.g. 12345, 67890"
                  class="prod-form-input"
                  @focus="e => e.target.style.borderColor='var(--accent)'"
                  @blur="e => e.target.style.borderColor='var(--border)'"
                />
              </div>
            </template>

            <!-- Notes -->
            <div class="prod-form-group">
              <label class="prod-form-label">{{ isEditMode ? 'My notes' : 'Initial notes' }}</label>
              <textarea
                v-model="form.my_notes"
                :placeholder="isEditMode ? 'Investigation notes…' : 'What have you observed? Any repro steps?'"
                class="prod-form-textarea"
                @focus="e => e.target.style.borderColor='var(--accent)'"
                @blur="e => e.target.style.borderColor='var(--border)'"
              ></textarea>
            </div>

            <!-- Modal actions -->
            <div class="prod-modal-actions">
              <button class="btn btn-secondary btn-sm" @click="closeModal">Cancel</button>
              <button class="btn btn-primary btn-sm" :disabled="savingModal" @click="submitModal">
                {{ savingModal ? 'Saving…' : (isEditMode ? 'Save changes' : 'Create issue') }}
              </button>
            </div>

          </div><!-- end form -->
        </div>
      </div>
    </Teleport>

  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import { useApi } from '@/composables/useApi.js'
import { useBreakpoint } from '@/composables/useBreakpoint.js'
import AiChatbox from '@/components/AiChatbox.vue'

const api = useApi()
const { isDesktop } = useBreakpoint()
const convSidebarOpen = ref(isDesktop.value)

// ── Constants ──────────────────────────────────────────────────────────────

const QUICK_ACTIONS = ['Draft reply', 'Dev questions', 'Similar tickets', 'Write Jira', 'Repro steps']
const SUGGESTIONS   = [
  'Draft customer reply',
  'Write Jira comment',
  'Summarise repro steps',
  'Find similar tickets',
  'Dev questions',
]

// ── Table view state ───────────────────────────────────────────────────────

const chatViewOpen   = ref(false)
const issues         = ref([])
const loading        = ref(false)
const error          = ref('')
const metrics        = reactive({ assigned: 0, in_progress: 0, solved_this_month: 0, released: 0 })

const searchInput    = ref('')
const filterStatus   = ref('')
const filterSeverity = ref('')
const dateFrom       = ref('')
const dateTo         = ref('')
const page           = ref(1)
const total          = ref(0)
const lastPage       = ref(1)

let searchTimer = null

// ── Chat view state ────────────────────────────────────────────────────────

const activeIssue       = ref(null)
const activeIssueStatus = ref('')
const conversations     = ref([])
const activeConvId      = ref(null)
const activeConvTitle   = ref('')
const activeConvModel   = ref('claude-haiku-4-5-20251001')
const loadingConvs      = ref(false)
const notesText         = ref('')
const noteSaved         = ref(false)
let noteSaveTimer = null

const contextPill = computed(() => {
  if (!activeIssue.value) return ''
  const { jira_id, title, affected_count } = activeIssue.value
  const label = jira_id || 'PROD issue'
  const short = truncate(title, 40)
  const n     = affected_count || 0
  return `${label} loaded · ${short} · ${n} affected ticket${n !== 1 ? 's' : ''}`
})

// ── Modal state ────────────────────────────────────────────────────────────

const showModal    = ref(false)
const isEditMode   = ref(false)
const editingId    = ref(null)
const savingModal  = ref(false)
const modalError   = ref('')
const form         = reactive({
  title: '', severity: 'MEDIUM', status: 'In progress', component: 'BB Platform',
  jira_id: '', jira_url: '', affects_version: '', workaround: '',
  fix_target: '', my_notes: '', freescout_ids: '',
})

// ── Toast ──────────────────────────────────────────────────────────────────

const toast = reactive({ show: false, type: 'success', message: '' })
let toastTimer = null

// ── Lifecycle ──────────────────────────────────────────────────────────────

onMounted(() => load())

// ── Table view API ─────────────────────────────────────────────────────────

async function load() {
  loading.value = true
  error.value   = ''
  try {
    const params = new URLSearchParams()
    if (searchInput.value)  params.set('search', searchInput.value)
    if (filterStatus.value)   params.set('status', filterStatus.value)
    if (filterSeverity.value) params.set('severity', filterSeverity.value)
    if (dateFrom.value)       params.set('date_from', dateFrom.value)
    if (dateTo.value)         params.set('date_to', dateTo.value)
    params.set('page', String(page.value))

    const res = await api.get(`prod-issues?${params}`)
    if (res.success) {
      issues.value  = res.data.data    || []
      total.value   = res.data.total   || 0
      lastPage.value = res.data.last_page || 1
      const m = res.data.metrics || {}
      metrics.assigned          = m.assigned          || 0
      metrics.in_progress       = m.in_progress       || 0
      metrics.solved_this_month = m.solved_this_month || 0
      metrics.released          = m.released          || 0
    } else {
      error.value = res.message || 'Could not load PROD issues.'
    }
  } catch {
    error.value = 'Could not load PROD issues.'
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

// ── Chat view ──────────────────────────────────────────────────────────────

async function openChat(issue) {
  activeIssue.value       = issue
  activeIssueStatus.value = issue.status
  notesText.value         = issue.my_notes || ''
  noteSaved.value         = false
  conversations.value     = []
  activeConvId.value      = null
  activeConvTitle.value   = ''
  chatViewOpen.value      = true
  await loadConversations()
}

function closeChat() {
  chatViewOpen.value = false
  activeIssue.value  = null
}

async function loadConversations() {
  if (!activeIssue.value) return
  loadingConvs.value = true
  try {
    const res = await api.get(`prod-issues/${activeIssue.value.id}/conversations`)
    if (res.success) {
      conversations.value = res.data || []
      if (conversations.value.length > 0) {
        selectConv(conversations.value[0])
      } else {
        // Auto-create first conversation
        await createFirstConv()
      }
    }
  } finally {
    loadingConvs.value = false
  }
}

async function createFirstConv() {
  if (!activeIssue.value) return
  const res = await api.post(`prod-issues/${activeIssue.value.id}/conversations`, {
    model: 'claude-haiku-4-5-20251001',
  })
  if (res.success) {
    conversations.value.unshift(res.data)
    selectConv(res.data)
  }
}

function selectConv(conv) {
  activeConvId.value    = conv.id
  activeConvTitle.value = conv.title
  activeConvModel.value = conv.model || 'claude-haiku-4-5-20251001'
}

async function newChat() {
  if (!activeIssue.value) return
  const res = await api.post(`prod-issues/${activeIssue.value.id}/conversations`, {
    model: activeConvModel.value,
  })
  if (res.success) {
    conversations.value.unshift(res.data)
    selectConv(res.data)
  }
}

async function updateStatus() {
  if (!activeIssue.value) return
  const newStatus = activeIssueStatus.value
  const res = await api.put(`prod-issues/${activeIssue.value.id}`, { status: newStatus })
  if (res.success) {
    activeIssue.value.status = newStatus
    // Keep table in sync
    const idx = issues.value.findIndex(i => i.id === activeIssue.value.id)
    if (idx !== -1) issues.value[idx].status = newStatus
  }
}

function openJira() {
  if (activeIssue.value?.jira_url) window.open(activeIssue.value.jira_url, '_blank')
}

async function saveNotes() {
  if (!activeIssue.value) return
  const notes = notesText.value
  const res = await api.put(`prod-issues/${activeIssue.value.id}`, { my_notes: notes })
  if (res.success) {
    activeIssue.value.my_notes = notes
    clearTimeout(noteSaveTimer)
    noteSaved.value = true
    noteSaveTimer = setTimeout(() => { noteSaved.value = false }, 2000)
  }
}

// ── Modal ──────────────────────────────────────────────────────────────────

function openCreateModal() {
  isEditMode.value  = false
  editingId.value   = null
  modalError.value  = ''
  Object.assign(form, {
    title: '', severity: 'MEDIUM', status: 'In progress', component: 'BB Platform',
    jira_id: '', jira_url: '', affects_version: '', workaround: '',
    fix_target: '', my_notes: '', freescout_ids: '',
  })
  showModal.value = true
}

function openEditModal(issue) {
  isEditMode.value  = true
  editingId.value   = issue.id
  modalError.value  = ''
  Object.assign(form, {
    title:           issue.title           || '',
    severity:        issue.severity        || 'MEDIUM',
    status:          issue.status          || 'In progress',
    component:       issue.component       || 'BB Platform',
    jira_id:         issue.jira_id         || '',
    jira_url:        issue.jira_url        || '',
    affects_version: issue.affects_version || '',
    workaround:      issue.workaround      || '',
    fix_target:      issue.fix_target      || '',
    my_notes:        issue.my_notes        || '',
    freescout_ids:   issue.freescout_ids   || '',
  })
  showModal.value = true
}

function closeModal() {
  showModal.value = false
}

async function submitModal() {
  if (!form.title.trim()) {
    modalError.value = 'Issue title is required.'
    return
  }
  savingModal.value = true
  modalError.value  = ''
  try {
    const payload = {
      title: form.title.trim(),
      severity: form.severity,
      component: form.component,
      jira_id: form.jira_id.trim(),
      jira_url: form.jira_url.trim(),
      my_notes: form.my_notes.trim(),
    }
    if (isEditMode.value) {
      Object.assign(payload, {
        status: form.status,
        affects_version: form.affects_version.trim(),
        workaround: form.workaround.trim(),
        fix_target: form.fix_target.trim(),
        freescout_ids: form.freescout_ids.trim(),
      })
    }

    let res
    if (isEditMode.value) {
      res = await api.put(`prod-issues/${editingId.value}`, payload)
    } else {
      res = await api.post('prod-issues', payload)
    }

    if (res.success) {
      if (isEditMode.value) {
        const idx = issues.value.findIndex(i => i.id === editingId.value)
        if (idx !== -1) issues.value[idx] = res.data
        // Update active issue in chat view if it's the same one
        if (activeIssue.value?.id === editingId.value) {
          activeIssue.value = res.data
          activeIssueStatus.value = res.data.status
        }
        showToast('PROD issue updated.')
      } else {
        issues.value.unshift(res.data)
        metrics.assigned++
        if (res.data.status === 'In progress') metrics.in_progress++
        showToast('PROD issue created.')
      }
      closeModal()
    } else {
      modalError.value = res.message || 'Could not save PROD issue.'
    }
  } finally {
    savingModal.value = false
  }
}

async function deleteIssue(issue) {
  if (!window.confirm(`Delete "${issue.title}"? This cannot be undone.`)) return
  const res = await api.del(`prod-issues/${issue.id}`)
  if (res.success) {
    issues.value = issues.value.filter(i => i.id !== issue.id)
    metrics.assigned = Math.max(0, metrics.assigned - 1)
    showToast('PROD issue deleted.')
  }
}

// ── Toast ──────────────────────────────────────────────────────────────────

function showToast(message, type = 'success') {
  clearTimeout(toastTimer)
  toast.message = message
  toast.type    = type
  toast.show    = true
  toastTimer    = setTimeout(() => { toast.show = false }, 4000)
}

// ── Helper functions ───────────────────────────────────────────────────────

function dotColor(issue) {
  if (issue.status === 'Released') return 'var(--purple)'
  if (issue.status === 'Resolved') return 'var(--success)'
  if (issue.severity === 'CRITICAL') return 'var(--danger)'
  if (issue.severity === 'HIGH')     return 'var(--warning)'
  if (issue.severity === 'MEDIUM')   return 'var(--success)'
  return 'var(--text-tertiary)'
}

function sevBadgeStyle(sev) {
  const map = {
    CRITICAL: { background: 'var(--danger-bg)',  color: 'var(--danger-text)' },
    HIGH:     { background: 'var(--warning-bg)', color: 'var(--warning-text)' },
    MEDIUM:   { background: 'var(--success-bg)', color: 'var(--success-text)' },
    LOW:      { background: 'var(--bg-tertiary)', color: 'var(--text-secondary)' },
  }
  return map[sev] || map.MEDIUM
}

function statusBadgeStyle(status) {
  const map = {
    'In progress': { background: '#fff4ee',              color: '#d85a30' },
    'Blocked':     { background: 'var(--danger-bg)',     color: 'var(--danger-text)' },
    'Resolved':    { background: 'var(--success-bg)',    color: 'var(--success-text)' },
    'Released':    { background: 'var(--purple-bg)',     color: 'var(--purple-text)' },
  }
  return map[status] || map['In progress']
}

function statusLabel(status) {
  if (status === 'Resolved') return '✓ Resolved'
  if (status === 'Released') return '🚀 Released'
  return status
}

function rowOpacity(issue) {
  if (issue.status === 'Released') return { opacity: 0.75 }
  if (issue.status === 'Resolved') return { opacity: 0.8 }
  return {}
}

function timeSince(dateStr) {
  if (!dateStr) return '—'
  const d    = new Date(dateStr)
  const diff = Math.floor((Date.now() - d.getTime()) / 1000)
  if (diff < 60)   return 'Just now'
  if (diff < 3600) return `${Math.floor(diff / 60)} min ago`
  const h = Math.floor(diff / 3600)
  if (h < 24) return `${h} hr ago`
  const days = Math.floor(diff / 86400)
  if (days === 1) return 'Yesterday'
  return `${days} days ago`
}

function convTimeLabel(conv) {
  if (!conv.updated_at) return 'Just now'
  return timeSince(conv.updated_at)
}

function truncate(str, len) {
  if (!str) return ''
  return str.length > len ? str.slice(0, len) + '…' : str
}
</script>

<style scoped>
/* ── Root ───────────────────────────────────────────────────────── */
.prod-root {
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow: hidden;
  position: relative;
}

/* ── Toast ──────────────────────────────────────────────────────── */
.prod-toast {
  position: absolute;
  top: 12px;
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
.prod-toast-success {
  background: var(--success-bg);
  color: var(--success-text);
  border: 1px solid rgba(26,138,86,0.20);
}
.prod-toast-error {
  background: var(--danger-bg);
  color: var(--danger-text);
  border: 1px solid rgba(212,43,43,0.20);
}
.toast-fade-enter-active, .toast-fade-leave-active { transition: opacity .25s, transform .25s; }
.toast-fade-enter-from, .toast-fade-leave-to { opacity: 0; transform: translateX(-50%) translateY(-6px); }

/* ══════════════════════════════════════════════════════════════════
   TABLE VIEW
══════════════════════════════════════════════════════════════════ */
.prod-table-view {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-height: 0;
  overflow: hidden;
}

/* Top bar */
.prod-topbar {
  padding: 14px 20px 10px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-primary);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.prod-page-title {
  font-size: 16px;
  font-weight: 700;
  color: var(--text-primary);
  letter-spacing: -0.3px;
}

/* Scrollable area */
.prod-scroll {
  flex: 1;
  overflow-y: auto;
  padding: 16px 20px 24px;
}

/* Skeleton */
.prod-skeleton { display: flex; flex-direction: column; gap: 18px; }
.prod-skeleton-card { height: 82px; border-radius: var(--radius-lg); background: var(--bg-tertiary); animation: prod-pulse 1.4s ease-in-out infinite; }
.prod-skeleton-table { height: 320px; border-radius: var(--radius-lg); background: var(--bg-tertiary); animation: prod-pulse 1.4s ease-in-out infinite; }
@keyframes prod-pulse { 0%,100%{opacity:1} 50%{opacity:.45} }

/* Error state */
.prod-error-state { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 60px 0; }
.prod-error-text { font-size: 14px; font-weight: 600; color: var(--danger); }

/* Stat cards */
.prod-cards {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 18px;
}
.prod-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 14px 16px;
  box-shadow: var(--shadow-sm);
  position: relative;
  overflow: hidden;
}
.prod-card-strip {
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
  border-radius: var(--radius-lg) var(--radius-lg) 0 0;
}
.prod-card-label {
  font-size: 11px;
  color: var(--text-tertiary);
  font-weight: 500;
  margin-bottom: 6px;
  text-transform: uppercase;
  letter-spacing: .5px;
}
.prod-card-value {
  font-size: 28px;
  font-weight: 800;
  letter-spacing: -1px;
  line-height: 1;
}
.prod-card-sub {
  font-size: 11px;
  color: var(--text-tertiary);
  margin-top: 5px;
}

/* Filter + table card */
.prod-table-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  overflow: hidden;
}

/* Filter bar */
.prod-filter-bar {
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.prod-search-wrap {
  position: relative;
  flex: 1;
  min-width: 180px;
  max-width: 260px;
}
.prod-search-icon {
  position: absolute;
  left: 9px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}
.prod-search-input {
  width: 100%;
  padding: 6px 10px 6px 28px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-secondary);
  outline: none;
  transition: border-color .15s, background .15s;
}
.prod-filter-select {
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
}
.prod-date-range {
  display: flex;
  align-items: center;
  gap: 4px;
}
.prod-date-input {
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
.prod-date-sep {
  font-size: 11px;
  color: var(--text-tertiary);
}

/* Data table */
.prod-data-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}
.prod-data-table thead th {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  text-align: left;
  padding: 10px 12px;
  text-transform: uppercase;
  letter-spacing: .5px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
  position: sticky;
  top: 0;
  white-space: nowrap;
}
.prod-data-table thead th:first-child { border-radius: var(--radius) 0 0 0; }
.prod-data-table thead th:last-child  { border-radius: 0 var(--radius) 0 0; }
.prod-data-table tbody td {
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}
.prod-table-row { cursor: pointer; transition: background .1s; }
.prod-table-row:hover { background: var(--accent-bg); }
.prod-table-row:last-child td { border-bottom: none; }

/* Status dot */
.prod-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  margin: 0 auto;
}

/* Issue title/desc */
.prod-issue-title { font-weight: 600; font-size: 13px; color: var(--text-primary); }
.prod-issue-sub   { font-size: 11px; color: var(--text-tertiary); margin-top: 2px; }

/* Severity badge */
.prod-sev-badge {
  font-size: 10px;
  font-weight: 700;
  padding: 3px 8px;
  border-radius: 4px;
  white-space: nowrap;
}

/* Status badge */
.prod-status-badge {
  font-size: 11px;
  font-weight: 500;
  padding: 3px 9px;
  border-radius: 10px;
  white-space: nowrap;
}

/* Cells */
.prod-jira-id     { font-size: 12px; color: var(--text-secondary); font-family: var(--mono); }
.prod-cell-muted  { font-size: 12px; color: var(--text-tertiary); }
.prod-cell-secondary { font-size: 12px; color: var(--text-secondary); }
.prod-cell-tertiary  { font-size: 12px; color: var(--text-tertiary); }
.prod-cell-count  { font-size: 12px; font-weight: 600; color: var(--text-primary); }
.prod-cell-center { text-align: center; }

/* Assignee avatar */
.prod-avatar {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: #d93636;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 10px;
  font-weight: 600;
}

/* Action buttons */
.prod-action-btn {
  border: none;
  background: none;
  cursor: pointer;
  padding: 3px 5px;
  color: var(--text-tertiary);
  border-radius: 4px;
  transition: color .15s;
}

/* Empty cell */
.prod-empty-cell {
  padding: 48px 0;
  text-align: center;
  font-size: 13px;
  color: var(--text-tertiary);
}

/* Pagination */
.prod-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 12px 16px;
  border-top: 1px solid var(--border-light);
}
.prod-page-btn {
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
.prod-page-btn:hover:not(:disabled) { background: var(--bg-secondary); }
.prod-page-btn:disabled { opacity: .4; cursor: not-allowed; }
.prod-page-info { font-size: 12px; color: var(--text-tertiary); }

/* ══════════════════════════════════════════════════════════════════
   CHAT VIEW
══════════════════════════════════════════════════════════════════ */
.prod-chat-view {
  display: flex;
  flex-direction: column;
  flex: 1;
  overflow: hidden;
  min-height: 0;
}

/* Chat header */
.prod-chat-header {
  padding: 12px 20px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-primary);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.prod-chat-header-left {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.prod-back-btn {
  display: flex;
  align-items: center;
  gap: 5px;
  padding: 5px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--bg-secondary);
  cursor: pointer;
  font-size: 12px;
  color: var(--text-secondary);
  font-family: var(--font);
  flex-shrink: 0;
  transition: background .12s;
}
.prod-back-btn:hover { background: var(--bg-tertiary); }
.prod-header-sep {
  color: var(--border);
  flex-shrink: 0;
}
.prod-header-sev {
  font-size: 10px;
  font-weight: 700;
  padding: 2px 7px;
  border-radius: 4px;
  flex-shrink: 0;
}
.prod-header-status {
  font-size: 11px;
  font-weight: 500;
  padding: 3px 9px;
  border-radius: 10px;
  flex-shrink: 0;
}
.prod-header-title {
  font-size: 14px;
  font-weight: 700;
  color: var(--text-primary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.prod-chat-header-right {
  display: flex;
  gap: 6px;
  flex-shrink: 0;
  align-items: center;
}
.prod-status-select {
  padding: 5px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 11px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
}

/* Chat body */
.prod-chat-body {
  display: flex;
  flex: 1;
  overflow: hidden;
  min-height: 0;
}

/* Left: conversation sidebar */
.prod-conv-sidebar {
  width: 240px;
  flex-shrink: 0;
  border-right: 1px solid var(--border);
  background: var(--bg-secondary);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  min-height: 0;
}
.prod-conv-label {
  padding: 10px 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 11px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .05em;
  flex-shrink: 0;
}
.prod-conv-list {
  flex: 1;
  overflow-y: auto;
}
.prod-conv-loading, .prod-conv-empty {
  padding: 16px 14px;
  font-size: 12px;
  color: var(--text-tertiary);
}
.prod-conv-item {
  padding: 12px 14px;
  border-bottom: 1px solid var(--border-light);
  cursor: pointer;
  background: transparent;
  border-left: 3px solid transparent;
  transition: background .12s;
}
.prod-conv-item:hover { background: var(--bg-tertiary); }
.prod-conv-active {
  background: var(--bg-primary) !important;
  border-left-color: var(--accent) !important;
}
.prod-conv-item-title {
  font-size: 12px;
  font-weight: 500;
  color: var(--text-primary);
  margin-bottom: 3px;
}
.prod-conv-active .prod-conv-item-title { font-weight: 600; }
.prod-conv-item-sub {
  font-size: 11px;
  color: var(--text-tertiary);
}

/* Meta section */
.prod-meta-section {
  border-top: 1px solid var(--border);
  padding: 12px 14px;
  background: var(--bg-secondary);
  flex-shrink: 0;
}
.prod-meta-rows {
  font-size: 11px;
  color: var(--text-tertiary);
  line-height: 1.9;
}
.prod-meta-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
}
.prod-meta-val {
  color: var(--text-primary);
  font-weight: 500;
  font-size: 11px;
  text-align: right;
}
.prod-meta-val-mono {
  color: var(--text-primary);
  font-weight: 500;
  font-family: var(--mono);
  font-size: 11px;
}
.prod-meta-val-success {
  color: var(--success);
  font-weight: 500;
  font-size: 11px;
  text-align: right;
}
.prod-meta-jira-link {
  color: var(--accent);
  font-weight: 500;
  font-size: 11px;
  text-decoration: none;
  max-width: 130px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  display: inline-block;
  text-align: right;
}
.prod-meta-jira-link:hover { text-decoration: underline; }

/* Notes */
.prod-notes-section { margin-top: 10px; }
.prod-notes-header {
  font-size: 10px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .5px;
  margin-bottom: 5px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.prod-notes-saved {
  font-size: 10px;
  color: var(--success);
  font-weight: 500;
  text-transform: none;
  letter-spacing: 0;
}
.prod-notes-textarea {
  width: 100%;
  padding: 8px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 11px;
  font-family: var(--font);
  resize: none;
  height: 72px;
  color: var(--text-primary);
  background: var(--bg-primary);
  box-sizing: border-box;
  line-height: 1.6;
  transition: border-color .15s;
  outline: none;
}
.prod-notes-textarea:focus { border-color: var(--border); }

/* ══════════════════════════════════════════════════════════════════
   MODAL
══════════════════════════════════════════════════════════════════ */
.prod-modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, .45);
  z-index: 200;
  display: flex;
  align-items: center;
  justify-content: center;
}
.prod-modal-box {
  background: var(--bg-primary);
  border-radius: var(--radius-lg);
  padding: 24px;
  width: 480px;
  max-width: 92vw;
  box-shadow: 0 8px 32px rgba(0, 0, 0, .18);
  max-height: 90vh;
  overflow-y: auto;
}
.prod-modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 18px;
}
.prod-modal-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-primary);
}
.prod-modal-close {
  border: none;
  background: none;
  cursor: pointer;
  font-size: 18px;
  color: var(--text-tertiary);
  line-height: 1;
}
.prod-modal-close:hover { color: var(--text-primary); }
.prod-modal-error {
  margin-bottom: 12px;
  padding: 8px 12px;
  background: var(--danger-bg);
  color: var(--danger-text);
  border-radius: var(--radius);
  font-size: 12px;
}
.prod-modal-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.prod-form-group { display: flex; flex-direction: column; gap: 0; }
.prod-form-2col {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}
.prod-form-label {
  font-size: 12px;
  font-weight: 500;
  color: var(--text-secondary);
  display: block;
  margin-bottom: 4px;
}
.prod-form-label-hint {
  font-size: 10px;
  color: var(--text-tertiary);
  font-weight: 400;
  margin-left: 4px;
}
.prod-form-input {
  width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 13px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-secondary);
  outline: none;
  box-sizing: border-box;
  transition: border-color .15s;
}
.prod-form-mono { font-family: var(--mono); font-size: 13px; }
.prod-form-url  { padding-left: 30px; font-size: 12px; }
.prod-url-icon {
  position: absolute;
  left: 10px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}
.prod-form-select {
  padding: 7px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
}
.prod-form-textarea {
  width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-secondary);
  resize: none;
  height: 72px;
  box-sizing: border-box;
  outline: none;
  transition: border-color .15s;
  line-height: 1.6;
}
.prod-modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 4px;
}

/* ── Buttons (local aliases matching global .btn classes) ───── */
.btn {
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
.btn-primary {
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  box-shadow: 0 1px 4px rgba(224,123,57,0.30);
}
.btn-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
  box-shadow: 0 2px 8px rgba(224,123,57,0.40);
}
.btn-primary:disabled { opacity: .6; cursor: not-allowed; }
.btn-secondary {
  background: var(--bg-primary);
  color: var(--text-primary);
  border: 1px solid var(--border);
}
.btn-secondary:hover:not(:disabled) { background: var(--bg-secondary); }
.btn-secondary:disabled { opacity: .4; cursor: not-allowed; }
.btn-sm { padding: 5px 10px; font-size: 11px; }
</style>
