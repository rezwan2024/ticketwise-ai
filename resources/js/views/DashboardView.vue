<template>
  <!-- Loading skeleton -->
  <div v-if="loading" class="animate-pulse space-y-4">
    <div class="tw-grid-5">
      <div v-for="i in 5" :key="i" class="h-24 bg-bg-tertiary rounded-xl"></div>
    </div>
    <div class="tw-grid-charts">
      <div class="h-[208px] bg-bg-tertiary rounded-xl"></div>
      <div class="h-[208px] bg-bg-tertiary rounded-xl"></div>
    </div>
    <div class="h-[260px] bg-bg-tertiary rounded-xl"></div>
  </div>

  <!-- Error state -->
  <div v-else-if="error" class="flex flex-col items-center justify-center py-16 text-center">
    <svg class="mb-3" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="1.5">
      <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
    </svg>
    <div class="text-[14px] font-semibold text-text-primary mb-1">Failed to load dashboard</div>
    <div class="text-[12px] text-text-tertiary mb-4">{{ error }}</div>
    <button
      @click="load"
      class="text-[12px] font-medium px-4 py-2 bg-accent text-white rounded-lg hover:bg-accent-hover transition-colors"
    >Retry</button>
  </div>

  <!-- Dashboard content -->
  <template v-else>

    <!-- ── 5 KPI metric cards ─────────────────────────────────────── -->
    <div class="tw-grid-5 mb-5">
      <MetricCard
        v-for="kpi in data.kpi"
        :key="kpi.key"
        :label="kpi.label"
        :value="kpi.value"
        :target-label="kpi.target_label"
        :status="kpi.status"
      />
    </div>

    <!-- ── Charts row: bar chart (1.5fr) + donut (1fr) ───────────── -->
    <div class="tw-grid-charts mb-5">

      <!-- Bar chart — 7-day ticket volume -->
      <div class="tw-card">
        <div class="flex justify-between items-center mb-[14px]">
          <span class="text-[14px] font-bold tracking-[-0.2px] text-text-primary">Ticket volume — last 7 days</span>
          <span class="text-[11px] text-text-tertiary">{{ data.week_label }}</span>
        </div>
        <!-- Bars -->
        <div class="flex items-end gap-[6px] h-[120px] px-1">
          <div
            v-for="(day, idx) in data.volume"
            :key="day.date"
            class="flex-1 rounded-t-[4px] transition-all duration-300 hover:opacity-75 min-w-0 cursor-default"
            :style="barStyle(day, idx)"
            :title="`${day.label}: ${day.count} ticket${day.count !== 1 ? 's' : ''}`"
          ></div>
        </div>
        <!-- Day labels -->
        <div class="flex gap-[6px] pt-[6px] px-1">
          <span
            v-for="day in data.volume"
            :key="day.date + '-lbl'"
            class="flex-1 text-center text-[10px] text-text-tertiary"
          >{{ day.label }}</span>
        </div>
      </div>

      <!-- Donut chart — ticket categories -->
      <div class="tw-card">
        <div class="flex justify-between items-center mb-[14px]">
          <span class="text-[14px] font-bold tracking-[-0.2px] text-text-primary">Ticket categories</span>
        </div>
        <!-- Donut ring — conic-gradient matches prototype exactly -->
        <div
          class="w-[100px] h-[100px] rounded-full flex items-center justify-center mx-auto mb-3"
          :style="{ background: donutGradient }"
        >
          <div class="w-[60px] h-[60px] rounded-full bg-bg-primary"></div>
        </div>
        <!-- Legend -->
        <div class="flex flex-col gap-[6px]">
          <div
            v-for="cat in data.categories"
            :key="cat.label"
            class="flex items-center gap-2 text-[12px] text-text-secondary"
          >
            <span
              class="w-[10px] h-[10px] rounded-[2px] shrink-0"
              :style="{ background: cat.color }"
            ></span>
            {{ cat.label }} — {{ cat.pct }}%
          </div>
          <div v-if="!data.categories.length" class="text-[12px] text-text-tertiary text-center py-2">
            No tickets yet
          </div>
        </div>
      </div>
    </div>

    <!-- ── Recent tickets table ───────────────────────────────────── -->
    <div class="tw-card">
      <div class="flex justify-between items-center mb-[14px]">
        <span class="text-[14px] font-bold tracking-[-0.2px] text-text-primary">Recent tickets</span>
        <router-link
          to="/tickets"
          class="text-[12px] font-medium px-3 py-[5px] bg-bg-secondary border border-border text-text-secondary rounded-[7px] hover:bg-bg-tertiary transition-colors no-underline"
        >View all</router-link>
      </div>

      <table class="w-full" style="border-collapse: separate; border-spacing: 0; font-size: 14px;">
        <thead>
          <tr>
            <th class="col-avatar"></th>
            <th class="col-th">Subject</th>
            <th class="col-th">Priority</th>
            <th class="col-th">Status</th>
            <th class="col-th">AI score</th>
            <th class="col-th">Category</th>
            <th class="col-th">Updated</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="ticket in data.recent_tickets"
            :key="ticket.id"
            class="col-row"
            @click="router.push(`/tickets/${ticket.id}`)"
          >
            <td class="col-td" style="width:40px">
              <div
                class="w-[30px] h-[30px] rounded-full flex items-center justify-center text-white text-[11px] font-bold shrink-0"
                :style="{ background: avatarColor(ticket.customer_name) }"
              >{{ initials(ticket.customer_name) }}</div>
            </td>
            <td class="col-td">
              <div class="font-semibold text-[13px] text-text-primary leading-tight">{{ ticket.title }}</div>
              <div class="text-[11px] text-text-tertiary font-mono mt-0.5">#{{ ticket.freescout_id }}</div>
            </td>
            <td class="col-td">
              <span :class="priorityClass(ticket.priority)">{{ ticket.priority }}</span>
            </td>
            <td class="col-td">
              <span class="flex items-center gap-[5px] text-[12px] text-text-secondary">
                <span :class="statusDotClass(ticket.status)"></span>{{ ticket.status }}
              </span>
            </td>
            <td class="col-td">
              <span
                v-if="ticket.ai_score !== null"
                class="inline-block text-[11px] font-semibold px-[7px] py-[2px] rounded-full"
                style="background: var(--purple-bg); color: var(--purple-text);"
              >{{ ticket.ai_score }}%</span>
              <span v-else class="text-text-tertiary">—</span>
            </td>
            <td class="col-td text-[13px] text-text-secondary">{{ ticket.category || '—' }}</td>
            <td class="col-td text-[12px] text-text-tertiary">{{ timeAgo(ticket.updated_at) }}</td>
          </tr>

          <!-- Empty state -->
          <tr v-if="!data.recent_tickets.length">
            <td colspan="7" class="text-center text-text-tertiary py-10 text-[13px]">
              No tickets yet. Add your first ticket to get started.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

  </template>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useApi } from '../composables/useApi.js'
import MetricCard from '../components/MetricCard.vue'

const router = useRouter()
const api    = useApi()

const loading = ref(true)
const error   = ref(null)
const data    = ref({
  kpi:            [],
  volume:         [],
  categories:     [],
  recent_tickets: [],
  week_label:     '',
})

async function load() {
  loading.value = true
  error.value   = null
  const res = await api.get('dashboard/summary')
  if (res.success) {
    data.value = res.data
  } else {
    error.value = res.message || 'Could not load dashboard data.'
  }
  loading.value = false
}

onMounted(load)

// ── Bar chart ──────────────────────────────────────────────────────────────

const maxCount = computed(() => {
  const counts = (data.value.volume || []).map(d => d.count)
  return Math.max(...counts, 1)
})

function barStyle(day, idx) {
  const vol      = data.value.volume || []
  const todayIdx = vol.findIndex(d => d.is_today)
  const heightPct = day.count > 0
    ? Math.max((day.count / maxCount.value) * 100, 8)
    : 2

  // Days after today haven't happened yet — use a very faint accent
  if (todayIdx !== -1 && idx > todayIdx) {
    return { height: heightPct + '%', background: 'rgba(224,123,57,0.2)' }
  }
  return { height: heightPct + '%', background: 'var(--accent)' }
}

// ── Donut chart ────────────────────────────────────────────────────────────

const donutGradient = computed(() => {
  const cats = data.value.categories || []
  if (!cats.length) return 'var(--border-light)'

  let pos = 0
  const parts = []
  cats.forEach(cat => {
    const start = pos
    pos = Math.min(pos + cat.pct, 100)
    parts.push(`${cat.color} ${start}% ${pos}%`)
  })
  // Fill any rounding gap to prevent a transparent sliver
  if (pos < 100) {
    parts.push(`${cats[cats.length - 1].color} ${pos}% 100%`)
  }
  return `conic-gradient(${parts.join(', ')})`
})

// ── Table helpers ──────────────────────────────────────────────────────────

function initials(name) {
  if (!name) return '?'
  return name.trim().split(/\s+/).map(w => (w[0] ?? '').toUpperCase()).slice(0, 2).join('')
}

const AVATAR_COLORS = ['#185FA5', '#6c5ce7', '#1a9e6f', '#c48a12', '#d93636', '#E07B39', '#8B5CF6']
function avatarColor(name) {
  if (!name) return '#9C8878'
  let h = 0
  for (let i = 0; i < name.length; i++) h = name.charCodeAt(i) + ((h << 5) - h)
  return AVATAR_COLORS[Math.abs(h) % AVATAR_COLORS.length]
}

function priorityClass(p) {
  const base = 'inline-flex items-center text-[11px] font-semibold px-[7px] py-[2px] rounded-full'
  const map = {
    urgent: `${base} bg-[var(--danger-bg)]  text-[var(--danger-text)]`,
    high:   `${base} bg-[var(--warning-bg)] text-[var(--warning-text)]`,
    medium: `${base} bg-[var(--accent-bg)]  text-[var(--accent)]`,
    low:    `${base} bg-bg-tertiary         text-text-tertiary`,
  }
  return map[(p || '').toLowerCase()] ?? map.low
}

function statusDotClass(s) {
  const base = 'inline-block w-[7px] h-[7px] rounded-full shrink-0'
  const map = {
    Open:     `${base} bg-success`,
    Pending:  `${base} bg-warning`,
    Resolved: `${base} bg-text-tertiary`,
    Closed:   `${base} bg-border`,
  }
  return map[s] ?? `${base} bg-border`
}

function timeAgo(dateStr) {
  if (!dateStr) return '—'
  const diff = Math.floor((Date.now() - new Date(dateStr).getTime()) / 1000)
  if (diff < 60)      return 'just now'
  if (diff < 3_600)   return `${Math.floor(diff / 60)}m ago`
  if (diff < 86_400)  return `${Math.floor(diff / 3_600)}h ago`
  if (diff < 604_800) return `${Math.floor(diff / 86_400)}d ago`
  return new Date(dateStr).toLocaleDateString()
}
</script>

<style scoped>
/* Table header cells */
.col-avatar {
  width: 40px;
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  padding: 10px 12px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
}
.col-avatar:first-child { border-radius: var(--radius) 0 0 0; }
.col-th {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  text-align: left;
  padding: 10px 12px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
  white-space: nowrap;
}
.col-th:last-child { border-radius: 0 var(--radius) 0 0; }

/* Table body cells */
.col-td {
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  vertical-align: middle;
}
.col-row {
  cursor: pointer;
  transition: background 0.1s;
}
.col-row:hover { background: var(--accent-bg); }
.col-row:last-child .col-td { border-bottom: none; }
</style>
