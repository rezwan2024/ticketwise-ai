<template>
  <div>

    <!-- ── Toast ─────────────────────────────────────────────────────────────── -->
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
        {{ toast.message }}
      </div>
    </Transition>

    <!-- ── Loading ────────────────────────────────────────────────────────────── -->
    <div v-if="loading" class="animate-pulse space-y-4">
      <div class="grid gap-3" style="grid-template-columns:repeat(4,1fr);">
        <div v-for="i in 4" :key="i" class="h-20 rounded-xl bg-[var(--bg-tertiary)]"></div>
      </div>
      <div class="h-96 rounded-xl bg-[var(--bg-tertiary)]"></div>
    </div>

    <!-- ── Error ──────────────────────────────────────────────────────────────── -->
    <div v-else-if="error" class="flex flex-col items-center justify-center py-16 text-center">
      <div style="font-size:14px;font-weight:600;color:var(--danger);" class="mb-2">{{ error }}</div>
      <button @click="load" class="qa-btn-primary">Retry</button>
    </div>

    <!-- ── Page content ───────────────────────────────────────────────────────── -->
    <template v-else>

      <!-- ── Automation notice ──────────────────────────────────────────────── -->
      <div style="display:flex;align-items:flex-start;gap:12px;background:var(--purple-bg);border:1px solid var(--purple);border-radius:12px;padding:13px 16px;margin-bottom:18px;">
        <div style="width:32px;height:32px;border-radius:8px;background:var(--purple);display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2z"/><path d="M12 6v6l4 2"/></svg>
        </div>
        <div>
          <div style="font-size:13px;font-weight:700;color:var(--purple-text);margin-bottom:3px;">Fully automated by AI — no manual action needed</div>
          <div style="font-size:12px;color:var(--purple-text);line-height:1.6;">
            QA reviews are generated automatically by the <strong>QA Reviewer</strong> system prompt whenever a ticket in <strong>Ticket Log</strong> has its status set to <em>Completed</em>. To manually trigger a review, go to <strong>Ticket Log</strong> and click the <strong>QA</strong> button on any row.
          </div>
        </div>
      </div>

      <!-- ── 5 Metric cards ────────────────────────────────────────────────────── -->
      <div class="qa-metrics-row" style="margin-bottom:18px;">

        <div class="qa-metric-card qa-metric-neutral">
          <div class="qa-metric-label">Reviewed this week</div>
          <div class="qa-metric-value">{{ metrics.reviewed_this_week }}</div>
          <div class="qa-metric-target">Last week: —</div>
        </div>

        <div class="qa-metric-card" :class="metrics.avg_qa_score >= 80 ? 'qa-metric-on-track' : 'qa-metric-off-track'">
          <div class="qa-metric-label">Avg QA score</div>
          <div class="qa-metric-value" :style="`color:${metrics.avg_qa_score >= 80 ? 'var(--success)' : 'var(--warning)'}`">{{ metrics.avg_qa_score || '—' }}</div>
          <div class="qa-metric-target">Target ≥ 80 <span :style="`color:${metrics.avg_qa_score >= 80 ? 'var(--success)' : 'var(--danger)'}`">{{ metrics.avg_qa_score >= 80 ? '✓' : '✗' }}</span></div>
        </div>

        <div class="qa-metric-card" :class="metrics.action_required > 0 ? 'qa-metric-off-track' : 'qa-metric-on-track'">
          <div class="qa-metric-label">Action required</div>
          <div class="qa-metric-value" :style="`color:${metrics.action_required > 0 ? 'var(--danger)' : 'var(--success)'}`">{{ metrics.action_required }}</div>
          <div class="qa-metric-target">Score &lt; 50 <span :style="`color:${metrics.action_required > 0 ? 'var(--danger)' : 'var(--success)'}`">{{ metrics.action_required > 0 ? '✗' : '✓' }}</span></div>
        </div>

        <div class="qa-metric-card qa-metric-neutral">
          <div class="qa-metric-label">CSAT avg</div>
          <div class="qa-metric-value">—</div>
          <div class="qa-metric-target">Target ≥ 3.5</div>
        </div>

        <div class="qa-metric-card" :class="metrics.kb_usage_rate >= 70 ? 'qa-metric-on-track' : 'qa-metric-off-track'">
          <div class="qa-metric-label">KB usage rate</div>
          <div class="qa-metric-value" :style="`color:${metrics.kb_usage_rate >= 70 ? 'var(--success)' : 'var(--danger)'}`">{{ metrics.kb_usage_rate ? metrics.kb_usage_rate + '%' : '—' }}</div>
          <div class="qa-metric-target">Target ≥ 70% <span :style="`color:${metrics.kb_usage_rate >= 70 ? 'var(--success)' : 'var(--danger)'}`">{{ metrics.kb_usage_rate >= 70 ? '✓' : '✗' }}</span></div>
        </div>

      </div>

      <!-- ── Table card ─────────────────────────────────────────────────────── -->
      <div style="background:var(--bg-primary);border:1px solid var(--border-light);border-radius:12px;overflow:hidden;box-shadow:0 1px 3px rgba(26,16,8,0.06);">

        <!-- Filter bar -->
        <div style="padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:var(--bg-secondary);">

          <!-- Search -->
          <div style="position:relative;min-width:200px;max-width:280px;flex:1;">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2"
              style="position:absolute;left:9px;top:50%;transform:translateY(-50%);pointer-events:none;">
              <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input
              v-model="filters.search"
              type="text"
              placeholder="Search ticket, ID..."
              class="qa-filter-input"
              style="padding-left:28px;"
            >
          </div>

          <!-- Status filter -->
          <select v-model="filters.status" class="qa-filter-select" @change="() => { page = 1; load() }">
            <option value="">All statuses</option>
            <option value="action">Action required</option>
            <option value="needs">Needs review</option>
            <option value="good">Good</option>
            <option value="ack">Acknowledged</option>
          </select>

          <!-- Category -->
          <select v-model="filters.category" class="qa-filter-select">
            <option value="">All categories</option>
            <option>Bug</option>
            <option>How-to</option>
            <option>Config</option>
            <option>Integration</option>
            <option>App</option>
            <option>General</option>
          </select>

          <!-- Date quick filters -->
          <div style="display:flex;border:1px solid var(--border);border-radius:6px;overflow:hidden;flex-shrink:0;">
            <button
              v-for="r in dateRanges"
              :key="r.value"
              @click="setDateRange(r.value)"
              :style="`padding:5px 12px;font-size:11px;font-weight:500;border:none;cursor:pointer;font-family:inherit;${filters.range === r.value ? 'background:var(--accent);color:#fff;' : 'background:var(--bg-primary);color:var(--text-secondary);'}${r.value !== 'week' ? 'border-left:1px solid var(--border);' : ''}`"
            >{{ r.label }}</button>
          </div>

          <!-- Custom date range -->
          <input v-model="filters.date_from" type="date" class="qa-filter-date">
          <span style="font-size:11px;color:var(--text-tertiary);">to</span>
          <input v-model="filters.date_to" type="date" class="qa-filter-date">

          <!-- Reset -->
          <button class="qa-btn-secondary" style="margin-left:auto;" @click="resetFilters">Reset</button>

        </div>

        <!-- Table -->
        <div style="overflow-x:auto;">
          <table class="qa-table">
            <thead>
              <tr>
                <th style="width:36px;"><input type="checkbox"></th>
                <th>Ticket</th>
                <th>Subject</th>
                <th style="width:90px;">Category</th>
                <th style="width:70px;text-align:center;">QA Score</th>
                <th style="width:58px;text-align:center;">Tone</th>
                <th style="width:72px;text-align:center;">Complete</th>
                <th style="width:60px;text-align:center;">CSAT</th>
                <th style="width:80px;">Reviewed</th>
                <th style="width:110px;">Status</th>
                <th style="width:44px;text-align:center;"></th>
              </tr>
            </thead>
            <tbody>

              <!-- Empty state -->
              <tr v-if="!reviews.length">
                <td colspan="11" style="text-align:center;padding:48px;color:var(--text-tertiary);font-size:13px;">
                  No QA reviews match the current filters. Go to <strong>Ticket Log</strong> and click <strong>QA</strong> on a row to trigger a review.
                </td>
              </tr>

              <template v-for="review in reviews" :key="review.id">
                <!-- Data row -->
                <tr
                  @click="toggleExpand(review.id)"
                  style="cursor:pointer;"
                  :style="expandedId === review.id ? 'background:var(--accent-light);' : ''"
                >
                  <td onclick="event.stopPropagation()"><input type="checkbox" @click.stop></td>
                  <td style="font-family:var(--font-mono);font-size:12px;font-weight:600;color:var(--text-secondary);white-space:nowrap;">
                    #{{ review.freescout_id || review.ticket_log_id }}
                  </td>
                  <td>
                    <div style="font-weight:500;font-size:13px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ review.title || '—' }}</div>
                    <div style="font-size:11px;color:var(--text-tertiary);margin-top:1px;">{{ review.replies_count }} replies · {{ review.csat_score || '—' }} CSAT · {{ formatDate(review.reviewed_at) }}</div>
                  </td>
                  <td><span class="qa-cat-badge">{{ review.category || '—' }}</span></td>
                  <td style="text-align:center;">
                    <div class="qa-score-circle" :style="`border-color:${scoreColor(review.overall_score)};`">
                      <span :style="`font-size:13px;font-weight:700;color:${scoreColor(review.overall_score)};`">{{ review.overall_score }}</span>
                    </div>
                  </td>
                  <td style="text-align:center;font-size:12px;font-weight:600;" :style="`color:${scoreColor(review.score_tone)};`">{{ review.score_tone }}</td>
                  <td style="text-align:center;font-size:12px;font-weight:600;" :style="`color:${scoreColor(review.score_completeness)};`">{{ review.score_completeness }}</td>
                  <td style="text-align:center;font-size:12px;">{{ review.csat_score || '—' }}</td>
                  <td style="font-size:12px;color:var(--text-tertiary);white-space:nowrap;">{{ formatDate(review.reviewed_at) }}</td>
                  <td><span class="qa-status-badge" :class="'qa-status-' + review.status">{{ statusLabel(review.status) }}</span></td>
                  <td style="text-align:center;" @click.stop>
                    <button class="qa-del-btn" @click="deleteReview(review)" title="Delete review">
                      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                    </button>
                  </td>
                </tr>

                <!-- Coaching expand row -->
                <tr v-if="expandedId === review.id" class="qa-expand-row">
                  <td colspan="11" style="padding:0;">
                    <div class="qa-coaching-wrap">

                      <!-- Score breakdown + verdict -->
                      <div style="display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:16px;">
                        <div v-for="sf in scoreFields(review)" :key="sf.label" class="qa-score-card">
                          <div style="font-size:22px;font-weight:800;letter-spacing:-1px;" :style="`color:${scoreColor(sf.val)};`">{{ sf.val }}</div>
                          <div style="font-size:11px;color:var(--text-tertiary);margin-top:3px;">{{ sf.label }}</div>
                        </div>
                      </div>

                      <!-- Verdict -->
                      <div v-if="review.coaching?.verdict || review.coaching?.what_well" style="margin-bottom:16px;">
                        <div
                          :style="`background:${verdictBg(review.overall_score)};border-left:3px solid ${verdictColor(review.overall_score)};border-radius:0 8px 8px 0;padding:12px 16px;`"
                        >
                          <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;" :style="`color:${verdictColor(review.overall_score)};`">QA Reviewer Verdict</div>
                          <div style="font-size:13px;color:var(--text-secondary);line-height:1.7;">{{ review.coaching.verdict }}</div>
                        </div>
                      </div>

                      <!-- 4 coaching sections -->
                      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;" v-if="hasCoaching(review)">
                        <div v-for="sec in coachingSections(review)" :key="sec.key" :style="`background:var(--bg-primary);border:1px solid ${sec.border};border-radius:12px;overflow:hidden;`">
                          <div :style="`padding:12px 16px;background:${sec.bg};border-bottom:1px solid ${sec.border};display:flex;align-items:center;gap:8px;`">
                            <span style="font-size:16px;">{{ sec.icon }}</span>
                            <span style="font-size:12px;font-weight:700;" :style="`color:${sec.color};`">{{ sec.label }}</span>
                          </div>
                          <div style="padding:14px 16px;font-size:13px;color:var(--text-secondary);line-height:1.75;">{{ sec.content }}</div>
                        </div>
                      </div>

                    </div>
                  </td>
                </tr>
              </template>

            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-top:1px solid var(--border-light);background:var(--bg-secondary);">
          <div style="font-size:12px;color:var(--text-tertiary);">
            {{ paginationInfo }}
          </div>
          <div style="display:flex;align-items:center;gap:4px;">
            <button class="qa-page-btn" :disabled="page <= 1" @click="page--">← Prev</button>
            <button
              v-for="p in totalPages"
              :key="p"
              class="qa-page-btn"
              :class="{ 'qa-page-active': p === page }"
              @click="page = p"
            >{{ p }}</button>
            <button class="qa-page-btn" :disabled="page >= totalPages" @click="page++">Next →</button>
          </div>
        </div>

      </div><!-- /table card -->

    </template>


  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import { useApi } from '../composables/useApi.js'

const api = useApi()

// ── State ─────────────────────────────────────────────────────────────────────

const loading = ref(true)
const error   = ref('')
const reviews = ref([])
const metrics = ref({ reviewed_this_week: 0, avg_qa_score: 0, action_required: 0, kb_usage_rate: 0 })
const page      = ref(1)
const total     = ref(0)
const perPage   = ref(20)
const expandedId = ref(null)

const toast = reactive({ show: false, message: '', type: 'success' })
let toastTimer = null

const filters = reactive({
  search: '',
  status: '',
  category: '',
  date_from: '',
  date_to: '',
  range: 'week',
})

const dateRanges = [
  { label: 'Last week', value: 'week' },
  { label: 'This month', value: 'month' },
  { label: 'All time', value: 'all' },
]


// ── Computed ──────────────────────────────────────────────────────────────────

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))

const paginationInfo = computed(() => {
  if (!total.value) return 'No results'
  const from = (page.value - 1) * perPage.value + 1
  const to   = Math.min(page.value * perPage.value, total.value)
  return `Showing ${from}–${to} of ${total.value}`
})

// ── Watchers ──────────────────────────────────────────────────────────────────

let searchTimer = null
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { page.value = 1; load() }, 300)
})

watch([() => filters.category, () => filters.date_from, () => filters.date_to], () => {
  page.value = 1; load()
})

watch(page, load)

// ── Lifecycle ─────────────────────────────────────────────────────────────────

onMounted(() => {
  setDateRange('week')
})

// ── Data loading ──────────────────────────────────────────────────────────────

async function load() {
  error.value = ''
  try {
    const params = new URLSearchParams({ page: page.value })
    if (filters.search)    params.append('search',    filters.search)
    if (filters.status)    params.append('status',    filters.status)
    if (filters.category)  params.append('category',  filters.category)
    if (filters.date_from) params.append('date_from', filters.date_from)
    if (filters.date_to)   params.append('date_to',   filters.date_to)

    const res = await api.get(`/qa-reviews?${params}`)
    // WP Pillar envelope: { success, data: { data, total, metrics, ... }, message }
    const body    = res.data ?? {}
    reviews.value = body.data     ?? []
    metrics.value = body.metrics  ?? metrics.value
    total.value   = body.total    ?? 0
    perPage.value = body.per_page ?? 20
  } catch (e) {
    error.value = e.message || 'Could not load QA reviews.'
  } finally {
    loading.value = false
  }
}

// ── Date range ────────────────────────────────────────────────────────────────

function setDateRange(range) {
  filters.range = range
  const now = new Date()
  if (range === 'week') {
    const dow   = now.getDay()
    const mon   = new Date(now); mon.setDate(now.getDate() - (dow === 0 ? 6 : dow - 1))
    filters.date_from = mon.toISOString().slice(0, 10)
    filters.date_to   = now.toISOString().slice(0, 10)
  } else if (range === 'month') {
    filters.date_from = now.toISOString().slice(0, 7) + '-01'
    filters.date_to   = now.toISOString().slice(0, 10)
  } else {
    filters.date_from = ''
    filters.date_to   = ''
  }
  page.value = 1
  load()
}

function resetFilters() {
  filters.search = ''
  filters.status = ''
  filters.category = ''
  setDateRange('week')
}

// ── Row expand ────────────────────────────────────────────────────────────────

function toggleExpand(id) {
  expandedId.value = expandedId.value === id ? null : id
}

// ── Delete ────────────────────────────────────────────────────────────────────

async function deleteReview(review) {
  if (!window.confirm(`Delete QA review for ticket #${review.freescout_id || review.ticket_log_id}?`)) return
  try {
    await api.del(`/qa-reviews/${review.id}`)
    showToast('QA review deleted.', 'success')
    load()
  } catch (e) {
    showToast(e.message || 'Could not delete review.', 'error')
  }
}


// ── Helpers ───────────────────────────────────────────────────────────────────

function scoreColor(score) {
  if (score >= 80) return 'var(--success)'
  if (score >= 60) return 'var(--warning)'
  return 'var(--danger)'
}

function verdictColor(score) {
  if (score >= 80) return 'var(--success)'
  if (score >= 60) return 'var(--purple)'
  return 'var(--danger)'
}

function verdictBg(score) {
  if (score >= 80) return 'var(--success-bg)'
  if (score >= 60) return 'var(--purple-bg)'
  return '#fce8e8'
}

function scoreFields(r) {
  return [
    { label: 'Tone',         val: r.score_tone },
    { label: 'Completeness', val: r.score_completeness },
    { label: 'Speed',        val: r.score_speed },
    { label: 'KB usage',     val: r.score_kb_usage },
    { label: 'Efficiency',   val: r.score_efficiency },
  ]
}

function hasCoaching(r) {
  return r.coaching && (r.coaching.what_well || r.coaching.mistake || r.coaching.improve || r.coaching.how_handle)
}

function coachingSections(r) {
  return [
    { key: 'what_well',  icon: '✅', label: 'What I did well',                color: 'var(--success)', bg: 'var(--success-bg)', border: 'rgba(26,138,86,0.2)',  content: r.coaching?.what_well  || '' },
    { key: 'mistake',    icon: '⚠️', label: 'What was my mistake',            color: 'var(--danger)',  bg: 'var(--danger-bg)',  border: 'rgba(212,43,43,0.2)',  content: r.coaching?.mistake    || '' },
    { key: 'improve',    icon: '📈', label: 'What I need to improve',         color: 'var(--warning)', bg: 'var(--warning-bg)', border: 'rgba(184,110,10,0.2)', content: r.coaching?.improve    || '' },
    { key: 'how_handle', icon: '🎯', label: 'How I should handle this ticket', color: 'var(--purple)',  bg: 'var(--purple-bg)',  border: 'rgba(139,92,246,0.2)', content: r.coaching?.how_handle || '' },
  ].filter(s => s.content)
}

function statusLabel(status) {
  return {
    action: 'Action required',
    needs:  'Needs review',
    good:   'Good',
    ack:    '✓ Acknowledged',
  }[status] ?? status
}

function formatDate(dt) {
  if (!dt) return '—'
  return dt.slice(0, 10)
}

function showToast(message, type = 'success') {
  clearTimeout(toastTimer)
  toast.message = message
  toast.type    = type
  toast.show    = true
  toastTimer    = setTimeout(() => { toast.show = false }, 4000)
}
</script>

<style scoped>
/* ── Metric cards ─────────────────────────────────────────────── */
.qa-metrics-row {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 12px;
}

.qa-metric-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: 12px;
  padding: 16px 18px;
  box-shadow: 0 1px 3px rgba(26,16,8,0.06);
  position: relative;
  overflow: hidden;
  min-width: 0;
}

.qa-metric-card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
}

.qa-metric-on-track::before  { background: var(--success); }
.qa-metric-off-track::before { background: var(--danger); }
.qa-metric-neutral::before   { background: var(--border); }

.qa-metric-label  { font-size: 13px; font-weight: 500; color: var(--text-secondary); margin-bottom: 6px; }
.qa-metric-value  { font-size: 30px; font-weight: 800; letter-spacing: -1px; color: var(--text-primary); line-height: 1.1; }
.qa-metric-target { font-size: 11px; color: var(--text-tertiary); margin-top: 4px; }

.qa-table {
  width: 100%;
  border-collapse: collapse;
}
.qa-table th {
  padding: 10px 12px;
  font-size: 11px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .4px;
  text-align: left;
  background: var(--bg-secondary);
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}
.qa-table td {
  padding: 10px 12px;
  border-bottom: 1px solid var(--border-light);
  vertical-align: middle;
}
.qa-table tbody tr:hover { background: var(--bg-secondary); }
.qa-table tbody tr:last-child td { border-bottom: none; }

.qa-score-circle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  border: 2px solid;
}

.qa-cat-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 500;
  padding: 2px 8px;
  border-radius: 4px;
  background: var(--bg-tertiary);
  color: var(--text-secondary);
}

.qa-status-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 4px;
}
.qa-status-action { background: #fce8e8; color: var(--danger); }
.qa-status-needs  { background: var(--warning-bg); color: var(--warning-text); }
.qa-status-good   { background: var(--success-bg); color: var(--success-text); }

.qa-del-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--bg-primary);
  color: var(--text-tertiary);
  cursor: pointer;
  transition: all .15s;
}
.qa-del-btn:hover { border-color: var(--danger); color: var(--danger); background: #fce8e8; }

/* Coaching expand */
.qa-expand-row td { background: var(--accent-light); }
.qa-coaching-wrap { padding: 20px 16px; }

.qa-score-card {
  text-align: center;
  padding: 12px 8px;
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: 8px;
  box-shadow: 0 1px 2px rgba(26,16,8,0.04);
}

/* Filter controls */
.qa-filter-input,
.qa-filter-select,
.qa-filter-date {
  height: 32px;
  padding: 0 10px;
  border: 1px solid var(--border);
  border-radius: 6px;
  font-size: 12px;
  font-family: inherit;
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
}
.qa-filter-input:focus,
.qa-filter-select:focus,
.qa-filter-date:focus { border-color: var(--accent); }
.qa-filter-input { width: 100%; }

/* Buttons */
.qa-btn-primary {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 14px;
  background: var(--accent);
  color: #fff;
  border: none;
  border-radius: 8px;
  font-size: 12px;
  font-family: inherit;
  font-weight: 600;
  cursor: pointer;
  transition: background .15s;
}
.qa-btn-primary:hover:not(:disabled) { background: var(--accent-hover); }
.qa-btn-primary:disabled { opacity: 0.6; cursor: not-allowed; }

.qa-btn-secondary {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 14px;
  background: var(--bg-primary);
  color: var(--text-secondary);
  border: 1px solid var(--border);
  border-radius: 8px;
  font-size: 12px;
  font-family: inherit;
  cursor: pointer;
  transition: all .15s;
}
.qa-btn-secondary:hover { border-color: var(--text-tertiary); }

/* Pagination */
.qa-page-btn {
  padding: 4px 10px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--bg-primary);
  font-size: 12px;
  font-family: inherit;
  color: var(--text-secondary);
  cursor: pointer;
}
.qa-page-btn:disabled { opacity: 0.4; cursor: not-allowed; }
.qa-page-active { background: var(--accent); color: #fff; border-color: var(--accent); }


@keyframes spin { to { transform: rotate(360deg); } }

.banner-fade-enter-active, .banner-fade-leave-active { transition: opacity .3s; }
.banner-fade-enter-from, .banner-fade-leave-to { opacity: 0; }
</style>
