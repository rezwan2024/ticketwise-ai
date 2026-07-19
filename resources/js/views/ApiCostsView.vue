<template>
  <div class="ac-wrap">

    <!-- Sub-tab bar -->
    <div class="ac-tabs">
      <button :class="['ac-tab', activeTab === 'overview' && 'active']" @click="switchTab('overview')">Overview</button>
      <button :class="['ac-tab', activeTab === 'costs' && 'active']" @click="switchTab('costs')">API costs</button>
      <button :class="['ac-tab', activeTab === 'balance' && 'active']" @click="switchTab('balance')">Balance</button>
    </div>

    <!-- ── OVERVIEW ──────────────────────────────────────────────────────────── -->
    <div v-if="activeTab === 'overview'">
      <div v-if="loading" class="ac-loading">Loading…</div>
      <template v-else>

        <!-- Summary cards -->
        <div class="ac-cards">
          <div class="ac-card">
            <div class="ac-lbl">This month</div>
            <div class="ac-val mono">${{ fmtCost(d.summary.this_month_cost) }}</div>
            <div class="ac-sub">Month to date</div>
          </div>
          <div class="ac-card">
            <div class="ac-lbl">This week</div>
            <div class="ac-val mono">${{ fmtCost(d.summary.this_week_cost) }}</div>
            <div class="ac-sub">Current week</div>
          </div>
          <div class="ac-card">
            <div class="ac-lbl">Total analyses</div>
            <div class="ac-val">{{ (d.summary.total_analyses || 0).toLocaleString() }}</div>
            <div class="ac-sub mono">${{ fmtCost(d.summary.avg_per_analysis) }} avg / analysis</div>
          </div>
          <div class="ac-card">
            <div class="ac-lbl">Total tokens</div>
            <div class="ac-val">{{ fmtTokens(d.summary.total_tokens) }}</div>
            <div class="ac-sub">In {{ fmtK(d.summary.total_tokens_in) }} · Out {{ fmtK(d.summary.total_tokens_out) }}</div>
          </div>
        </div>

        <!-- Usage — last 7 days -->
        <div class="ac-section">
          <div class="ac-sec-hd">Usage — Last 7 days</div>
          <div v-if="!d.usage_history?.length" class="ac-empty">No usage data yet.</div>
          <table v-else class="ac-table">
            <thead>
              <tr>
                <th>Date</th>
                <th class="r">Analyses</th>
                <th>Model</th>
                <th class="r">Cost</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in d.usage_history" :key="r.date">
                <td class="mono-sm">{{ fmtDate(r.date) }}</td>
                <td class="r">{{ r.analyses }}</td>
                <td><span class="mdl-tag">{{ r.models || '—' }}</span></td>
                <td class="r mono-sm success-txt">+${{ fmtCost(r.cost) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- By model + By system prompt -->
        <div class="ac-row2">
          <div class="ac-section">
            <div class="ac-sec-hd">By model</div>
            <div v-if="!d.model_breakdown?.length" class="ac-empty">No data yet.</div>
            <table v-else class="ac-table">
              <thead>
                <tr>
                  <th>Model</th>
                  <th class="r">Analyses</th>
                  <th class="r">Tokens</th>
                  <th class="r">Cost</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="m in d.model_breakdown" :key="m.model">
                  <td><span class="mdl-tag">{{ m.model || 'Unknown' }}</span></td>
                  <td class="r">{{ m.analyses }}</td>
                  <td class="r mono-sm">{{ fmtK((m.tokens_in || 0) + (m.tokens_out || 0)) }}</td>
                  <td class="r mono-sm">${{ fmtCost(m.cost) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="ac-section">
            <div class="ac-sec-hd">By system prompt</div>
            <div v-if="!d.system_prompt_breakdown?.length" class="ac-empty">No data yet.</div>
            <table v-else class="ac-table">
              <thead>
                <tr>
                  <th>System prompt</th>
                  <th class="r">Analyses</th>
                  <th class="r">Tokens</th>
                  <th class="r">Cost</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in d.system_prompt_breakdown" :key="a.system_prompt_name">
                  <td>{{ a.system_prompt_name }}</td>
                  <td class="r">{{ a.analyses }}</td>
                  <td class="r mono-sm">{{ fmtK(a.tokens) }}</td>
                  <td class="r mono-sm">${{ fmtCost(a.cost) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </template>
    </div>

    <!-- ── API COSTS ─────────────────────────────────────────────────────────── -->
    <div v-else-if="activeTab === 'costs'">

      <!-- Filter bar -->
      <div class="ac-filter">
        <span class="filter-lbl">FILTER:</span>
        <div class="preset-group">
          <button v-for="p in PRESETS" :key="p.key"
                  :class="['preset-btn', preset === p.key && 'active']"
                  @click="applyPreset(p.key)">{{ p.label }}</button>
        </div>
        <template v-if="preset === 'custom'">
          <input type="date" v-model="dateFrom" class="date-inp" @change="loadCosts" />
          <span class="date-sep">–</span>
          <input type="date" v-model="dateTo" class="date-inp" @change="loadCosts" />
        </template>
        <div style="flex:1" />
        <span class="filter-lbl">Group by:</span>
        <select v-model="groupBy" class="ac-sel" @change="loadCosts">
          <option value="day">Day</option>
          <option value="week">Week</option>
          <option value="month">Month</option>
        </select>
        <select v-model="modelFilter" class="ac-sel" @change="loadCosts">
          <option value="all">All models</option>
          <option value="haiku">Haiku</option>
          <option value="sonnet">Sonnet</option>
          <option value="opus">Opus</option>
        </select>
        <button class="export-btn" @click="exportCsv">↓ Export CSV</button>
      </div>

      <div v-if="costsLoading" class="ac-loading">Loading…</div>
      <template v-else>

        <!-- Period summary cards -->
        <div class="ac-cards">
          <div class="ac-card">
            <div class="ac-lbl">Period total</div>
            <div class="ac-val mono">${{ fmtCost(cd.summary.total_cost) }}</div>
            <div class="ac-sub">{{ periodLabel }}</div>
          </div>
          <div class="ac-card">
            <div class="ac-lbl">Analyses</div>
            <div class="ac-val">{{ (cd.summary.total_analyses || 0).toLocaleString() }}</div>
            <div class="ac-sub mono">${{ fmtCost(cd.summary.avg_per_analysis) }} avg</div>
          </div>
          <div class="ac-card">
            <div class="ac-lbl">API calls</div>
            <div class="ac-val">{{ (cd.summary.total_calls || 0).toLocaleString() }}</div>
            <div class="ac-sub">Total requests</div>
          </div>
          <div class="ac-card">
            <div class="ac-lbl">Tokens used</div>
            <div class="ac-val">{{ fmtTokens(cd.summary.total_tokens) }}</div>
            <div class="ac-sub">In {{ fmtK(cd.summary.total_tokens_in) }} · Out {{ fmtK(cd.summary.total_tokens_out) }}</div>
          </div>
        </div>

        <!-- Grouped usage table -->
        <div class="ac-section">
          <div class="ac-sec-hd">Usage — {{ periodLabel }}</div>
          <div v-if="!cd.grouped?.length" class="ac-empty">No usage data for this period.</div>
          <template v-else>
            <table class="ac-table">
              <thead>
                <tr>
                  <th>{{ groupBy === 'day' ? 'Date' : groupBy === 'week' ? 'Week' : 'Month' }} ↓</th>
                  <th class="r">Analyses</th>
                  <th class="r">Input tokens</th>
                  <th class="r">Output tokens</th>
                  <th>Model</th>
                  <th class="r">Cost</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in pagedRows" :key="r.period">
                  <td class="mono-sm">{{ r.period }}</td>
                  <td class="r">{{ r.analyses }}</td>
                  <td class="r mono-sm">{{ (r.input_tokens || 0).toLocaleString() }}</td>
                  <td class="r mono-sm">{{ (r.output_tokens || 0).toLocaleString() }}</td>
                  <td><span class="mdl-tag">{{ r.models || '—' }}</span></td>
                  <td class="r mono-sm">${{ fmtCost(r.cost) }}</td>
                </tr>
              </tbody>
            </table>
            <div v-if="totalPages > 1" class="ac-pag">
              <button :disabled="costsPage <= 1" @click="costsPage--" class="pag-btn">‹ Prev</button>
              <span class="pag-info">{{ costsPage }} / {{ totalPages }}</span>
              <button :disabled="costsPage >= totalPages" @click="costsPage++" class="pag-btn">Next ›</button>
            </div>
          </template>
        </div>

      </template>
    </div>

    <!-- ── BALANCE ──────────────────────────────────────────────────────────── -->
    <div v-else-if="activeTab === 'balance'">
      <div v-if="loading" class="ac-loading">Loading…</div>
      <template v-else>

        <!-- Credit balance section -->
        <div class="ac-section">
          <div class="ac-sec-hd">Credit balance</div>

          <!-- Input row -->
          <div class="bal-input-row">
            <label class="bal-inp-label">Credits purchased ($)</label>
            <div class="bal-inp-wrap">
              <span class="bal-dollar">$</span>
              <input v-model="creditInput" type="number" min="0" step="0.01" class="bal-inp" placeholder="0.00" />
              <button class="btn-save" :disabled="savingCredit" @click="saveCredit">
                {{ savingCredit ? 'Saving…' : 'Save' }}
              </button>
            </div>
            <span v-if="creditSaved" class="bal-saved-msg">Saved</span>
          </div>

          <!-- 3 balance cards -->
          <div class="bal-cards">
            <div class="bal-card purchased">
              <div class="bal-card-label">Purchased</div>
              <div class="bal-card-val mono">${{ fmtCost2(bal.credit_purchased) }}</div>
              <div class="bal-card-sub">Total credits bought</div>
            </div>
            <div class="bal-card spent">
              <div class="bal-card-label">Total spent</div>
              <div class="bal-card-val mono">${{ fmtCost(bal.total_spent) }}</div>
              <div class="bal-card-sub">All-time API usage</div>
            </div>
            <div class="bal-card" :class="bal.remaining >= 0 ? 'available' : 'overdrawn'">
              <div class="bal-card-label">Available</div>
              <div class="bal-card-val mono" :class="bal.remaining >= 0 ? 'green-val' : 'red-val'">
                ${{ fmtCost2(Math.abs(bal.remaining)) }}
              </div>
              <div class="bal-card-sub">{{ bal.remaining >= 0 ? 'Remaining' : 'Over budget' }}</div>
            </div>
          </div>

          <!-- Progress bar (only shown when purchased > 0) -->
          <template v-if="bal.credit_purchased > 0">
            <div class="bal-bar-wrap">
              <div class="bal-bar-track">
                <div class="bal-bar-fill" :style="{ width: spentPct + '%', background: spentPct > 90 ? 'var(--danger)' : spentPct > 70 ? 'var(--warning)' : 'var(--success)' }" />
              </div>
              <span class="bal-bar-label">{{ spentPct }}% of ${{ fmtCost2(bal.credit_purchased) }} used</span>
            </div>
          </template>
        </div>

        <!-- API connection section -->
        <div class="ac-section">
          <div class="ac-sec-hd">API connection</div>
          <div class="conn-grid">

            <div class="conn-row">
              <span class="conn-label">Model in use</span>
              <span class="conn-val">
                <span class="mdl-tag">{{ MODEL_LABELS[bal.model] || bal.model }}</span>
              </span>
            </div>

            <div class="conn-row">
              <span class="conn-label">Effort level</span>
              <span class="conn-val">
                <span :class="['effort-badge', effortLevel.toLowerCase()]">{{ effortLevel }}</span>
                <span class="conn-hint">temperature: {{ bal.temperature }}</span>
              </span>
            </div>

            <div class="conn-row">
              <span class="conn-label">Prompt caching</span>
              <span class="conn-val">
                <span :class="['status-dot', bal.prompt_caching ? 'on' : 'off']" />
                {{ bal.prompt_caching ? 'Enabled' : 'Disabled' }}
              </span>
            </div>

            <div class="conn-row">
              <span class="conn-label">API key</span>
              <span class="conn-val">
                <span :class="['status-dot', bal.api_key_set ? 'on' : 'off']" />
                {{ bal.api_key_set ? 'Connected' : 'Not set — go to Settings' }}
              </span>
            </div>

          </div>
        </div>

      </template>
    </div>

  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useApi } from '../composables/useApi.js'

const { get, post } = useApi()

// ── State ──────────────────────────────────────────────────────────────────────
const activeTab    = ref('overview')
const loading      = ref(false)
const costsLoading = ref(false)

const EMPTY_SUMMARY = () => ({
  total_cost: 0, this_month_cost: 0, this_week_cost: 0,
  total_analyses: 0, total_calls: 0,
  total_tokens_in: 0, total_tokens_out: 0, total_tokens: 0,
  avg_per_analysis: 0,
})

const d = ref({
  summary: EMPTY_SUMMARY(),
  usage_history: [],
  model_breakdown: [],
  system_prompt_breakdown: [],
})

const cd = ref({
  summary: EMPTY_SUMMARY(),
  grouped: [],
})

// ── Filter state ───────────────────────────────────────────────────────────────
const PRESETS = [
  { key: '7d',         label: '7 days' },
  { key: 'this_week',  label: 'This week' },
  { key: 'this_month', label: 'This month' },
  { key: '30d',        label: 'Last 30 days' },
  { key: 'custom',     label: 'Custom' },
]
const preset      = ref('this_month')
const dateFrom    = ref('')
const dateTo      = ref('')
const groupBy     = ref('day')
const modelFilter = ref('all')

// ── Pagination ─────────────────────────────────────────────────────────────────
const costsPage = ref(1)
const PER_PAGE  = 20

const pagedRows = computed(() => {
  const s = (costsPage.value - 1) * PER_PAGE
  return (cd.value.grouped || []).slice(s, s + PER_PAGE)
})
const totalPages = computed(() =>
  Math.ceil((cd.value.grouped?.length || 0) / PER_PAGE)
)

// ── Labels ─────────────────────────────────────────────────────────────────────
const periodLabel = computed(() => ({
  '7d':        'Last 7 days',
  'this_week': 'This week',
  'this_month':'This month',
  '30d':       'Last 30 days',
  'custom':    `${dateFrom.value || '?'} – ${dateTo.value || '?'}`,
}[preset.value] ?? ''))

// ── Format helpers ─────────────────────────────────────────────────────────────
function pad2(n) { return String(n).padStart(2, '0') }
function fmtYMD(dt) { return `${dt.getFullYear()}-${pad2(dt.getMonth()+1)}-${pad2(dt.getDate())}` }

function fmtCost(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '0.0000'
  if (n < 0.0001) return n.toFixed(8)
  if (n < 0.01) return n.toFixed(6)
  if (n < 1) return n.toFixed(4)
  return n.toFixed(2)
}

function fmtTokens(n) {
  n = parseInt(n) || 0
  if (n >= 1_000_000) return (n / 1_000_000).toFixed(1) + 'M'
  if (n >= 1_000)     return (n / 1_000).toFixed(1) + 'K'
  return String(n)
}

function fmtK(n) {
  n = parseInt(n) || 0
  if (n >= 1_000_000) return (n / 1_000_000).toFixed(1) + 'M'
  if (n >= 1_000)     return Math.round(n / 1_000) + 'K'
  return String(n)
}

function fmtDate(s) {
  if (!s) return '—'
  const p = s.split('-')
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return `${months[parseInt(p[1])-1]} ${parseInt(p[2])}, ${p[0]}`
}

// ── Data loaders ───────────────────────────────────────────────────────────────
async function loadOverview() {
  loading.value = true
  try {
    const res = await get('/api-cost-log')
    if (res.success) {
      d.value = res.data
      syncCreditInput()
    }
  } finally {
    loading.value = false
  }
}

async function loadCosts() {
  if (preset.value === 'custom' && (!dateFrom.value || !dateTo.value)) return
  costsLoading.value = true
  costsPage.value = 1
  try {
    const q = new URLSearchParams({
      date_from:  dateFrom.value,
      date_to:    dateTo.value,
      group_by:   groupBy.value,
      model:      modelFilter.value,
    })
    const res = await get('/api-cost-log?' + q)
    if (res.success) cd.value = res.data
  } finally {
    costsLoading.value = false
  }
}

// ── Preset handler ─────────────────────────────────────────────────────────────
function applyPreset(key) {
  preset.value = key
  if (key === 'custom') return

  const now = new Date()
  if (key === '7d') {
    dateTo.value = fmtYMD(now)
    const a = new Date(now); a.setDate(a.getDate() - 6)
    dateFrom.value = fmtYMD(a)
  } else if (key === 'this_week') {
    const day = now.getDay()
    const mon = new Date(now); mon.setDate(now.getDate() - (day === 0 ? 6 : day - 1))
    const sun = new Date(mon); sun.setDate(mon.getDate() + 6)
    dateFrom.value = fmtYMD(mon)
    dateTo.value   = fmtYMD(sun)
  } else if (key === 'this_month') {
    dateFrom.value = `${now.getFullYear()}-${pad2(now.getMonth()+1)}-01`
    dateTo.value   = fmtYMD(new Date(now.getFullYear(), now.getMonth()+1, 0))
  } else if (key === '30d') {
    dateTo.value = fmtYMD(now)
    const a = new Date(now); a.setDate(a.getDate() - 29)
    dateFrom.value = fmtYMD(a)
  }
  loadCosts()
}

// ── Tab switch ─────────────────────────────────────────────────────────────────
function switchTab(t) {
  activeTab.value = t
  if (t === 'costs' && !cd.value.grouped?.length) {
    applyPreset(preset.value)
  }
}

// ── Export CSV ─────────────────────────────────────────────────────────────────
function exportCsv() {
  const rows = cd.value.grouped || []
  if (!rows.length) return
  const hdr   = ['Period', 'Analyses', 'Input Tokens', 'Output Tokens', 'Model', 'Cost USD']
  const lines = [
    hdr.join(','),
    ...rows.map(r => [
      r.period, r.analyses, r.input_tokens, r.output_tokens,
      `"${r.models || ''}"`, r.cost,
    ].join(',')),
  ]
  const blob = new Blob([lines.join('\n')], { type: 'text/csv' })
  const url  = URL.createObjectURL(blob)
  const a    = document.createElement('a')
  a.href     = url
  a.download = `api-costs-${preset.value}-${dateFrom.value}_${dateTo.value}.csv`
  a.click()
  URL.revokeObjectURL(url)
}

// ── Balance tab state ──────────────────────────────────────────────────────────
const EMPTY_BAL = () => ({
  credit_purchased: 0, total_spent: 0, remaining: 0,
  model: '', temperature: 0.30, prompt_caching: false, api_key_set: false,
})

const creditInput  = ref('0')
const savingCredit = ref(false)
const creditSaved  = ref(false)

const bal = computed(() => d.value.balance ?? EMPTY_BAL())

const MODEL_LABELS = {
  'claude-haiku-4-5-20251001': 'Claude Haiku 4.5',
  'claude-sonnet-4-20250514':  'Claude Sonnet 4',
  'claude-opus-4-8':           'Claude Opus 4',
}

const effortLevel = computed(() => {
  const t = parseFloat(bal.value.temperature) || 0.30
  if (t <= 0.15) return 'Low'
  if (t <= 0.50) return 'Medium'
  if (t <= 0.80) return 'High'
  return 'Max'
})

const spentPct = computed(() => {
  const p = bal.value.credit_purchased
  if (!p || p <= 0) return 0
  return Math.min(100, Math.round((bal.value.total_spent / p) * 100 * 100) / 100)
})

function fmtCost2(v) {
  const n = parseFloat(v) || 0
  return n.toFixed(2)
}

async function saveCredit() {
  savingCredit.value = true
  creditSaved.value  = false
  try {
    const res = await post('/settings', { api_credit_purchased: parseFloat(creditInput.value) || 0 })
    if (res.success) {
      creditSaved.value = true
      await loadOverview()
      setTimeout(() => { creditSaved.value = false }, 2500)
    }
  } finally {
    savingCredit.value = false
  }
}

// ── Sync balance input when overview data loads ────────────────────────────────
function syncCreditInput() {
  creditInput.value = String(d.value.balance?.credit_purchased ?? 0)
}

onMounted(loadOverview)
</script>

<style scoped>
.ac-wrap { display:flex; flex-direction:column; gap:16px; }

/* ── Sub-tabs ─────────────────────────────── */
.ac-tabs {
  display:flex;
  gap:6px;
  border-bottom:1px solid var(--border);
  padding-bottom:12px;
}
.ac-tab {
  padding:6px 18px;
  border:1px solid var(--border);
  border-radius:20px;
  background:var(--bg-primary);
  color:var(--text-secondary);
  font-size:13px;
  font-weight:500;
  cursor:pointer;
  font-family:var(--font);
  transition:all .15s;
}
.ac-tab.active {
  background:var(--accent);
  border-color:var(--accent);
  color:#fff;
  font-weight:600;
}
.ac-tab:not(.active):hover {
  border-color:var(--accent);
  color:var(--accent);
}

/* ── Summary cards ────────────────────────── */
.ac-cards {
  display:grid;
  grid-template-columns:repeat(4, 1fr);
  gap:14px;
}
.ac-card {
  background:var(--bg-primary);
  border:1px solid var(--border);
  border-radius:var(--radius-lg);
  padding:16px 20px;
  display:flex;
  flex-direction:column;
  gap:4px;
}
.ac-lbl  { font-size:12px; color:var(--text-tertiary); font-weight:500; }
.ac-val  { font-size:26px; font-weight:700; color:var(--text-primary); line-height:1.2; }
.ac-val.mono { font-family:var(--font-mono); }
.ac-sub  { font-size:11px; color:var(--text-tertiary); }

/* ── Section card ─────────────────────────── */
.ac-section {
  background:var(--bg-primary);
  border:1px solid var(--border);
  border-radius:var(--radius-lg);
  padding:20px;
  width:100%;
  max-width:none;
  box-sizing:border-box;
}
.ac-sec-hd {
  font-size:14px;
  font-weight:700;
  color:var(--text-primary);
  margin-bottom:14px;
}
.ac-row2 {
  display:grid;
  grid-template-columns:1fr 1fr;
  gap:14px;
}

/* ── Table ────────────────────────────────── */
.ac-table { width:100%; table-layout:auto; border-collapse:collapse; }
.ac-table th {
  padding:8px 12px;
  text-align:left;
  font-size:12px;
  font-weight:600;
  color:var(--text-tertiary);
  border-bottom:1px solid var(--border);
  white-space:nowrap;
}
.ac-table td {
  padding:10px 12px;
  font-size:13px;
  color:var(--text-primary);
  border-bottom:1px solid var(--border-light);
  vertical-align:middle;
}
.ac-table tbody tr:last-child td { border-bottom:none; }
.ac-table tbody tr:hover { background:var(--bg-secondary); }
.r           { text-align:right !important; }
.mono-sm     { font-family:var(--font-mono); font-size:12px; }
.success-txt { color:var(--success); font-weight:600; }

.mdl-tag {
  display:inline-block;
  padding:2px 8px;
  border-radius:4px;
  background:var(--bg-tertiary);
  font-size:11px;
  font-weight:600;
  color:var(--text-secondary);
  white-space:nowrap;
}

/* ── Filter bar ───────────────────────────── */
.ac-filter {
  display:flex;
  align-items:center;
  flex-wrap:wrap;
  gap:8px;
  background:var(--bg-primary);
  border:1px solid var(--border);
  border-radius:var(--radius-lg);
  padding:12px 16px;
}
.filter-lbl {
  font-size:11px;
  font-weight:700;
  color:var(--text-tertiary);
  letter-spacing:.04em;
  white-space:nowrap;
}
.preset-group { display:flex; gap:4px; flex-wrap:wrap; }
.preset-btn {
  padding:5px 12px;
  border:1px solid var(--border);
  border-radius:20px;
  background:var(--bg-primary);
  color:var(--text-secondary);
  font-size:12px;
  font-weight:500;
  cursor:pointer;
  font-family:var(--font);
  transition:all .15s;
}
.preset-btn:hover { border-color:var(--accent); color:var(--accent); }
.preset-btn.active {
  background:var(--accent);
  color:#fff;
  border-color:var(--accent);
  font-weight:600;
}
.date-inp {
  padding:5px 8px;
  border:1px solid var(--border);
  border-radius:var(--radius);
  font-size:12px;
  font-family:var(--font);
  color:var(--text-primary);
  background:var(--bg-primary);
  outline:none;
}
.date-inp:focus { border-color:var(--accent); }
.date-sep { font-size:12px; color:var(--text-tertiary); }
.ac-sel {
  padding:5px 8px;
  border:1px solid var(--border);
  border-radius:var(--radius);
  font-size:12px;
  font-family:var(--font);
  color:var(--text-primary);
  background:var(--bg-primary);
  cursor:pointer;
  outline:none;
}
.ac-sel:focus { border-color:var(--accent); }
.export-btn {
  padding:5px 12px;
  border:1px solid var(--border);
  border-radius:var(--radius);
  background:var(--bg-primary);
  color:var(--text-secondary);
  font-size:12px;
  font-weight:500;
  cursor:pointer;
  font-family:var(--font);
  transition:background .15s;
}
.export-btn:hover { background:var(--bg-secondary); }

/* ── Pagination ───────────────────────────── */
.ac-pag {
  display:flex;
  align-items:center;
  gap:8px;
  margin-top:14px;
  justify-content:flex-end;
}
.pag-btn {
  padding:5px 12px;
  border:1px solid var(--border);
  border-radius:var(--radius);
  background:var(--bg-primary);
  font-size:12px;
  cursor:pointer;
  font-family:var(--font);
  color:var(--text-secondary);
  transition:background .15s;
}
.pag-btn:hover:not(:disabled) { background:var(--bg-secondary); }
.pag-btn:disabled { opacity:.4; cursor:not-allowed; }
.pag-info { font-size:12px; color:var(--text-tertiary); }

/* ── Loading / empty ──────────────────────── */
.ac-loading { padding:40px; text-align:center; font-size:13px; color:var(--text-tertiary); }
.ac-empty   { padding:28px; text-align:center; font-size:13px; color:var(--text-tertiary); }

/* ── Balance tab ──────────────────────────── */
.bal-input-row {
  display:flex;
  align-items:center;
  gap:10px;
  margin-bottom:20px;
  flex-wrap:wrap;
}
.bal-inp-label {
  font-size:13px;
  font-weight:600;
  color:var(--text-secondary);
  white-space:nowrap;
}
.bal-inp-wrap {
  display:flex;
  align-items:center;
  border:1px solid var(--border);
  border-radius:var(--radius);
  overflow:hidden;
  background:var(--bg-primary);
}
.bal-dollar {
  padding:6px 8px 6px 10px;
  font-size:13px;
  font-family:var(--font-mono);
  color:var(--text-tertiary);
  background:var(--bg-secondary);
  border-right:1px solid var(--border);
}
.bal-inp {
  padding:6px 10px;
  border:none;
  outline:none;
  font-size:13px;
  font-family:var(--font-mono);
  color:var(--text-primary);
  background:var(--bg-primary);
  width:100px;
}
.bal-inp:focus { border-color:var(--accent); }
.btn-save {
  padding:6px 14px;
  background:var(--accent);
  color:#fff;
  border:none;
  font-size:12px;
  font-weight:600;
  cursor:pointer;
  font-family:var(--font);
  transition:background .15s;
}
.btn-save:hover:not(:disabled) { background:var(--accent-hover); }
.btn-save:disabled { opacity:.6; cursor:not-allowed; }
.bal-saved-msg {
  font-size:12px;
  color:var(--success);
  font-weight:600;
}

/* 3 balance cards */
.bal-cards {
  display:grid;
  grid-template-columns:repeat(3, 1fr);
  gap:14px;
  margin-bottom:18px;
}
.bal-card {
  padding:16px 20px;
  border-radius:var(--radius-lg);
  border:1px solid var(--border);
  display:flex;
  flex-direction:column;
  gap:4px;
}
.bal-card.purchased { background:var(--bg-secondary); }
.bal-card.spent     { background:var(--bg-secondary); }
.bal-card.available { background:#f0faf4; border-color:#a8d5bc; }
.bal-card.overdrawn { background:#fef2f2; border-color:#fca5a5; }
.bal-card-label { font-size:12px; color:var(--text-tertiary); font-weight:500; }
.bal-card-val   { font-size:28px; font-weight:700; color:var(--text-primary); line-height:1.2; }
.bal-card-val.mono { font-family:var(--font-mono); }
.bal-card-sub   { font-size:11px; color:var(--text-tertiary); }
.green-val { color:var(--success) !important; }
.red-val   { color:var(--danger) !important; }

/* Progress bar */
.bal-bar-wrap {
  display:flex;
  align-items:center;
  gap:12px;
}
.bal-bar-track {
  flex:1;
  height:8px;
  background:var(--bg-tertiary);
  border-radius:4px;
  overflow:hidden;
}
.bal-bar-fill {
  height:100%;
  border-radius:4px;
  transition:width .4s ease;
}
.bal-bar-label {
  font-size:12px;
  color:var(--text-tertiary);
  white-space:nowrap;
}

/* Connection grid */
.conn-grid {
  display:flex;
  flex-direction:column;
  gap:0;
}
.conn-row {
  display:flex;
  align-items:center;
  gap:16px;
  padding:12px 0;
  border-bottom:1px solid var(--border-light);
}
.conn-row:last-child { border-bottom:none; }
.conn-label {
  font-size:13px;
  font-weight:600;
  color:var(--text-secondary);
  min-width:140px;
  flex-shrink:0;
}
.conn-val {
  display:flex;
  align-items:center;
  gap:8px;
  font-size:13px;
  color:var(--text-primary);
}
.conn-hint {
  font-size:11px;
  color:var(--text-tertiary);
  font-family:var(--font-mono);
}
.effort-badge {
  display:inline-block;
  padding:2px 10px;
  border-radius:12px;
  font-size:12px;
  font-weight:600;
}
.effort-badge.low    { background:#e0f2fe; color:#0369a1; }
.effort-badge.medium { background:#fef9c3; color:#92400e; }
.effort-badge.high   { background:#fff7ed; color:#c2410c; }
.effort-badge.max    { background:#fdf4ff; color:#7e22ce; }

.status-dot {
  display:inline-block;
  width:8px; height:8px;
  border-radius:50%;
  flex-shrink:0;
}
.status-dot.on  { background:var(--success); }
.status-dot.off { background:var(--danger); }
</style>
