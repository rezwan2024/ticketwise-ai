<template>
  <div>

    <!-- ── Summary stats ─────────────────────────────────────────────────────── -->
    <div class="rk-metrics" style="margin-bottom:20px;">
      <div v-for="card in summaryCards" :key="card.label" class="rk-metric-card" :style="`border-left:3px solid ${card.color};`">
        <div class="rk-metric-label">{{ card.label }}</div>
        <div class="rk-metric-value" :style="`color:${card.color};`">{{ card.value }}</div>
        <div class="rk-metric-sub">{{ card.sub }}</div>
      </div>
    </div>

    <!-- ── Loading / Error ────────────────────────────────────────────────────── -->
    <div v-if="loading" style="padding:40px;text-align:center;color:var(--text-tertiary);font-size:13px;">Loading rocks…</div>

    <div v-else-if="error" style="padding:16px;background:var(--danger-bg);color:var(--danger);border-radius:var(--radius-lg);font-size:13px;margin-bottom:16px;">
      {{ error }}
      <button @click="loadAll()" style="margin-left:12px;font-size:11px;padding:3px 10px;border:1px solid var(--danger);border-radius:var(--radius);background:none;color:var(--danger);cursor:pointer;">Retry</button>
    </div>

    <template v-else>

      <!-- ══ ROCKS CRUD TABLE ══════════════════════════════════════════════════ -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
        <div>
          <div style="font-size:14px;font-weight:700;color:var(--text-primary);">Rocks management</div>
          <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">Add, edit or delete your quarterly EOS rocks.</div>
        </div>
        <button class="btn btn-primary btn-sm" @click="openRockModal(null)">+ Add rock</button>
      </div>

      <!-- Table filters -->
      <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
        <input v-model="tableSearch" @input="debouncedLoadTable()" placeholder="Search title, owner, criteria…"
          style="padding:6px 10px;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;min-width:220px;"
          @focus="$event.target.style.borderColor='var(--accent)'" @blur="$event.target.style.borderColor='var(--border)'">
        <select v-model="tableYear" @change="tablePage=1;loadTable()"
          style="padding:6px 8px;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;">
          <option value="">All years</option>
          <option v-for="y in allYears" :key="y" :value="y">{{ y }}</option>
        </select>
        <select v-model="tableQuarter" @change="tablePage=1;loadTable()"
          style="padding:6px 8px;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;">
          <option value="">All quarters</option>
          <option v-for="q in ['Q1','Q2','Q3','Q4']" :key="q" :value="q">{{ q }}</option>
        </select>
        <span style="font-size:11px;color:var(--text-tertiary);margin-left:4px;">{{ tableTotal }} rock{{ tableTotal !== 1 ? 's' : '' }}</span>
      </div>

      <!-- Rocks table -->
      <div class="card" style="padding:0;overflow:hidden;margin-bottom:24px;">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width:44px;text-align:center;">#</th>
              <th style="width:90px;">Type</th>
              <th>Title</th>
              <th style="width:110px;">Owner</th>
              <th>Success Criteria</th>
              <th style="width:80px;">Quarter</th>
              <th style="width:110px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!tableRocks.length">
              <td colspan="7" style="text-align:center;padding:32px;color:var(--text-tertiary);font-size:13px;">
                No rocks found. Click <strong>+ Add rock</strong> to create your first quarterly rock.
              </td>
            </tr>
            <tr v-for="rock in tableRocks" :key="rock.id">
              <td style="text-align:center;font-weight:700;font-size:14px;color:var(--accent);">{{ rock.rock_number }}</td>
              <td>
                <span class="rk-type-badge" :class="rock.type === 'Team' ? 'team' : 'individual'">{{ rock.type }}</span>
              </td>
              <td style="font-weight:600;font-size:13px;">{{ rock.title }}</td>
              <td style="font-size:12px;color:var(--text-secondary);">{{ rock.owner || '—' }}</td>
              <td style="font-size:12px;color:var(--text-secondary);max-width:280px;">
                <span style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;" :title="rock.success_criteria">
                  {{ rock.success_criteria || '—' }}
                </span>
              </td>
              <td>
                <span class="rk-q-badge">{{ rock.quarter }} {{ rock.year }}</span>
              </td>
              <td @click.stop style="white-space:nowrap;">
                <button class="tl-action-btn" @click="openRockModal(rock)">Edit</button>
                <button class="tl-action-btn tl-action-delete" @click="deleteRock(rock)" style="margin-left:4px;">Delete</button>
              </td>
            </tr>
          </tbody>
        </table>

        <!-- Pagination -->
        <div v-if="tableTotal > tablePerPage" style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border-top:1px solid var(--border);background:var(--bg-secondary);">
          <span style="font-size:11px;color:var(--text-tertiary);">Page {{ tablePage }} of {{ tableTotalPages }}</span>
          <div style="display:flex;gap:6px;">
            <button class="btn btn-secondary btn-sm" :disabled="tablePage <= 1" @click="tablePage--;loadTable()">‹ Prev</button>
            <button class="btn btn-secondary btn-sm" :disabled="tablePage >= tableTotalPages" @click="tablePage++;loadTable()">Next ›</button>
          </div>
        </div>
      </div>

      <!-- ══ WEEKLY SPREADSHEET ════════════════════════════════════════════════ -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
        <div>
          <div style="font-size:14px;font-weight:700;color:var(--text-primary);">Weekly progress</div>
          <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">Click any cell to log this week's on-track / off-track status.</div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <!-- Auto-calculate button -->
          <button class="btn btn-secondary btn-sm" :disabled="calculating" @click="calculateFromScorecard()" style="display:inline-flex;align-items:center;gap:5px;">
            <svg v-if="calculating" style="width:11px;height:11px;animation:spin 1s linear infinite;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
            {{ calculating ? 'Calculating…' : '⚡ Calculate from Scorecard' }}
          </button>
          <!-- Year selector -->
          <select v-model="spreadYear" @change="onSpreadYearChange()"
            style="padding:6px 10px;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;">
            <option v-for="y in allYears" :key="y" :value="y">{{ y }}</option>
          </select>
        </div>
      </div>

      <!-- Quarter tabs -->
      <div style="display:flex;gap:4px;margin-bottom:12px;">
        <button v-for="q in ['Q1','Q2','Q3','Q4']" :key="q"
          :class="['rk-q-tab', spreadQuarter === q ? 'active' : '', !quarterHasData(q) ? 'empty' : '']"
          @click="spreadQuarter = q; loadSpreadsheet()">
          {{ q }}
          <span v-if="quarterHasData(q)" style="display:inline-block;width:6px;height:6px;border-radius:50%;background:currentColor;margin-left:5px;opacity:.7;vertical-align:middle;"></span>
        </button>
      </div>

      <!-- Spreadsheet loading -->
      <div v-if="spreadLoading" style="padding:32px;text-align:center;color:var(--text-tertiary);font-size:13px;">Loading weekly data…</div>

      <!-- Spreadsheet table -->
      <div v-else class="card" style="padding:0;overflow-x:auto;">
        <table class="rk-spread-table">
          <thead>
            <tr>
              <th style="min-width:44px;text-align:center;">#</th>
              <th style="min-width:200px;">Title &amp; Owner</th>
              <th v-for="w in 13" :key="w" class="rk-wk-th">Wk {{ w }}</th>
              <th class="rk-rate-col">Rate</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!spreadRocks.length">
              <td :colspan="16" style="text-align:center;padding:36px;color:var(--text-tertiary);font-size:13px;">
                No rocks for <strong>{{ spreadQuarter }} {{ spreadYear }}</strong>.
                Add rocks using the <strong>+ Add rock</strong> button above.
              </td>
            </tr>
            <tr v-for="rock in spreadRocks" :key="rock.id">
              <td style="text-align:center;font-weight:700;font-size:14px;color:var(--accent);border-bottom:1px solid var(--border-light);">{{ rock.rock_number }}</td>
              <td style="border-bottom:1px solid var(--border-light);padding:10px 12px;">
                <div style="font-size:13px;font-weight:600;color:var(--text-primary);line-height:1.3;">{{ rock.title }}</div>
                <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">{{ rock.owner }} · {{ rock.type }}</div>
              </td>
              <td v-for="w in 13" :key="w" class="rk-cell" @click="openCell($event, rock, w)">
                <template v-if="entryForWeek(rock, w)">
                  <span v-if="entryForWeek(rock, w).status === 'on_track'" class="rk-dot on">On Track</span>
                  <span v-else class="rk-dot off">Off Track</span>
                </template>
                <span v-else class="rk-dot empty">—</span>
              </td>
              <td class="rk-rate-col" :style="rateStyle(rock)">
                <div style="font-size:12px;font-weight:700;line-height:1.2;">{{ rockRate(rock) }}</div>
                <div v-if="rockOverallStatus(rock)" style="font-size:10px;font-weight:600;margin-top:3px;opacity:.85;">{{ rockOverallStatus(rock) }}</div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Legend -->
      <div style="display:flex;gap:12px;align-items:center;margin-top:8px;font-size:11px;color:var(--text-tertiary);">
        <span class="rk-dot on" style="display:inline-flex;">On Track</span>
        <span class="rk-dot off" style="display:inline-flex;">Off Track</span>
        <span style="opacity:.6;">— Not set · Click any cell to log status</span>
      </div>

    </template>

    <!-- ══ CELL POPOVER ══════════════════════════════════════════════════════ -->
    <div v-if="popover.visible" style="position:fixed;inset:0;z-index:8000;" @click.self="closePopover()">
      <div class="rk-popover" :style="`top:${popoverPos.top}px;left:${popoverPos.left}px;`" @click.stop>
        <div style="font-size:12px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">{{ popover.rock?.title }}</div>
        <div style="font-size:11px;color:var(--text-tertiary);margin-bottom:12px;">Week {{ popover.weekNum }} · {{ spreadQuarter }} {{ spreadYear }}</div>

        <div style="display:flex;gap:6px;margin-bottom:10px;">
          <button class="rk-status-btn"
            :style="popoverForm.status === 'on_track' ? 'background:var(--success);color:#fff;border-color:var(--success);' : ''"
            @click="popoverForm.status = 'on_track'">
            ✓ On Track
          </button>
          <button class="rk-status-btn"
            :style="popoverForm.status === 'off_track' ? 'background:var(--danger);color:#fff;border-color:var(--danger);' : ''"
            @click="popoverForm.status = 'off_track'">
            ✗ Off Track
          </button>
        </div>

        <textarea v-model="popoverForm.notes" placeholder="Notes (optional)"
          style="width:100%;height:54px;resize:none;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;padding:7px 9px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;display:block;box-sizing:border-box;"
          @focus="$event.target.style.borderColor='var(--accent)'" @blur="$event.target.style.borderColor='var(--border)'"></textarea>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;">
          <button v-if="popover.entry" class="rk-clear-btn" :disabled="cellSaving" @click="clearCell()">Clear</button>
          <div v-else></div>
          <div style="display:flex;gap:6px;">
            <button class="btn btn-secondary btn-sm" @click="closePopover()">Cancel</button>
            <button class="btn btn-primary btn-sm" :disabled="cellSaving || !popoverForm.status" @click="saveCell()">
              {{ cellSaving ? 'Saving…' : 'Save' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ ROCK MODAL ════════════════════════════════════════════════════════ -->
    <div v-if="showRockModal" style="position:fixed;inset:0;background:rgba(0,0,0,.42);z-index:9000;display:flex;align-items:center;justify-content:center;" @click.self="closeRockModal()">
      <div style="background:var(--bg-primary);border-radius:var(--radius-lg);width:560px;max-width:96vw;box-shadow:0 12px 48px rgba(0,0,0,.18);overflow:hidden;" @click.stop>
        <div style="padding:16px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;">
          <div>
            <div style="font-size:15px;font-weight:700;">{{ editingRock ? 'Edit rock' : 'Add rock' }}</div>
            <div style="font-size:12px;color:var(--text-tertiary);margin-top:2px;">EOS quarterly rock — enter details from your team sheet.</div>
          </div>
          <button type="button" @click="closeRockModal()" style="border:none;background:none;cursor:pointer;font-size:20px;color:var(--text-secondary);line-height:1;">&times;</button>
        </div>

        <div style="padding:18px 20px;overflow-y:auto;max-height:70vh;">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <label class="form-group">
              <span class="form-label">Rock #</span>
              <input v-model.number="rockForm.rock_number" type="number" min="1" max="99" class="form-input" placeholder="1">
            </label>
            <label class="form-group">
              <span class="form-label">Type</span>
              <select v-model="rockForm.type" class="form-input">
                <option value="Individual">Individual</option>
                <option value="Team">Team</option>
              </select>
            </label>
          </div>

          <label class="form-group" style="margin-bottom:12px;">
            <span class="form-label">Rock title</span>
            <input v-model="rockForm.title" class="form-input" placeholder="e.g. Build an AI-Powered Tool or Workflow">
          </label>

          <label class="form-group" style="margin-bottom:12px;">
            <span class="form-label">Owner</span>
            <input v-model="rockForm.owner" class="form-input" placeholder="e.g. Rezwan">
          </label>

          <label class="form-group" style="margin-bottom:12px;">
            <span class="form-label">Success criteria</span>
            <textarea v-model="rockForm.success_criteria" class="form-input" style="height:80px;resize:none;"
              placeholder="What does success look like? e.g. ≥ 80% of bot notes rated weekly by end of Q2…"></textarea>
          </label>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <label class="form-group">
              <span class="form-label">Quarter</span>
              <select v-model="rockForm.quarter" class="form-input">
                <option v-for="q in ['Q1','Q2','Q3','Q4']" :key="q" :value="q">{{ q }}</option>
              </select>
            </label>
            <label class="form-group">
              <span class="form-label">Year</span>
              <input v-model.number="rockForm.year" type="number" min="2020" max="2099" class="form-input" :placeholder="String(currentYear)">
            </label>
          </div>

          <!-- Auto-calculate from Scorecard -->
          <div style="border-top:1px solid var(--border-light);padding-top:12px;">
            <div style="font-size:12px;font-weight:600;color:var(--text-primary);margin-bottom:8px;">Auto-calculate from Scorecard <span style="font-weight:400;color:var(--text-tertiary);font-size:11px;">(optional)</span></div>
            <div style="font-size:11px;color:var(--text-tertiary);margin-bottom:10px;">Link this rock to a scorecard metric so weekly On Track / Off Track is calculated automatically.</div>
            <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:8px;align-items:end;">
              <label class="form-group">
                <span class="form-label">Scorecard metric</span>
                <select v-model="rockForm.auto_metric" class="form-input">
                  <option value="">— Manual only —</option>
                  <option value="ai_bot_feedback">AI Bot Feedback %</option>
                  <option value="csat_score">CSAT Score %</option>
                  <option value="replies_to_resolve">Avg Replies to Resolve</option>
                  <option value="tickets_joined">Tickets Joined</option>
                  <option value="first_response_avg">First Response (min)</option>
                  <option value="avg_response_time">Avg Response Time (hrs)</option>
                  <option value="avg_resolution_time">Avg Resolution Time (days)</option>
                  <option value="resolved_first_reply_pct">Resolved on First Reply %</option>
                </select>
              </label>
              <label class="form-group">
                <span class="form-label">Condition</span>
                <select v-model="rockForm.threshold_op" class="form-input" :disabled="!rockForm.auto_metric">
                  <option value="">—</option>
                  <option value=">=">≥ (at least)</option>
                  <option value=">">&#62; (greater than)</option>
                  <option value="<=">≤ (at most)</option>
                  <option value="<">&#60; (less than)</option>
                </select>
              </label>
              <label class="form-group">
                <span class="form-label">Target</span>
                <input v-model.number="rockForm.threshold_val" type="number" step="0.1" class="form-input" placeholder="e.g. 80" :disabled="!rockForm.auto_metric">
              </label>
            </div>
            <div v-if="rockForm.auto_metric && rockForm.threshold_op && rockForm.threshold_val !== null" style="margin-top:8px;font-size:11px;color:var(--text-secondary);background:var(--accent-light);padding:6px 10px;border-radius:var(--radius);">
              On Track when <strong>{{ metricLabel(rockForm.auto_metric) }} {{ rockForm.threshold_op }} {{ rockForm.threshold_val }}</strong>
            </div>
          </div>
        </div>

        <div style="padding:14px 20px;border-top:1px solid var(--border);background:var(--bg-secondary);display:flex;justify-content:flex-end;gap:8px;">
          <button type="button" class="btn btn-secondary btn-sm" @click="closeRockModal()">Cancel</button>
          <button type="button" class="btn btn-primary btn-sm" :disabled="rockSaving || !rockForm.title" @click="saveRock()">
            {{ rockSaving ? 'Saving…' : (editingRock ? 'Update rock' : 'Add rock') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Toast -->
    <div v-if="toastMsg" style="position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#1a1a1a;color:#fff;font-size:13px;padding:10px 20px;border-radius:8px;z-index:9999;box-shadow:0 4px 16px rgba(0,0,0,.3);">
      {{ toastMsg }}
    </div>

  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useApi } from '../composables/useApi.js'

const { get, post, put, del } = useApi()

// ── Constants ──────────────────────────────────────────────────────────────
const now            = new Date()
const currentYear    = now.getFullYear()
const currentMonth   = now.getMonth() + 1
const currentQuarter = 'Q' + Math.ceil(currentMonth / 3)

// ── State ──────────────────────────────────────────────────────────────────
const loading    = ref(true)
const error      = ref('')
const toastMsg   = ref('')

// CRUD table
const tableRocks   = ref([])
const tableTotal   = ref(0)
const tablePage    = ref(1)
const tablePerPage = 20
const tableSearch  = ref('')
const tableYear    = ref('')
const tableQuarter = ref('')

// Spreadsheet
const spreadRocks   = ref([])
const spreadLoading = ref(false)
const spreadYear    = ref(currentYear)
const spreadQuarter = ref(currentQuarter)
const summary       = ref({ total: 0, on_track_week: 0, off_track_week: 0, on_track_rate: 0, current_week: 0 })
const available     = ref([]) // [{ quarter, year }]

// Cell popover
const popover     = ref({ visible: false, rock: null, weekNum: 0, entry: null })
const popoverPos  = ref({ top: 0, left: 0 })
const popoverForm = ref({ status: '', notes: '' })
const cellSaving  = ref(false)

// Rock modal
const showRockModal = ref(false)
const editingRock   = ref(null)
const rockSaving    = ref(false)
const calculating   = ref(false)

const emptyRockForm = () => ({
  rock_number: 1, type: 'Individual', title: '', owner: '',
  success_criteria: '', quarter: currentQuarter, year: currentYear,
  auto_metric: '', threshold_op: '', threshold_val: null,
})
const rockForm = ref(emptyRockForm())

let searchTimer = null

// ── Computed ───────────────────────────────────────────────────────────────
const allYears = computed(() => {
  const years = new Set(available.value.map(a => a.year))
  years.add(currentYear)
  return Array.from(years).sort((a, b) => b - a)
})

const tableTotalPages = computed(() => Math.max(1, Math.ceil(tableTotal.value / tablePerPage)))

const summaryCards = computed(() => {
  const s = summary.value
  const g = 'var(--success)', r = 'var(--danger)', o = 'var(--accent)', w = 'var(--warning)'
  const rateColor = s.total === 0 ? o : s.on_track_rate >= 75 ? g : s.on_track_rate >= 50 ? w : r
  return [
    {
      label: 'Total Rocks',
      value: s.total,
      sub:   `${spreadQuarter.value} ${spreadYear.value}`,
      color: o,
    },
    {
      label: 'On Track This Week',
      value: s.on_track_week,
      sub:   s.current_week ? `Week ${s.current_week}` : 'No entries yet',
      color: g,
    },
    {
      label: 'Off Track This Week',
      value: s.off_track_week,
      sub:   s.current_week ? `Week ${s.current_week}` : 'No entries yet',
      color: s.off_track_week > 0 ? r : g,
    },
    {
      label: 'Overall On-Track Rate',
      value: s.total > 0 && s.on_track_week + s.off_track_week > 0 ? s.on_track_rate + '%' : '—',
      sub:   'Across all weeks',
      color: rateColor,
    },
  ]
})

// ── Helpers ────────────────────────────────────────────────────────────────
function quarterHasData(q) {
  return available.value.some(a => a.year === spreadYear.value && a.quarter === q)
}

function entryForWeek(rock, weekNum) {
  return rock.entries?.find(e => e.week_number === weekNum) ?? null
}

function rockRate(rock) {
  const entries = rock.entries ?? []
  if (!entries.length) return '—'
  const onTrack = entries.filter(e => e.status === 'on_track').length
  return Math.round((onTrack / entries.length) * 100) + '%'
}

function rockOverallStatus(rock) {
  const entries = rock.entries ?? []
  if (!entries.length) return null
  const onTrack = entries.filter(e => e.status === 'on_track').length
  const rate = (onTrack / entries.length) * 100
  return rate >= 50 ? 'On Track' : 'Off Track'
}

function rateStyle(rock) {
  const entries = rock.entries ?? []
  if (!entries.length) return 'text-align:center;font-size:12px;font-weight:600;color:var(--text-tertiary);border-bottom:1px solid var(--border-light);'
  const rate = (entries.filter(e => e.status === 'on_track').length / entries.length) * 100
  const base = 'text-align:center;font-size:12px;font-weight:700;border-bottom:1px solid var(--border-light);'
  if (rate >= 75) return base + 'color:var(--success);background:var(--success-bg);'
  if (rate >= 50) return base + 'color:var(--warning);background:var(--warning-bg);'
  return base + 'color:var(--danger);background:var(--danger-bg);'
}

// ── Data loading ───────────────────────────────────────────────────────────
async function loadAll() {
  loading.value = true
  error.value   = ''
  try {
    await Promise.all([loadTable(), loadSpreadsheet()])
  } catch {
    error.value = 'Failed to load rocks data.'
  } finally {
    loading.value = false
  }
}

async function loadTable() {
  const params = new URLSearchParams({ page: tablePage.value, per_page: tablePerPage, all: '1' })
  if (tableSearch.value)  params.set('search',  tableSearch.value)
  if (tableYear.value)    params.set('year',    String(tableYear.value))
  if (tableQuarter.value) params.set('quarter', tableQuarter.value)

  const res = await get('rocks?' + params.toString())
  if (res?.success) {
    tableRocks.value = res.data?.rocks ?? []
    tableTotal.value = res.data?.total ?? 0
    if (res.data?.available) available.value = res.data.available
  }
}

async function loadSpreadsheet() {
  spreadLoading.value = true
  try {
    const params = new URLSearchParams({
      quarter:         spreadQuarter.value,
      year:            String(spreadYear.value),
      include_entries: '1',
      per_page:        '100',
    })
    const res = await get('rocks?' + params.toString())
    if (res?.success) {
      spreadRocks.value = res.data?.rocks ?? []
      summary.value     = res.data?.summary ?? { total: 0, on_track_week: 0, off_track_week: 0, on_track_rate: 0, current_week: 0 }
      if (res.data?.available) available.value = res.data.available
    }
  } finally {
    spreadLoading.value = false
  }
}

function onSpreadYearChange() {
  const hasQ = available.value.some(a => a.year === spreadYear.value && a.quarter === spreadQuarter.value)
  if (!hasQ) {
    const first = available.value.find(a => a.year === spreadYear.value)
    spreadQuarter.value = first?.quarter ?? 'Q1'
  }
  loadSpreadsheet()
}

function debouncedLoadTable() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { tablePage.value = 1; loadTable() }, 300)
}

// ── Cell popover ───────────────────────────────────────────────────────────
function openCell(event, rock, weekNum) {
  const entry = entryForWeek(rock, weekNum)
  popover.value     = { visible: true, rock, weekNum, entry }
  popoverForm.value = { status: entry?.status ?? '', notes: entry?.notes ?? '' }

  const el   = event.currentTarget
  const rect = el.getBoundingClientRect()
  let top    = rect.bottom + 8
  let left   = rect.left - 80

  if (left + 264 > window.innerWidth) left = window.innerWidth - 272
  if (left < 8) left = 8
  if (top + 220 > window.innerHeight) top = rect.top - 228

  popoverPos.value = { top: Math.round(top), left: Math.round(left) }
}

function closePopover() {
  popover.value = { visible: false, rock: null, weekNum: 0, entry: null }
}

async function saveCell() {
  if (!popoverForm.value.status) return
  cellSaving.value = true
  try {
    const payload = {
      rock_id:     popover.value.rock.id,
      week_number: popover.value.weekNum,
      week_label:  'Wk ' + popover.value.weekNum,
      status:      popoverForm.value.status,
      notes:       popoverForm.value.notes,
    }
    const res = await post('rock-entries', payload)
    if (res?.success) {
      toast('Status saved.')
      closePopover()
      await loadSpreadsheet()
    } else {
      toast(res?.message ?? 'Save failed.')
    }
  } catch {
    toast('Network error.')
  } finally {
    cellSaving.value = false
  }
}

async function clearCell() {
  if (!popover.value.entry?.id) { closePopover(); return }
  cellSaving.value = true
  try {
    const res = await del('rock-entries/' + popover.value.entry.id)
    if (res?.success) {
      toast('Entry cleared.')
      closePopover()
      await loadSpreadsheet()
    } else {
      toast(res?.message ?? 'Clear failed.')
    }
  } catch {
    toast('Network error.')
  } finally {
    cellSaving.value = false
  }
}

// ── Rock modal ─────────────────────────────────────────────────────────────
function openRockModal(rock) {
  editingRock.value = rock ?? null
  rockForm.value = rock
    ? {
        rock_number: rock.rock_number, type: rock.type, title: rock.title,
        owner: rock.owner, success_criteria: rock.success_criteria,
        quarter: rock.quarter, year: rock.year,
        auto_metric:   rock.auto_metric   ?? '',
        threshold_op:  rock.threshold_op  ?? '',
        threshold_val: rock.threshold_val ?? null,
      }
    : emptyRockForm()
  showRockModal.value = true
}

function closeRockModal() {
  showRockModal.value = false
  editingRock.value   = null
}

async function saveRock() {
  if (!rockForm.value.title) return
  rockSaving.value = true
  try {
    const payload = {
      rock_number:      rockForm.value.rock_number,
      type:             rockForm.value.type,
      title:            rockForm.value.title,
      owner:            rockForm.value.owner,
      success_criteria: rockForm.value.success_criteria,
      quarter:          rockForm.value.quarter,
      year:             rockForm.value.year,
      auto_metric:      rockForm.value.auto_metric   || null,
      threshold_op:     rockForm.value.threshold_op  || null,
      threshold_val:    rockForm.value.threshold_val ?? null,
    }
    let res
    if (editingRock.value) {
      res = await put('rocks/' + editingRock.value.id, payload)
    } else {
      res = await post('rocks', payload)
    }
    if (res?.success) {
      toast(editingRock.value ? 'Rock updated.' : 'Rock added.')
      closeRockModal()
      // Sync spreadsheet to the rock's quarter/year after add
      if (!editingRock.value) {
        spreadYear.value    = payload.year
        spreadQuarter.value = payload.quarter
        tableYear.value     = ''
        tableQuarter.value  = ''
      }
      await loadAll()
    } else {
      toast(res?.message ?? 'Save failed.')
    }
  } catch {
    toast('Network error.')
  } finally {
    rockSaving.value = false
  }
}

async function deleteRock(rock) {
  if (!confirm(`Delete "${rock.title}"?\n\nThis will also clear all ${rock.quarter} ${rock.year} weekly entries for this rock.`)) return
  const res = await del('rocks/' + rock.id)
  if (res?.success) {
    toast('Rock deleted.')
    await loadAll()
  } else {
    toast(res?.message ?? 'Delete failed.')
  }
}

async function calculateFromScorecard() {
  calculating.value = true
  try {
    const res = await post('rocks/calculate-from-scorecard', {
      quarter: spreadQuarter.value,
      year:    spreadYear.value,
    })
    if (res?.success) {
      toast(res.message ?? 'Rock entries calculated from scorecard.')
      await loadSpreadsheet()
    } else {
      toast(res?.message ?? 'Calculation failed.')
    }
  } catch {
    toast('Network error.')
  } finally {
    calculating.value = false
  }
}

const METRIC_LABELS = {
  ai_bot_feedback:          'AI Bot Feedback %',
  csat_score:               'CSAT Score %',
  replies_to_resolve:       'Avg Replies to Resolve',
  tickets_joined:           'Tickets Joined',
  first_response_avg:       'First Response (min)',
  avg_response_time:        'Avg Response Time (hrs)',
  avg_resolution_time:      'Avg Resolution Time (days)',
  resolved_first_reply_pct: 'Resolved on First Reply %',
  escalations_t3:           'Escalations to T3',
  trustpilot_requests:      'TrustPilot Requests',
}
function metricLabel(key) { return METRIC_LABELS[key] ?? key }

function toast(msg) {
  toastMsg.value = msg
  setTimeout(() => { toastMsg.value = '' }, 4000)
}

onMounted(loadAll)
</script>

<style scoped>
/* ── Summary metric cards ────────────────────────────────────────────────── */
.rk-metrics {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px;
}
.rk-metric-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 16px 18px;
  box-shadow: var(--shadow-sm);
}
.rk-metric-label { font-size: 12px; color: var(--text-secondary); font-weight: 500; margin-bottom: 6px; }
.rk-metric-value { font-size: 30px; font-weight: 800; letter-spacing: -1px; color: var(--text-primary); line-height: 1.1; }
.rk-metric-sub   { font-size: 11px; color: var(--text-tertiary); margin-top: 4px; }

/* ── Card ────────────────────────────────────────────────────────────────── */
.card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 18px;
  box-shadow: var(--shadow-sm);
  width: 100%;
  max-width: none;
  box-sizing: border-box;
}

/* ── Data table (CRUD) ───────────────────────────────────────────────────── */
.data-table { width: 100%; table-layout: auto; border-collapse: separate; border-spacing: 0; font-size: 14px; }
.data-table thead th {
  font-size: 11px; font-weight: 500; color: var(--text-tertiary);
  text-align: left; padding: 10px 12px;
  text-transform: uppercase; letter-spacing: 0.5px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
}
.data-table thead th:first-child { border-radius: var(--radius) 0 0 0; }
.data-table thead th:last-child  { border-radius: 0 var(--radius) 0 0; }
.data-table tbody td {
  padding: 11px 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}
.data-table tbody tr:last-child td { border-bottom: none; }
.data-table tbody tr:hover { background: var(--accent-bg); }

/* ── Type badge ──────────────────────────────────────────────────────────── */
.rk-type-badge {
  display: inline-block;
  font-size: 10px; font-weight: 600; padding: 2px 8px; border-radius: 10px;
}
.rk-type-badge.individual { background: var(--accent-light); color: var(--accent); }
.rk-type-badge.team       { background: #ede9fe; color: var(--purple); }

/* ── Quarter badge ───────────────────────────────────────────────────────── */
.rk-q-badge {
  display: inline-block;
  font-size: 11px; font-weight: 600; padding: 2px 8px;
  border-radius: 10px; background: var(--bg-tertiary); color: var(--text-secondary);
  font-family: 'JetBrains Mono', monospace;
}

/* ── Quarter tabs (spreadsheet) ──────────────────────────────────────────── */
.rk-q-tab {
  padding: 7px 20px; font-size: 13px; font-weight: 600; border-radius: var(--radius);
  border: 1px solid var(--border); cursor: pointer; font-family: var(--font);
  background: var(--bg-primary); color: var(--text-secondary);
  transition: all .12s; display: inline-flex; align-items: center;
}
.rk-q-tab:hover { background: var(--bg-tertiary); }
.rk-q-tab.active { background: var(--accent); color: #fff; border-color: var(--accent); }
.rk-q-tab.empty  { opacity: .5; }

/* ── Spreadsheet table ───────────────────────────────────────────────────── */
.rk-spread-table { width: 100%; table-layout: auto; border-collapse: separate; border-spacing: 0; }
.rk-spread-table thead th {
  font-size: 11px; font-weight: 500; color: var(--text-tertiary);
  text-align: left; padding: 10px 8px; text-transform: uppercase; letter-spacing: 0.4px;
  border-bottom: 1px solid var(--border); background: var(--bg-secondary);
  white-space: nowrap;
}

/* Week column headers */
.rk-wk-th { text-align: center; min-width: 82px; }

/* Rate column */
.rk-rate-col { text-align: center; min-width: 80px; padding: 10px 8px; }

/* ── Clickable cells ─────────────────────────────────────────────────────── */
.rk-cell {
  text-align: center; padding: 10px 6px; cursor: pointer;
  border-bottom: 1px solid var(--border-light); min-width: 82px;
  transition: background .1s;
}
.rk-cell:hover { background: var(--accent-light); }

/* ── Status dots ─────────────────────────────────────────────────────────── */
.rk-dot {
  display: inline-flex; align-items: center; justify-content: center;
  padding: 3px 7px; border-radius: 6px;
  font-size: 11px; font-weight: 600; line-height: 1.4; white-space: nowrap;
}
.rk-dot.on    { background: var(--success-bg); color: var(--success); }
.rk-dot.off   { background: var(--danger-bg);  color: var(--danger); }
.rk-dot.empty { background: transparent; color: var(--text-tertiary); font-size: 13px; font-weight: 400; }

/* ── Cell popover ────────────────────────────────────────────────────────── */
.rk-popover {
  position: fixed;
  width: 256px;
  background: var(--bg-primary);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  box-shadow: 0 8px 32px rgba(0,0,0,.16);
  padding: 14px 16px;
  z-index: 8001;
}

/* ── Status buttons inside popover ──────────────────────────────────────── */
.rk-status-btn {
  flex: 1; padding: 8px 0; font-size: 12px; font-weight: 600; border-radius: var(--radius);
  border: 1.5px solid var(--border); cursor: pointer; font-family: var(--font);
  background: var(--bg-secondary); color: var(--text-secondary); transition: all .1s;
}
.rk-status-btn:hover { border-color: var(--accent); color: var(--accent); }

/* ── Clear button ────────────────────────────────────────────────────────── */
.rk-clear-btn {
  font-size: 11px; padding: 5px 10px; border: 1px solid var(--border);
  border-radius: var(--radius); background: none; color: var(--danger);
  cursor: pointer; font-family: var(--font); font-weight: 500;
}
.rk-clear-btn:hover { border-color: var(--danger); }
.rk-clear-btn:disabled { opacity: .5; cursor: not-allowed; }

/* ── Edit / Delete action buttons ────────────────────────────────────────── */
.tl-action-btn {
  border: 1px solid var(--border); border-radius: 6px;
  background: var(--bg-primary); color: var(--text-secondary);
  cursor: pointer; font-family: var(--font);
  font-size: 11px; font-weight: 600; padding: 5px 8px;
}
.tl-action-btn:hover { border-color: var(--accent); color: var(--accent); }
.tl-action-delete { color: var(--danger); }
.tl-action-delete:hover { border-color: var(--danger); color: var(--danger); }

/* ── Buttons ─────────────────────────────────────────────────────────────── */
.btn {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: var(--radius);
  font-size: 12px; font-weight: 600; cursor: pointer;
  border: none; font-family: var(--font); transition: all .12s;
}
.btn-primary {
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff; box-shadow: 0 1px 4px rgba(224,123,57,.30);
  border-radius: 7px;
}
.btn-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
  box-shadow: 0 2px 8px rgba(224,123,57,.40);
}
.btn-primary:disabled { opacity: .6; cursor: not-allowed; }
.btn-secondary {
  background: var(--bg-primary); color: var(--text-primary);
  border: 1px solid var(--border); border-radius: 7px; font-weight: 500;
}
.btn-secondary:hover:not(:disabled) { background: var(--bg-secondary); }
.btn-secondary:disabled { opacity: .4; cursor: not-allowed; }
.btn-sm { padding: 5px 10px; font-size: 11px; }

/* ── Modal form controls ─────────────────────────────────────────────────── */
.form-group { display: flex; flex-direction: column; gap: 6px; }
.form-label { font-size: 12px; font-weight: 500; color: var(--text-primary); }
.form-input {
  width: 100%; padding: 9px 12px;
  border: 1px solid var(--border); border-radius: var(--radius);
  font-size: 14px; font-family: var(--font);
  background: var(--bg-primary); color: var(--text-primary);
  outline: none; transition: border-color .15s;
}
.form-input:focus { border-color: var(--accent); }
</style>
