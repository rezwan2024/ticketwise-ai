<template>
  <div>

    <!-- Google Sheets sync banner -->
    <div style="display:flex;align-items:flex-start;gap:12px;background:#f0faf4;border:1px solid #34a853;border-radius:var(--radius-lg);padding:13px 16px;margin-bottom:18px;flex-wrap:wrap;">
      <div style="width:32px;height:32px;border-radius:8px;background:#34a853;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
      </div>
      <div style="flex:1;min-width:200px;">
        <div style="font-size:13px;font-weight:700;color:#1a5c30;margin-bottom:3px;">Syncs from BuddyBoss Weekly EOS Google Sheet</div>
        <div style="font-size:12px;color:#1a5c30;line-height:1.6;">
          Pulls your rows (Owner = {{ ownerName }}) from the EOS sheet directly into the scorecard table.
          <template v-if="syncStatus.connected">
            Last sync: <strong>{{ syncStatus.lastSync ? fmtSyncDate(syncStatus.lastSync) : 'Never' }}</strong>
          </template>
          <template v-else-if="!syncStatus.hasCredentials">
            <router-link to="/settings?tab=google" style="color:#1a5c30;font-weight:700;text-decoration:underline;">Configure Google credentials in Settings →</router-link>
          </template>
          <template v-else>
            Click <strong>Connect Google</strong> to authorise once, then sync automatically.
          </template>
        </div>
      </div>

      <!-- Not configured -->
      <div v-if="!syncStatus.hasCredentials" style="flex-shrink:0;display:flex;align-items:center;gap:8px;">
        <router-link to="/settings?tab=google" style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border:1.5px solid #34a853;border-radius:var(--radius);background:transparent;color:#1a5c30;font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font);white-space:nowrap;text-decoration:none;">
          Set up in Settings
        </router-link>
      </div>

      <!-- Configured but not connected -->
      <div v-else-if="!syncStatus.connected" style="flex-shrink:0;display:flex;align-items:center;gap:8px;">
        <button :disabled="syncStatus.connecting" @click="connectGoogle()" style="display:flex;align-items:center;gap:6px;padding:8px 16px;border:none;border-radius:var(--radius);background:#34a853;color:#fff;font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font);white-space:nowrap;transition:background .15s;opacity:1;" :style="syncStatus.connecting ? 'opacity:.6;cursor:not-allowed;' : ''">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
          {{ syncStatus.connecting ? 'Waiting for Google…' : 'Connect Google' }}
        </button>
      </div>

      <!-- Connected — show Sync now button -->
      <div v-else style="flex-shrink:0;display:flex;align-items:center;gap:8px;">
        <button :disabled="syncStatus.syncing" @click="syncNow()" style="display:flex;align-items:center;gap:6px;padding:8px 16px;border:none;border-radius:var(--radius);background:#34a853;color:#fff;font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font);white-space:nowrap;transition:background .15s;" :style="syncStatus.syncing ? 'opacity:.6;cursor:not-allowed;' : ''">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" :style="syncStatus.syncing ? 'animation:spin 1s linear infinite' : ''"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
          {{ syncStatus.syncing ? 'Syncing…' : 'Sync now' }}
        </button>
        <button @click="disconnectGoogle()" style="display:flex;align-items:center;gap:4px;padding:7px 11px;border:1px solid #aaa;border-radius:var(--radius);background:transparent;color:#555;font-size:11px;cursor:pointer;font-family:var(--font);">Disconnect</button>
      </div>
    </div>

    <!-- Header: view tabs + date range + quick range + actions -->
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;flex-wrap:wrap;">

      <!-- View tabs -->
      <div style="display:flex;border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;flex-shrink:0;">
        <button v-for="v in VIEWS" :key="v" :class="['scv-btn', currentView === v ? 'active-scv' : '']" @click="switchView(v)">
          {{ v.charAt(0).toUpperCase() + v.slice(1) }}
        </button>
      </div>

      <!-- Date range -->
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
        <input type="date" v-model="dateFrom" style="padding:5px 8px;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;" @focus="$event.target.style.borderColor='var(--accent)'" @blur="$event.target.style.borderColor='var(--border)'">
        <span style="font-size:11px;color:var(--text-tertiary);">to</span>
        <input type="date" v-model="dateTo" style="padding:5px 8px;border:1px solid var(--border);border-radius:var(--radius);font-size:12px;font-family:var(--font);color:var(--text-primary);background:var(--bg-primary);outline:none;" @focus="$event.target.style.borderColor='var(--accent)'" @blur="$event.target.style.borderColor='var(--border)'">
        <button @click="applyDate()" style="padding:5px 10px;border:1px solid var(--accent);border-radius:var(--radius);background:var(--accent);color:#fff;font-size:11px;cursor:pointer;font-family:var(--font);">Apply</button>
      </div>

      <!-- Actions -->
      <div style="margin-left:auto;display:flex;gap:6px;">
        <button class="btn btn-secondary btn-sm" @click="exportCsv()">Export CSV</button>
        <button class="btn btn-primary btn-sm" @click="openModal(null)">Enter data</button>
      </div>
    </div>

    <!-- Range label -->
    <div style="font-size:12px;color:var(--text-tertiary);margin-bottom:12px;">{{ rangeLabel }}</div>

    <!-- Loading -->
    <div v-if="loading" style="padding:40px;text-align:center;color:var(--text-tertiary);font-size:13px;">Loading scorecard data…</div>

    <!-- Error -->
    <div v-else-if="error" style="padding:20px;background:var(--danger-bg);color:var(--danger);border-radius:var(--radius-lg);font-size:13px;margin-bottom:16px;">
      {{ error }} <button @click="load()" style="margin-left:12px;font-size:11px;padding:3px 10px;border:1px solid var(--danger);border-radius:var(--radius);background:none;color:var(--danger);cursor:pointer;">Retry</button>
    </div>

    <template v-else>

      <!-- ══ WEEKLY VIEW ══ -->
      <div v-if="currentView === 'weekly'">

        <!-- Metrics matrix -->
        <div class="card" style="padding:0;overflow-x:auto;width:100%;max-width:none;">
          <table class="scorecard-table" style="width:100%;table-layout:auto;">
            <thead>
              <tr>
                <th style="padding-left:14px;min-width:210px;">Metric</th>
                <th style="min-width:60px;">Source</th>
                <th style="min-width:90px;">Target</th>
                <th v-for="e in weeklyColumns" :key="e.id" class="sc-wk-th" @click="scrollToEntry(e.id)" :title="'Click for ' + e.week_label + ' details'">
                  {{ e.week_label }}<br>
                  <span style="font-size:9px;font-weight:400;">{{ fmtShortDate(e.week_start_date) }}</span>
                </th>
                <th v-for="n in emptyWeekCols" :key="'empty-'+n" style="text-align:center;color:var(--text-tertiary);min-width:72px;">W{{ weeklyColumns.length + n }}</th>
                <th v-if="weeklyColumns.length > 0" style="text-align:center;color:var(--purple);font-weight:600;min-width:80px;">Period avg</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in WEEKLY_METRICS" :key="m.key">
                <td style="padding-left:14px;" class="metric-name">{{ m.label }}</td>
                <td style="font-size:11px;color:var(--text-tertiary);">{{ m.source }}</td>
                <td>{{ m.target }}</td>
                <td v-for="e in weeklyColumns" :key="e.id" :class="['week-cell', weekCellClass(m, e[m.key])]">
                  {{ fmtMetricVal(m, e[m.key]) }}
                </td>
                <td v-for="n in emptyWeekCols" :key="'empty-cell-'+n" class="week-cell">—</td>
                <td v-if="weeklyColumns.length > 0" class="week-cell" style="background:var(--purple-bg);color:var(--purple);font-weight:600;">
                  {{ fmtMetricVal(m, periodAvg(m, weeklyColumns)) }}
                </td>
              </tr>
              <tr v-if="!weeklyColumns.length">
                <td colspan="4" style="text-align:center;padding:24px;color:var(--text-tertiary);font-size:13px;">No data in selected range. Add weekly entries below.</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p style="font-size:11px;color:var(--text-tertiary);margin-top:6px;">💡 Click W1 / W2 / W3 headers to drill into individual ticket data for that week.</p>

        <!-- Weekly entries section header -->
        <div style="display:flex;align-items:center;justify-content:space-between;margin:18px 0 10px;">
          <div>
            <div style="font-size:14px;font-weight:700;color:var(--text-primary);">Weekly score entries</div>
            <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">Click a row to open week details. Use Edit / Delete for each week.</div>
          </div>
          <button class="btn btn-primary btn-sm" @click="openModal(null)">+ Add week data</button>
        </div>

        <!-- Entries table -->
        <div class="card" style="padding:0;overflow:hidden;margin-bottom:16px;">
          <table class="data-table">
            <thead>
              <tr>
                <th>Week</th>
                <th>Period</th>
                <th>Joined</th>
                <th>Resolved</th>
                <th>FRT</th>
                <th>Replies</th>
                <th>CSAT</th>
                <th>TrustPilot</th>
                <th>Summary</th>
                <th style="width:120px;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!weeklyColumns.length">
                <td colspan="10" style="text-align:center;padding:28px;color:var(--text-tertiary);font-size:13px;">No entries yet. Click &quot;+ Add week data&quot; to record your first week.</td>
              </tr>
              <tr v-for="e in weeklyColumns" :key="e.id" :id="'sc-entry-' + e.id" @click="openDetail(e)" :class="selectedEntry?.id === e.id ? 'sc-row-active' : ''">
                <td><strong>{{ e.week_label || '—' }}</strong></td>
                <td>{{ fmtDate(e.week_start_date) }}</td>
                <td>{{ e.tickets_joined }}</td>
                <td>{{ e.tickets_resolved }}</td>
                <td>{{ e.first_response_avg }} min</td>
                <td>{{ e.replies_to_resolve ?? '—' }}</td>
                <td>{{ e.csat_score !== null ? e.csat_score + '%' : '—' }}</td>
                <td>{{ e.trustpilot_requests }}</td>
                <td>
                  <span class="badge" :style="entryStatusStyle(e)">{{ entryStatus(e) }}</span>
                </td>
                <td @click.stop style="white-space:nowrap;">
                  <button class="tl-action-btn" @click="openModal(e)">Edit</button>
                  <button class="tl-action-btn tl-action-delete" @click="deleteEntry(e)" style="margin-left:4px;">Delete</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Full week detail panel -->
        <div v-if="selectedEntry" class="card" style="padding:0;overflow:hidden;margin-bottom:16px;">
          <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid var(--border);background:var(--bg-secondary);">
            <div>
              <div style="font-size:15px;font-weight:700;color:var(--text-primary);">{{ selectedEntry.week_label }} scorecard details</div>
              <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">
                {{ fmtDate(selectedEntry.week_start_date) }} &nbsp;·&nbsp;
                <span class="badge" :style="entryStatusStyle(selectedEntry)">{{ entryStatus(selectedEntry) }}</span>
              </div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;">
              <button class="btn btn-primary btn-sm" @click="openModal(selectedEntry)">Edit week</button>
              <button class="btn btn-secondary btn-sm" @click="selectedEntry = null">✕ Close</button>
            </div>
          </div>

          <div style="padding:16px;">
            <!-- Row 1: 6 KPI metric cards -->
            <div class="metrics-row" style="margin-bottom:16px;">
              <div v-for="kpi in detailKpiCards" :key="kpi.label" class="metric-card" :style="'border-left:3px solid ' + kpi.color + ';padding-left:12px;'">
                <div class="metric-label">{{ kpi.label }}</div>
                <div class="metric-value" :style="'color:' + kpi.color + ';font-size:18px;'">{{ kpi.value }}</div>
                <div class="metric-target">Target {{ kpi.target }}</div>
              </div>
            </div>

            <!-- Row 2: 2-col performance bar grid -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
              <!-- Left: 6 bars -->
              <div style="padding:14px;border:1px solid var(--border);border-radius:var(--radius);background:var(--bg-secondary);">
                <div style="font-size:12px;font-weight:600;color:var(--text-primary);margin-bottom:12px;">Performance vs targets</div>
                <div v-for="bar in detailLeftBars" :key="bar.label" style="margin-bottom:13px;">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-secondary);margin-bottom:4px;">
                    <span>{{ bar.label }}</span>
                    <span :style="'font-weight:600;color:' + bar.color + ';'">{{ bar.value }} <span style="font-weight:400;color:var(--text-tertiary);">/ target {{ bar.target }}</span></span>
                  </div>
                  <div style="height:9px;border-radius:6px;background:var(--bg-tertiary);overflow:hidden;">
                    <div :style="{ height:'100%', width: bar.pct + '%', background: bar.color, borderRadius:'6px', transition:'width .5s' }"></div>
                  </div>
                </div>
              </div>

              <!-- Right: 5 bars + notes -->
              <div style="display:flex;flex-direction:column;gap:12px;">
                <div style="padding:14px;border:1px solid var(--border);border-radius:var(--radius);background:var(--bg-secondary);flex:1;">
                  <div v-for="bar in detailRightBars" :key="bar.label" style="margin-bottom:13px;">
                    <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-secondary);margin-bottom:4px;">
                      <span>{{ bar.label }}</span>
                      <span :style="'font-weight:600;color:' + bar.color + ';'">{{ bar.value }} <span style="font-weight:400;color:var(--text-tertiary);">/ target {{ bar.target }}</span></span>
                    </div>
                    <div style="height:9px;border-radius:6px;background:var(--bg-tertiary);overflow:hidden;">
                      <div :style="{ height:'100%', width: bar.pct + '%', background: bar.color, borderRadius:'6px', transition:'width .5s' }"></div>
                    </div>
                  </div>
                </div>
                <div style="padding:13px;border:1px solid var(--border);border-radius:var(--radius);">
                  <div style="font-size:11px;color:var(--text-tertiary);margin-bottom:5px;font-weight:500;">Week notes</div>
                  <div style="font-size:13px;line-height:1.6;color:var(--text-secondary);">
                    <template v-if="selectedEntry.notes">{{ selectedEntry.notes }}</template>
                    <em v-else style="color:var(--text-tertiary);">No notes added.</em>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div><!-- /weekly -->

      <!-- ══ MONTHLY VIEW ══ -->
      <div v-if="currentView === 'monthly'">
        <div class="card" style="padding:0;overflow-x:auto;width:100%;max-width:none;">
          <table class="scorecard-table" style="width:100%;table-layout:auto;">
            <thead>
              <tr>
                <th style="padding-left:14px;min-width:200px;">Metric</th>
                <th>Target</th>
                <th v-for="(mo, i) in MONTHS" :key="mo.key"
                    :style="i === currentMonthIdx ? 'text-align:center;font-weight:700;' : (i > currentMonthIdx ? 'text-align:center;color:var(--text-tertiary);' : 'text-align:center;')">
                  {{ mo.short }}{{ i === currentMonthIdx ? ' ●' : '' }}
                </th>
                <th style="text-align:center;color:var(--purple);font-weight:600;">YTD avg</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in MONTHLY_METRICS" :key="m.key">
                <td style="padding-left:14px;" class="metric-name">{{ m.label }}</td>
                <td>{{ m.target }}</td>
                <td v-for="(mo, i) in MONTHS" :key="mo.key"
                    :class="['week-cell', (!monthlyData[rangeYear + '-' + mo.pad]) ? '' : weekCellClass(m, monthlyData[rangeYear + '-' + mo.pad][m.key])]"
                    :style="i === currentMonthIdx ? 'font-weight:700;' : ''">
                  {{ !monthlyData[rangeYear + '-' + mo.pad] ? '—' : (fmtMetricVal(m, monthlyData[rangeYear + '-' + mo.pad][m.key]) + (i === currentMonthIdx ? '*' : '')) }}
                </td>
                <td class="week-cell" style="background:var(--purple-bg);color:var(--purple);font-weight:600;">
                  {{ fmtMetricVal(m, monthlyYtdAvg(m)) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div style="font-size:11px;color:var(--text-tertiary);margin-top:6px;">* Current month is in progress.</div>
      </div><!-- /monthly -->

      <!-- ══ QUARTERLY VIEW ══ -->
      <div v-if="currentView === 'quarterly'">
        <div class="card" style="padding:0;overflow-x:auto;width:100%;max-width:none;">
          <table class="scorecard-table" style="width:100%;table-layout:auto;">
            <thead>
              <tr>
                <th style="padding-left:14px;min-width:200px;">Metric</th>
                <th>Annual target</th>
                <th v-for="q in quarterCols" :key="q.key"
                    :style="q.isCurrent ? 'text-align:center;font-weight:700;' : (q.isFuture ? 'text-align:center;color:var(--text-tertiary);' : 'text-align:center;')">
                  {{ q.label }}{{ q.isCurrent ? ' ●' : '' }}
                </th>
                <th style="text-align:center;color:var(--purple);font-weight:600;">YTD avg</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in QUARTERLY_METRICS" :key="m.key">
                <td style="padding-left:14px;" class="metric-name">{{ m.label }}</td>
                <td>{{ m.annualTarget }}</td>
                <td v-for="q in quarterCols" :key="q.key"
                    :class="['week-cell', (q.isFuture || !quarterlyData[q.key]) ? '' : weekCellClass(m, quarterlyData[q.key][m.key])]"
                    :style="q.isCurrent ? 'font-weight:700;' : ''">
                  {{ (q.isFuture || !quarterlyData[q.key]) ? '—' : (fmtMetricVal(m, quarterlyData[q.key][m.key]) + (q.isCurrent ? '*' : '')) }}
                </td>
                <td class="week-cell" style="background:var(--purple-bg);color:var(--purple);font-weight:600;">
                  {{ fmtMetricVal(m, quarterlyYtdAvg(m)) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div style="font-size:11px;color:var(--text-tertiary);margin-top:6px;">* Current quarter is in progress.</div>
      </div><!-- /quarterly -->

      <!-- ══ YEARLY VIEW ══ -->
      <div v-if="currentView === 'yearly'">
        <div class="card" style="padding:0;overflow-x:auto;width:100%;max-width:none;">
          <table class="scorecard-table" style="width:100%;table-layout:auto;">
            <thead>
              <tr>
                <th style="padding-left:14px;min-width:200px;">Metric</th>
                <th>Target</th>
                <th v-for="yr in yearCols" :key="yr.year"
                    :style="yr.year === currentYear ? 'text-align:center;font-weight:700;' : (yr.year > currentYear ? 'text-align:center;color:var(--text-tertiary);' : 'text-align:center;')">
                  {{ yr.year }}{{ yr.year === currentYear ? ' ●' : '' }}
                </th>
                <th style="text-align:center;color:var(--purple);font-weight:600;">Trend</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in YEARLY_METRICS" :key="m.key">
                <td style="padding-left:14px;" class="metric-name">{{ m.label }}</td>
                <td>{{ m.target }}</td>
                <td v-for="yr in yearCols" :key="yr.year"
                    :class="['week-cell', (yr.year > currentYear || !yearlyData[yr.year]) ? '' : weekCellClass(m, yearlyData[yr.year][m.key])]"
                    :style="yr.year === currentYear ? 'font-weight:700;' : ''">
                  {{ (yr.year > currentYear || !yearlyData[yr.year]) ? '—' : (fmtMetricVal(m, yearlyData[yr.year][m.key]) + (yr.year === currentYear ? '*' : '')) }}
                </td>
                <td class="week-cell" :style="trendStyle(m)">{{ trendLabel(m) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div style="font-size:11px;color:var(--text-tertiary);margin-top:6px;">* Current year is YTD.</div>
      </div><!-- /yearly -->

    </template><!-- /loaded -->

    <!-- ══ ENTRY MODAL ══ -->
    <div v-if="showModal" style="position:fixed;inset:0;background:rgba(0,0,0,.42);z-index:9000;display:flex;align-items:center;justify-content:center;" @click.self="closeModal()">
      <div style="background:var(--bg-primary);border-radius:var(--radius-lg);width:680px;max-width:96vw;box-shadow:0 12px 48px rgba(0,0,0,.18);overflow:hidden;" @click.stop>
        <div style="padding:16px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;">
          <div>
            <div style="font-size:15px;font-weight:700;">{{ editingEntry ? 'Edit weekly score data' : 'Enter weekly score data' }}</div>
            <div style="font-size:12px;color:var(--text-tertiary);margin-top:2px;">Manual weekly metrics for the scorecard table.</div>
          </div>
          <button type="button" @click="closeModal()" style="border:none;background:none;cursor:pointer;font-size:20px;color:var(--text-secondary);line-height:1;">&times;</button>
        </div>
        <div style="padding:18px 20px;overflow-y:auto;max-height:70vh;">
          <!-- Week info -->
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <label class="form-group"><span class="form-label">Week label</span><input v-model="form.week_label" class="form-input" placeholder="W18 2026"></label>
            <label class="form-group"><span class="form-label">Week ending</span><input v-model="form.week_start_date" type="date" class="form-input"></label>
          </div>
          <!-- Volume -->
          <div class="sc-section-label">Volume</div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
            <label class="form-group"><span class="form-label">Tickets joined</span><input v-model.number="form.tickets_joined" type="number" class="form-input" placeholder="35"></label>
            <label class="form-group"><span class="form-label">Tickets resolved</span><input v-model.number="form.tickets_resolved" type="number" class="form-input" placeholder="35"></label>
          </div>
          <!-- Speed -->
          <div class="sc-section-label">Speed</div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
            <label class="form-group"><span class="form-label">Avg first response (min)</span><input v-model.number="form.first_response_avg" type="number" class="form-input" placeholder="400"></label>
            <label class="form-group"><span class="form-label">Avg response time (hrs)</span><input v-model.number="form.avg_response_time" type="number" step="0.1" class="form-input" placeholder="15"></label>
            <label class="form-group"><span class="form-label">Avg resolution time (days)</span><input v-model.number="form.avg_resolution_time" type="number" step="0.1" class="form-input" placeholder="4.75"></label>
            <label class="form-group"><span class="form-label">Avg replies to resolve</span><input v-model.number="form.replies_to_resolve" type="number" step="0.1" class="form-input" placeholder="3.5"></label>
            <label class="form-group"><span class="form-label">Resolved on first reply %</span><input v-model.number="form.resolved_first_reply_pct" type="number" class="form-input" placeholder="28"></label>
          </div>
          <!-- Quality -->
          <div class="sc-section-label">Quality &amp; Outreach</div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
            <label class="form-group"><span class="form-label">CSAT %</span><input v-model.number="form.csat_score" type="number" class="form-input" placeholder="65"></label>
            <label class="form-group"><span class="form-label">TrustPilot requests</span><input v-model.number="form.trustpilot_requests" type="number" class="form-input" placeholder="6"></label>
            <label class="form-group"><span class="form-label">Escalations to T3</span><input v-model.number="form.escalations_t3" type="number" class="form-input" placeholder="0"></label>
            <label class="form-group"><span class="form-label">AI bot feedback rate %</span><input v-model.number="form.ai_bot_feedback" type="number" class="form-input" placeholder="80"></label>
          </div>
          <!-- Notes -->
          <label class="form-group"><span class="form-label">Notes</span><textarea v-model="form.notes" class="form-input" style="height:76px;resize:none;" placeholder="What happened this week?"></textarea></label>
        </div>
        <div style="padding:14px 20px;border-top:1px solid var(--border);background:var(--bg-secondary);display:flex;justify-content:flex-end;gap:8px;">
          <button type="button" class="btn btn-secondary btn-sm" @click="closeModal()">Cancel</button>
          <button type="button" class="btn btn-primary btn-sm" :disabled="saving" @click="saveEntry()">
            {{ saving ? 'Saving…' : 'Save week data' }}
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
import { ref, reactive, computed, onMounted } from 'vue'
import { useApi } from '../composables/useApi.js'

const { get, post, put, del } = useApi()

// ── Google Sheets sync state ───────────────────────────────────────────────────
const syncStatus = reactive({
  hasCredentials: false,
  connected:      false,
  connecting:     false,
  syncing:        false,
  lastSync:       '',
})
const ownerName = ref('Rezwan')

async function loadSyncStatus() {
  try {
    const res = await get('settings')
    if (res?.success) {
      const d = res.data || {}
      syncStatus.hasCredentials = !!(d.google_client_id && d.google_sheet_id)
      syncStatus.connected      = d.google_connected === '1'
      syncStatus.lastSync       = d.google_last_sync || ''
      ownerName.value           = d.google_owner_name || 'Rezwan'
    }
  } catch { /* silent */ }
}

async function connectGoogle() {
  syncStatus.connecting = true
  try {
    const res = await get('google/auth-url')
    if (!res?.success) { toast(res?.message || 'Could not get Google auth URL.'); return }

    const popup = window.open(res.data.url, 'tw-google-auth', 'width=520,height=640,left=200,top=80')

    const handler = (e) => {
      if (e.data?.type !== 'tw-google-auth') return
      window.removeEventListener('message', handler)
      if (e.data.success) {
        toast('Google Sheets connected!')
        loadSyncStatus()
      } else {
        toast('Google connection failed. Please try again.')
      }
      syncStatus.connecting = false
    }
    window.addEventListener('message', handler)

    // Fallback: if popup closed without postMessage (user closed manually)
    const check = setInterval(() => {
      if (!popup || popup.closed) {
        clearInterval(check)
        window.removeEventListener('message', handler)
        syncStatus.connecting = false
        loadSyncStatus()
      }
    }, 800)
  } catch {
    toast('Network error. Please try again.')
    syncStatus.connecting = false
  }
}

async function syncNow() {
  syncStatus.syncing = true
  try {
    const res = await post('scorecard-entries/sync', {})
    if (res?.success) {
      toast(`Sync complete — ${res.data.imported} new, ${res.data.updated} updated.`)
      syncStatus.lastSync = res.data.synced_at || ''
      await load()
    } else {
      toast(res?.message || 'Sync failed. Please try again.')
    }
  } catch {
    toast('Network error during sync.')
  } finally {
    syncStatus.syncing = false
  }
}

async function disconnectGoogle() {
  if (!confirm('Disconnect Google Sheets? You can reconnect at any time.')) return
  const res = await post('google/disconnect', {})
  if (res?.success) {
    toast('Google account disconnected.')
    await loadSyncStatus()
  } else {
    toast(res?.message || 'Failed to disconnect.')
  }
}

function fmtSyncDate(str) {
  if (!str) return 'Never'
  const d = new Date(str)
  if (isNaN(d.getTime())) return str
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
    + ' at ' + d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' })
}

// ── State ──────────────────────────────────────────────────────────────────────
const entries       = ref([])
const loading       = ref(true)
const error         = ref('')
const currentView   = ref('weekly')
const showModal     = ref(false)
const saving        = ref(false)
const selectedEntry = ref(null)
const editingEntry  = ref(null)
const toastMsg      = ref('')

const now = new Date()
const currentYear     = now.getFullYear()
const currentMonthIdx = now.getMonth()
const currentQuarter  = Math.floor(currentMonthIdx / 3) + 1

const currentMonthPad    = String(currentMonthIdx + 1).padStart(2, '0')
const currentMonthLast   = new Date(currentYear, currentMonthIdx + 1, 0).getDate()
const currentMonthName   = new Date(currentYear, currentMonthIdx, 1).toLocaleDateString('en-US', { month: 'short' })

const _defaultFrom = `${currentYear}-${currentMonthPad}-01`
const _defaultTo   = `${currentYear}-${currentMonthPad}-${currentMonthLast}`

// Staged: bound to date inputs only — empty on load so inputs appear blank
const dateFrom = ref('')
const dateTo   = ref('')

// Committed: what weeklyColumns actually filters on
const appliedFrom = ref(_defaultFrom)
const appliedTo   = ref(_defaultTo)

const rangeLabel = ref(`Showing: ${currentMonthName} 1 – ${currentMonthName} ${currentMonthLast}, ${currentYear}`)

const VIEWS = ['weekly', 'monthly', 'quarterly', 'yearly']

// ── Metric definitions ─────────────────────────────────────────────────────────
const WEEKLY_METRICS = [
  { key: 'tickets_joined',           label: 'Tickets joined',            source: 'Manual', target: '≥ 35/wk',  targetVal: 35,   dir: 'gte' },
  { key: 'tickets_resolved',         label: 'Tickets resolved',          source: 'Manual', target: '≥ 35/wk',  targetVal: 35,   dir: 'gte' },
  { key: 'first_response_avg',       label: 'Avg first response (min)',  source: 'Manual', target: '< 400 min', targetVal: 400,  dir: 'lt'  },
  { key: 'avg_response_time',        label: 'Avg response time (hrs)',   source: 'Manual', target: '< 15 hrs',  targetVal: 15,   dir: 'lt',  fmt: 'hours' },
  { key: 'avg_resolution_time',      label: 'Avg resolution time',       source: 'Manual', target: '< 4d 18h',  targetVal: 4.75, dir: 'lt',  fmt: 'days'  },
  { key: 'replies_to_resolve',       label: 'Avg replies to resolve',    source: 'Auto',   target: '< 3.5',     targetVal: 3.5,  dir: 'lt'  },
  { key: 'resolved_first_reply_pct', label: 'Resolved on first reply %', source: 'Auto',   target: '≥ 28%',     targetVal: 28,   dir: 'gte', fmt: 'pct' },
  { key: 'csat_score',               label: 'CSAT score',                source: 'Manual', target: '≥ 65%',     targetVal: 65,   dir: 'gte', fmt: 'pct' },
  { key: 'escalations_t3',           label: 'Escalations to T3',         source: 'Manual', target: '< 1/wk',    targetVal: 1,    dir: 'lte' },
  { key: 'trustpilot_requests',      label: 'TrustPilot requests',       source: 'Manual', target: '≥ 6/wk',    targetVal: 6,    dir: 'gte' },
  { key: 'ai_bot_feedback',          label: 'AI bot feedback rate',      source: 'Auto',   target: '≥ 80%',     targetVal: 80,   dir: 'gte', fmt: 'pct' },
]

const MONTHLY_METRICS = [
  { key: 'tickets_joined',           label: 'Tickets joined',            target: '≥ 140',    targetVal: 140,  dir: 'gte' },
  { key: 'tickets_resolved',         label: 'Tickets resolved',          target: '≥ 140',    targetVal: 140,  dir: 'gte' },
  { key: 'first_response_avg',       label: 'Avg first response (min)',  target: '< 400',    targetVal: 400,  dir: 'lt'  },
  { key: 'avg_response_time',        label: 'Avg response time (hrs)',   target: '< 15 hrs', targetVal: 15,   dir: 'lt',  fmt: 'hours' },
  { key: 'avg_resolution_time',      label: 'Avg resolution time',       target: '< 4d 18h', targetVal: 4.75, dir: 'lt',  fmt: 'days'  },
  { key: 'replies_to_resolve',       label: 'Avg replies to resolve',    target: '< 3.5',    targetVal: 3.5,  dir: 'lt'  },
  { key: 'resolved_first_reply_pct', label: 'Resolved on first reply %', target: '≥ 28%',    targetVal: 28,   dir: 'gte', fmt: 'pct'   },
  { key: 'csat_score',               label: 'CSAT score',                target: '≥ 65%',    targetVal: 65,   dir: 'gte', fmt: 'pct'   },
  { key: 'escalations_t3',           label: 'Escalations to T3',         target: '< 4/mo',   targetVal: 4,    dir: 'lt'   },
  { key: 'trustpilot_requests',      label: 'TrustPilot requests',       target: '≥ 24/mo',  targetVal: 24,   dir: 'gte'  },
  { key: 'ai_bot_feedback',          label: 'AI bot feedback rate',      target: '≥ 80%',    targetVal: 80,   dir: 'gte', fmt: 'pct'   },
]

const QUARTERLY_METRICS = [
  { key: 'tickets_joined',           label: 'Tickets joined',            annualTarget: '≥ 420/qtr',  targetVal: 420,  dir: 'gte' },
  { key: 'tickets_resolved',         label: 'Tickets resolved',          annualTarget: '≥ 420/qtr',  targetVal: 420,  dir: 'gte' },
  { key: 'first_response_avg',       label: 'Avg first response (min)',  annualTarget: '< 400 min',  targetVal: 400,  dir: 'lt'  },
  { key: 'avg_response_time',        label: 'Avg response time (hrs)',   annualTarget: '< 15 hrs',   targetVal: 15,   dir: 'lt',  fmt: 'hours' },
  { key: 'avg_resolution_time',      label: 'Avg resolution time',       annualTarget: '< 4d 18h',   targetVal: 4.75, dir: 'lt',  fmt: 'days'  },
  { key: 'replies_to_resolve',       label: 'Avg replies to resolve',    annualTarget: '< 3.5',      targetVal: 3.5,  dir: 'lt'  },
  { key: 'resolved_first_reply_pct', label: 'Resolved on first reply %', annualTarget: '≥ 28%',      targetVal: 28,   dir: 'gte', fmt: 'pct'   },
  { key: 'csat_score',               label: 'CSAT score',                annualTarget: '≥ 65%',      targetVal: 65,   dir: 'gte', fmt: 'pct'   },
  { key: 'escalations_t3',           label: 'Escalations to T3',         annualTarget: '< 13/qtr',   targetVal: 13,   dir: 'lt'  },
  { key: 'trustpilot_requests',      label: 'TrustPilot requests',       annualTarget: '≥ 78/qtr',   targetVal: 78,   dir: 'gte' },
  { key: 'ai_bot_feedback',          label: 'AI bot feedback rate',      annualTarget: '≥ 80%',      targetVal: 80,   dir: 'gte', fmt: 'pct'   },
]

const YEARLY_METRICS = [
  { key: 'tickets_joined',           label: 'Tickets joined / yr',       target: '≥ 1,820',  targetVal: 1820, dir: 'gte' },
  { key: 'tickets_resolved',         label: 'Tickets resolved / yr',     target: '≥ 1,820',  targetVal: 1820, dir: 'gte' },
  { key: 'first_response_avg',       label: 'Avg first response (min)',  target: '< 400',    targetVal: 400,  dir: 'lt'  },
  { key: 'avg_response_time',        label: 'Avg response time (hrs)',   target: '< 15 hrs', targetVal: 15,   dir: 'lt',  fmt: 'hours' },
  { key: 'avg_resolution_time',      label: 'Avg resolution time',       target: '< 4d 18h', targetVal: 4.75, dir: 'lt',  fmt: 'days'  },
  { key: 'replies_to_resolve',       label: 'Avg replies to resolve',    target: '< 3.5',    targetVal: 3.5,  dir: 'lt'  },
  { key: 'resolved_first_reply_pct', label: 'Resolved on first reply %', target: '≥ 28%',    targetVal: 28,   dir: 'gte', fmt: 'pct'   },
  { key: 'csat_score',               label: 'CSAT score',                target: '≥ 65%',    targetVal: 65,   dir: 'gte', fmt: 'pct'   },
  { key: 'escalations_t3',           label: 'Escalations to T3',         target: '< 52/yr',  targetVal: 52,   dir: 'lt'  },
  { key: 'trustpilot_requests',      label: 'TrustPilot requests',       target: '≥ 312/yr', targetVal: 312,  dir: 'gte' },
  { key: 'ai_bot_feedback',          label: 'AI bot feedback rate',      target: '≥ 80%',    targetVal: 80,   dir: 'gte', fmt: 'pct'   },
]

const MONTHS = [
  { short: 'Jan', pad: '01' }, { short: 'Feb', pad: '02' }, { short: 'Mar', pad: '03' },
  { short: 'Apr', pad: '04' }, { short: 'May', pad: '05' }, { short: 'Jun', pad: '06' },
  { short: 'Jul', pad: '07' }, { short: 'Aug', pad: '08' }, { short: 'Sep', pad: '09' },
  { short: 'Oct', pad: '10' }, { short: 'Nov', pad: '11' }, { short: 'Dec', pad: '12' },
]

// ── Form ───────────────────────────────────────────────────────────────────────
const emptyForm = () => ({
  week_label: '', week_start_date: '',
  tickets_joined: '', tickets_resolved: '',
  first_response_avg: '', avg_response_time: '', avg_resolution_time: '',
  resolved_first_reply_pct: '', replies_to_resolve: '',
  csat_score: '', trustpilot_requests: '', escalations_t3: '',
  ai_bot_feedback: '', notes: '',
})
const form = ref(emptyForm())

// ── Quick range presets ────────────────────────────────────────────────────────
const quickRanges = computed(() => {
  const y = currentYear
  const m = String(currentMonthIdx + 1).padStart(2, '0')
  const prevM = String(currentMonthIdx === 0 ? 12 : currentMonthIdx).padStart(2, '0')
  const prevY = currentMonthIdx === 0 ? y - 1 : y
  const lastDayThisMonth = new Date(y, currentMonthIdx + 1, 0).getDate()
  const lastDayPrevMonth = new Date(prevY, currentMonthIdx, 0).getDate()
  const q2From = `${y}-04-01`, q2To = `${y}-06-30`
  const q1From = `${y}-01-01`, q1To = `${y}-03-31`
  return [
    { key: 'thisweek',  label: 'This week',  from: `${y}-${m}-01`, to: `${y}-${m}-${lastDayThisMonth}`, view: 'weekly',    rangeLabel: `Showing: ${MONTHS[currentMonthIdx].short} ${y}` },
    { key: 'lastweek',  label: 'Last week',  from: `${prevY}-${prevM}-01`, to: `${prevY}-${prevM}-${lastDayPrevMonth}`, view: 'weekly', rangeLabel: `Showing: ${MONTHS[currentMonthIdx === 0 ? 11 : currentMonthIdx - 1].short} ${prevY}` },
    { key: 'thismonth', label: 'This month', from: `${y}-${m}-01`, to: `${y}-${m}-${lastDayThisMonth}`, view: 'monthly',   rangeLabel: `Showing: ${MONTHS[currentMonthIdx].short} ${y}` },
    { key: 'lastmonth', label: 'Last month', from: `${prevY}-${prevM}-01`, to: `${prevY}-${prevM}-${lastDayPrevMonth}`, view: 'monthly', rangeLabel: `Showing: ${MONTHS[currentMonthIdx === 0 ? 11 : currentMonthIdx - 1].short} ${prevY}` },
    { key: 'q2',        label: 'Q2 2026',    from: q2From, to: q2To, view: 'weekly',    rangeLabel: 'Showing: Q2 2026 (Apr – Jun)' },
    { key: 'q1',        label: 'Q1 2026',    from: q1From, to: q1To, view: 'quarterly', rangeLabel: 'Showing: Q1 2026 (Jan – Mar)' },
    { key: 'thisyear',  label: String(y),    from: `${y}-01-01`, to: `${y}-12-31`, view: 'yearly', rangeLabel: `Showing: Full year ${y}` },
  ]
})

// ── Computed ───────────────────────────────────────────────────────────────────
const rangeYear = computed(() => {
  if (appliedFrom.value) return parseInt(appliedFrom.value.slice(0, 4))
  return currentYear
})

const weeklyColumns = computed(() => {
  if (!appliedFrom.value && !appliedTo.value) return entries.value
  return entries.value.filter(e => {
    if (!e.week_start_date) return true
    if (appliedFrom.value && e.week_start_date < appliedFrom.value) return false
    if (appliedTo.value && e.week_start_date > appliedTo.value) return false
    return true
  })
})

const emptyWeekCols = computed(() => {
  const shown = weeklyColumns.value.length
  return shown < 3 ? Math.max(0, 3 - shown) : 0
})

const monthlyData = computed(() => {
  const groups = {}
  entries.value.forEach(e => {
    if (!e.week_start_date) return
    const key = e.week_start_date.slice(0, 7)
    if (!groups[key]) groups[key] = []
    groups[key].push(e)
  })
  const result = {}
  Object.entries(groups).forEach(([k, wks]) => { result[k] = aggregateEntries(wks) })
  return result
})

const quarterlyData = computed(() => {
  const groups = {}
  entries.value.forEach(e => {
    if (!e.week_start_date) return
    const yr = parseInt(e.week_start_date.slice(0, 4))
    const mo = parseInt(e.week_start_date.slice(5, 7))
    const q = Math.floor((mo - 1) / 3) + 1
    const key = `Q${q} ${yr}`
    if (!groups[key]) groups[key] = []
    groups[key].push(e)
  })
  const result = {}
  Object.entries(groups).forEach(([k, wks]) => {
    const agg = aggregateEntries(wks)
    agg.tickets_joined_wk = wks.length ? agg.tickets_joined / wks.length : null
    agg.trustpilot_wk     = wks.length ? agg.trustpilot_requests / wks.length : null
    result[k] = agg
  })
  return result
})

const yearlyData = computed(() => {
  const groups = {}
  entries.value.forEach(e => {
    if (!e.week_start_date) return
    const yr = e.week_start_date.slice(0, 4)
    if (!groups[yr]) groups[yr] = []
    groups[yr].push(e)
  })
  const result = {}
  Object.entries(groups).forEach(([yr, wks]) => { result[parseInt(yr)] = aggregateEntries(wks) })
  return result
})

const quarterCols = computed(() => {
  const cols = []
  const years = [currentYear - 1, currentYear]
  years.forEach(yr => {
    for (let q = 1; q <= 4; q++) {
      const key = `Q${q} ${yr}`
      const qStart = new Date(yr, (q - 1) * 3, 1)
      const isCurrent = yr === currentYear && q === currentQuarter
      const isFuture  = qStart > now
      cols.push({ key, label: key, isCurrent, isFuture })
    }
  })
  return cols
})

const yearCols = computed(() => {
  const cols = []
  for (let yr = currentYear - 3; yr <= currentYear; yr++) cols.push({ year: yr })
  return cols
})

const monthlyMetricCards = computed(() => {
  const key = `${rangeYear.value}-${String(currentMonthIdx + 1).padStart(2, '0')}`
  const d = monthlyData.value[key] || {}
  const mo = MONTHS[currentMonthIdx].short
  const g = 'var(--success)', r = 'var(--danger)', w = 'var(--warning)'
  return [
    { label: `Tickets joined (${mo})`,   value: d.tickets_joined ?? 0, target: 'Target ≥ 140/mo', color: (d.tickets_joined ?? 0) >= 140 ? g : r },
    { label: `Tickets resolved (${mo})`, value: d.tickets_resolved ?? 0, target: 'Target ≥ 140/mo', color: (d.tickets_resolved ?? 0) >= 140 ? g : r },
    { label: `Avg FRT (${mo})`,          value: (d.first_response_avg ?? 0) + ' min', target: 'Target < 400', color: (d.first_response_avg ?? 999) < 400 ? g : w },
    { label: `Avg replies (${mo})`,      value: d.replies_to_resolve !== null ? (d.replies_to_resolve?.toFixed(1) ?? '—') : '—', target: 'Target < 3.5', color: (d.replies_to_resolve ?? 99) < 3.5 ? g : w },
    { label: `CSAT (${mo})`,             value: d.csat_score !== null ? d.csat_score + '%' : '—', target: 'Target ≥ 65%', color: (d.csat_score ?? 0) >= 65 ? g : r },
  ]
})

const quarterlyMetricCards = computed(() => {
  const key = `Q${currentQuarter} ${currentYear}`
  const d = quarterlyData.value[key] || {}
  const g = 'var(--success)', r = 'var(--danger)', w = 'var(--warning)'
  return [
    { label: `Q${currentQuarter} tickets joined`, value: d.tickets_joined ?? 0, target: `of ≥ 420 target`, color: (d.tickets_joined ?? 0) >= 420 ? g : w },
    { label: `Q${currentQuarter} avg replies`,    value: d.replies_to_resolve !== null ? (d.replies_to_resolve?.toFixed(1) ?? '—') : '—', target: 'Target < 3.5', color: (d.replies_to_resolve ?? 99) < 3.5 ? g : w },
    { label: `Q${currentQuarter - 1 || 4} CSAT avg`, value: '—', target: 'Target ≥ 65%', color: g },
    { label: `Q${currentQuarter} CSAT (so far)`, value: d.csat_score !== null ? d.csat_score + '%' : '—', target: 'Target ≥ 65%', color: (d.csat_score ?? 0) >= 65 ? g : r },
    { label: `AI feedback Q${currentQuarter}`,   value: d.ai_bot_feedback !== null ? d.ai_bot_feedback + '%' : '—', target: 'Target ≥ 80%', color: (d.ai_bot_feedback ?? 0) >= 80 ? g : r },
  ]
})

const yearlyMetricCards = computed(() => {
  const d    = yearlyData.value[currentYear] || {}
  const prev = yearlyData.value[currentYear - 1] || {}
  const g = 'var(--success)', w = 'var(--warning)'
  return [
    { label: `${currentYear - 1} tickets resolved`, value: (prev.tickets_resolved ?? 0).toLocaleString(), target: 'Target ≥ 1,820', color: (prev.tickets_resolved ?? 0) >= 1820 ? g : w },
    { label: `${currentYear - 1} avg CSAT`,         value: prev.csat_score !== null ? prev.csat_score + '%' : '—', target: 'Target ≥ 65%', color: (prev.csat_score ?? 0) >= 65 ? g : w },
    { label: `${currentYear - 1} avg replies`,      value: prev.replies_to_resolve !== null ? (prev.replies_to_resolve?.toFixed(1) ?? '—') : '—', target: 'Target < 3.5', color: (prev.replies_to_resolve ?? 99) < 3.5 ? g : w },
    { label: `${currentYear} YTD avg replies`,      value: d.replies_to_resolve !== null ? (d.replies_to_resolve?.toFixed(1) ?? '—') : '—', target: 'Target < 3.5', color: (d.replies_to_resolve ?? 99) < 3.5 ? g : w },
    { label: `${currentYear} YTD CSAT`,             value: d.csat_score !== null ? d.csat_score + '%' : '—', target: 'Target ≥ 65%', color: (d.csat_score ?? 0) >= 65 ? g : w },
  ]
})

// ── Detail panel computeds ─────────────────────────────────────────────────────
function detailColor(m, v) {
  if (v === null || v === undefined) return '#9C8878'
  return isGreen(m, v) ? '#1a8a56' : '#d42b2b'
}

function detailBarFill(v, max) {
  if (v === null || v === undefined) return 0
  return Math.round(Math.min(1, Number(v) / max) * 100)
}

const detailKpiCards = computed(() => {
  const e = selectedEntry.value
  if (!e) return []
  const g = '#1a8a56', r = '#d42b2b', n = '#9C8878'
  return [
    { label: 'Tickets joined',   value: e.tickets_joined,  target: '≥ 35',    color: e.tickets_joined >= 35  ? g : r },
    { label: 'Tickets resolved', value: e.tickets_resolved,target: '≥ 35',    color: e.tickets_resolved >= 35 ? g : r },
    { label: 'First response',   value: (e.first_response_avg ?? '—') + ' min', target: '< 400 min', color: (e.first_response_avg ?? 999) < 400 ? g : r },
    { label: 'Avg replies',      value: e.replies_to_resolve ?? '—',  target: '< 3.5',   color: e.replies_to_resolve !== null ? (e.replies_to_resolve < 3.5 ? g : r) : n },
    { label: 'CSAT',             value: e.csat_score !== null ? e.csat_score + '%' : '—', target: '≥ 65%', color: e.csat_score !== null ? (e.csat_score >= 65 ? g : r) : n },
    { label: 'TrustPilot',       value: e.trustpilot_requests, target: '≥ 6/wk', color: e.trustpilot_requests >= 6 ? g : r },
  ]
})

const detailLeftBars = computed(() => {
  const e = selectedEntry.value
  if (!e) return []
  const g = '#1a8a56', r = '#d42b2b', n = '#9C8878'
  const respOk = e.avg_response_time !== null ? (e.avg_response_time < 15 ? g : r) : n
  const resOk  = e.avg_resolution_time !== null ? (e.avg_resolution_time < 4.75 ? g : r) : n
  return [
    { label: 'Tickets joined',           value: e.tickets_joined,     target: '≥ 35',      color: e.tickets_joined >= 35  ? g : r,  pct: detailBarFill(e.tickets_joined, 50) },
    { label: 'Tickets resolved',         value: e.tickets_resolved,   target: '≥ 35',      color: e.tickets_resolved >= 35 ? g : r, pct: detailBarFill(e.tickets_resolved, 50) },
    { label: 'Avg first response (min)', value: (e.first_response_avg ?? '—') + ' min', target: '< 400', color: (e.first_response_avg ?? 999) < 400 ? g : r, pct: detailBarFill(e.first_response_avg, 800) },
    { label: 'Avg response time',        value: e.avg_response_time !== null ? e.avg_response_time + ' hrs' : '—',  target: '< 15 hrs',  color: respOk, pct: detailBarFill(e.avg_response_time, 30) },
    { label: 'Avg resolution time',      value: e.avg_resolution_time !== null ? e.avg_resolution_time + 'd' : '—', target: '< 4d 18h', color: resOk, pct: detailBarFill(e.avg_resolution_time, 14) },
    { label: 'Avg replies to resolve',   value: e.replies_to_resolve ?? '—', target: '< 3.5', color: e.replies_to_resolve !== null ? (e.replies_to_resolve < 3.5 ? g : r) : n, pct: detailBarFill(e.replies_to_resolve, 7) },
  ]
})

const detailRightBars = computed(() => {
  const e = selectedEntry.value
  if (!e) return []
  const g = '#1a8a56', r = '#d42b2b', n = '#9C8878'
  return [
    { label: 'Resolved on first reply %', value: e.resolved_first_reply_pct !== null ? e.resolved_first_reply_pct + '%' : '—', target: '≥ 28%',  color: e.resolved_first_reply_pct !== null ? (e.resolved_first_reply_pct >= 28 ? g : r) : n, pct: detailBarFill(e.resolved_first_reply_pct, 100) },
    { label: 'CSAT score',                value: e.csat_score !== null ? e.csat_score + '%' : '—', target: '≥ 65%', color: e.csat_score !== null ? (e.csat_score >= 65 ? g : r) : n, pct: detailBarFill(e.csat_score, 100) },
    { label: 'Escalations to T3',         value: e.escalations_t3 ?? '—', target: '< 1/wk', color: e.escalations_t3 !== null ? (e.escalations_t3 <= 1 ? g : r) : n, pct: detailBarFill(e.escalations_t3, 4) },
    { label: 'TrustPilot requests',       value: e.trustpilot_requests, target: '≥ 6/wk', color: e.trustpilot_requests >= 6 ? g : r, pct: detailBarFill(e.trustpilot_requests, 12) },
    { label: 'AI bot feedback rate',      value: e.ai_bot_feedback !== null ? e.ai_bot_feedback + '%' : '—', target: '≥ 80%', color: e.ai_bot_feedback !== null ? (e.ai_bot_feedback >= 80 ? g : r) : n, pct: detailBarFill(e.ai_bot_feedback, 100) },
  ]
})

// ── Helper functions ───────────────────────────────────────────────────────────
function aggregateEntries(wks) {
  const sumKeys = ['tickets_joined', 'tickets_resolved', 'trustpilot_requests', 'escalations_t3']
  const avgKeys = ['first_response_avg', 'avg_response_time', 'avg_resolution_time',
                   'resolved_first_reply_pct', 'replies_to_resolve', 'csat_score', 'ai_bot_feedback']
  const result = { _count: wks.length }
  sumKeys.forEach(k => { result[k] = wks.reduce((s, e) => s + (e[k] || 0), 0) })
  avgKeys.forEach(k => {
    const valid = wks.filter(e => e[k] !== null && e[k] !== undefined)
    result[k] = valid.length ? valid.reduce((s, e) => s + (Number(e[k]) || 0), 0) / valid.length : null
  })
  return result
}

function fmtMetricVal(m, v) {
  if (v === null || v === undefined) return '—'
  if (m.fmt === 'hours') {
    const h = Math.floor(v), mn = Math.round((v - h) * 60)
    return `${h}h ${mn}m`
  }
  if (m.fmt === 'days') {
    const d = Math.floor(v), h = Math.round((v - d) * 24)
    return `${d}d ${h}h`
  }
  if (m.fmt === 'pct') return Math.round(Number(v)) + '%'
  const n = Number(v)
  return Number.isInteger(n) ? n : parseFloat(n.toFixed(1))
}

function isGreen(m, v) {
  if (v === null || v === undefined) return null
  const n = Number(v)
  if (m.dir === 'gte') return n >= m.targetVal
  if (m.dir === 'gt')  return n >  m.targetVal
  if (m.dir === 'lte') return n <= m.targetVal
  if (m.dir === 'lt')  return n <  m.targetVal
  return null
}

function weekCellClass(m, v) {
  if (v === null || v === undefined) return ''
  const g = isGreen(m, v)
  if (g === null) return ''
  return g ? 'green' : 'red'
}

function periodAvg(m, cols) {
  const vals = cols.map(e => e[m.key]).filter(v => v !== null && v !== undefined).map(Number)
  if (!vals.length) return null
  return vals.reduce((s, v) => s + v, 0) / vals.length
}

function monthlyYtdAvg(m) {
  const vals = []
  for (let i = 0; i <= currentMonthIdx; i++) {
    const key = `${rangeYear.value}-${String(i + 1).padStart(2, '0')}`
    const d = monthlyData.value[key]
    if (d && d[m.key] !== null && d[m.key] !== undefined) vals.push(Number(d[m.key]))
  }
  return vals.length ? vals.reduce((s, v) => s + v, 0) / vals.length : null
}

function quarterlyYtdAvg(m) {
  const vals = []
  quarterCols.value.filter(q => !q.isFuture).forEach(q => {
    const d = quarterlyData.value[q.key]
    if (d) {
      const v = d[m.key]
      if (v !== null && v !== undefined) vals.push(Number(v))
    }
  })
  return vals.length ? vals.reduce((s, v) => s + v, 0) / vals.length : null
}

function trendLabel(m) {
  const vals = yearCols.value.map(y => yearlyData.value[y.year]?.[m.key]).filter(v => v !== null && v !== undefined).map(Number)
  if (vals.length < 2) return '—'
  const last = vals[vals.length - 1], prev = vals[vals.length - 2]
  const improving = (m.dir === 'gte' || m.dir === 'gt') ? last > prev : last < prev
  return improving ? '↑ Improving' : '~ Flat'
}

function trendStyle(m) {
  const lbl = trendLabel(m)
  if (lbl.includes('Improving')) return 'background:var(--success-bg);color:var(--success-text);font-weight:600;'
  if (lbl === '—') return ''
  return 'background:var(--warning-bg);color:var(--warning-text);font-weight:600;'
}

function entryStatus(e) {
  let misses = 0
  if ((e.tickets_joined || 0) < 35) misses++
  if ((e.tickets_resolved || 0) < 35) misses++
  if ((e.first_response_avg || 0) >= 400) misses++
  if (e.replies_to_resolve !== null && (e.replies_to_resolve || 0) >= 3.5) misses++
  if (e.csat_score !== null && (e.csat_score || 0) < 65) misses++
  if ((e.trustpilot_requests || 0) < 6) misses++
  return misses <= 1 ? 'Good' : misses <= 3 ? 'Watch' : 'Needs work'
}

function entryStatusStyle(e) {
  const s = entryStatus(e)
  if (s === 'Good')  return 'background:var(--success-bg);color:var(--success-text);'
  if (s === 'Watch') return 'background:var(--warning-bg);color:var(--warning-text);'
  return 'background:var(--danger-bg);color:var(--danger-text);'
}

function fmtDate(str) {
  if (!str) return '—'
  const d = new Date(str + 'T00:00:00')
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
}

function fmtShortDate(str) {
  if (!str) return ''
  const d = new Date(str + 'T00:00:00')
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
}

// ── Load ───────────────────────────────────────────────────────────────────────
async function load() {
  loading.value = true
  error.value   = ''
  try {
    const res = await get('scorecard-entries?per_page=500')
    if (res?.success) {
      entries.value = res.data?.entries || []
    } else {
      error.value = res?.message || 'Failed to load scorecard data.'
    }
  } catch {
    error.value = 'Network error loading scorecard.'
  } finally {
    loading.value = false
  }
}

function switchView(v) {
  currentView.value   = v
  selectedEntry.value = null
}

function applyDate() {
  const from = dateFrom.value, to = dateTo.value
  if (!from || !to) return
  appliedFrom.value   = from
  appliedTo.value     = to
  rangeLabel.value    = `Showing: ${fmtShortDate(from)} – ${fmtShortDate(to)}`
  selectedEntry.value = null
}

function applyQuick(q) {
  // Update both the inputs (staged) and the committed filter simultaneously
  dateFrom.value      = q.from
  dateTo.value        = q.to
  appliedFrom.value   = q.from
  appliedTo.value     = q.to
  rangeLabel.value    = q.rangeLabel
  currentView.value   = q.view
  selectedEntry.value = null
}

function openDetail(e) {
  selectedEntry.value = selectedEntry.value?.id === e.id ? null : e
}

function scrollToEntry(id) {
  const el = document.getElementById('sc-entry-' + id)
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
  const entry = entries.value.find(e => e.id === id)
  if (entry) selectedEntry.value = entry
}

function openModal(e) {
  editingEntry.value = e || null
  if (e) {
    form.value = {
      week_label:               e.week_label || '',
      week_start_date:          e.week_start_date || '',
      tickets_joined:           e.tickets_joined ?? '',
      tickets_resolved:         e.tickets_resolved ?? '',
      first_response_avg:       e.first_response_avg ?? '',
      avg_response_time:        e.avg_response_time ?? '',
      avg_resolution_time:      e.avg_resolution_time ?? '',
      resolved_first_reply_pct: e.resolved_first_reply_pct ?? '',
      replies_to_resolve:       e.replies_to_resolve ?? '',
      csat_score:               e.csat_score ?? '',
      trustpilot_requests:      e.trustpilot_requests ?? '',
      escalations_t3:           e.escalations_t3 ?? '',
      ai_bot_feedback:          e.ai_bot_feedback ?? '',
      notes:                    e.notes || '',
    }
  } else {
    form.value = emptyForm()
  }
  showModal.value = true
}

function closeModal() {
  showModal.value    = false
  editingEntry.value = null
}

async function saveEntry() {
  saving.value = true
  try {
    const payload = {
      week_label:               form.value.week_label,
      week_start_date:          form.value.week_start_date,
      tickets_joined:           form.value.tickets_joined !== '' ? Number(form.value.tickets_joined) : 0,
      tickets_resolved:         form.value.tickets_resolved !== '' ? Number(form.value.tickets_resolved) : 0,
      first_response_avg:       form.value.first_response_avg !== '' ? Number(form.value.first_response_avg) : 0,
      avg_response_time:        form.value.avg_response_time !== '' ? Number(form.value.avg_response_time) : null,
      avg_resolution_time:      form.value.avg_resolution_time !== '' ? Number(form.value.avg_resolution_time) : null,
      resolved_first_reply_pct: form.value.resolved_first_reply_pct !== '' ? Number(form.value.resolved_first_reply_pct) : null,
      replies_to_resolve:       form.value.replies_to_resolve !== '' ? Number(form.value.replies_to_resolve) : null,
      csat_score:               form.value.csat_score !== '' ? Number(form.value.csat_score) : null,
      trustpilot_requests:      form.value.trustpilot_requests !== '' ? Number(form.value.trustpilot_requests) : 0,
      escalations_t3:           form.value.escalations_t3 !== '' ? Number(form.value.escalations_t3) : 0,
      ai_bot_feedback:          form.value.ai_bot_feedback !== '' ? Number(form.value.ai_bot_feedback) : null,
      notes:                    form.value.notes,
    }
    let res
    if (editingEntry.value) {
      res = await put(`scorecard-entries/${editingEntry.value.id}`, payload)
    } else {
      res = await post('scorecard-entries', payload)
    }
    if (res?.success) {
      toast(editingEntry.value ? 'Entry updated.' : 'Entry saved.')
      closeModal()
      await load()
      if (res.data?.entry) selectedEntry.value = res.data.entry
    } else {
      toast(res?.message || 'Save failed.')
    }
  } catch {
    toast('Network error.')
  } finally {
    saving.value = false
  }
}

async function deleteEntry(e) {
  if (!confirm(`Delete ${e.week_label || 'this entry'}? This cannot be undone.`)) return
  const res = await del(`scorecard-entries/${e.id}`)
  if (res?.success) {
    if (selectedEntry.value?.id === e.id) selectedEntry.value = null
    toast('Entry deleted.')
    await load()
  } else {
    toast(res?.message || 'Delete failed.')
  }
}

function exportCsv() {
  const rows = weeklyColumns.value
  if (!rows.length) { toast('No data to export.'); return }
  const headers = ['Week','Date','Joined','Resolved','FRT (min)','Response time (hrs)',
                   'Resolution time (days)','First reply %','Replies','CSAT %',
                   'TrustPilot','Escalations T3','AI feedback %','Notes']
  const lines = [headers.join(',')]
  rows.forEach(e => {
    lines.push([
      e.week_label, e.week_start_date, e.tickets_joined, e.tickets_resolved,
      e.first_response_avg, e.avg_response_time ?? '', e.avg_resolution_time ?? '',
      e.resolved_first_reply_pct ?? '', e.replies_to_resolve ?? '', e.csat_score ?? '',
      e.trustpilot_requests, e.escalations_t3, e.ai_bot_feedback ?? '',
      `"${(e.notes || '').replace(/"/g, '""')}"`
    ].join(','))
  })
  const blob = new Blob([lines.join('\n')], { type: 'text/csv' })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = `scorecard-export-${new Date().toISOString().slice(0, 10)}.csv`
  a.click()
}

function toast(msg) {
  toastMsg.value = msg
  setTimeout(() => { toastMsg.value = '' }, 4000)
}

onMounted(() => { load(); loadSyncStatus() })
</script>

<style scoped>
/* ── View tab buttons (matches prototype .scv-btn) ─────────────────── */
.scv-btn {
  padding: 6px 14px; font-size: 12px; font-weight: 500; border: none; cursor: pointer;
  background: var(--bg-primary); color: var(--text-secondary);
  border-right: 1px solid var(--border); transition: all .15s; font-family: var(--font);
}
.scv-btn:last-child { border-right: none; }
.scv-btn:hover { background: var(--bg-tertiary); }
.scv-btn.active-scv { background: var(--accent); color: #fff; }

/* ── Quick range pills (matches prototype .sc-quick) ───────────────── */
.sc-quick {
  font-size: 11px; padding: 4px 10px; border: 1px solid var(--border); border-radius: 20px;
  background: var(--bg-secondary); cursor: pointer; color: var(--text-secondary);
  font-family: var(--font); white-space: nowrap; transition: all .15s;
}
.sc-quick:hover { background: var(--accent-light); color: var(--accent); border-color: var(--accent); }

/* ── Scorecard matrix table (matches prototype .scorecard-table) ───── */
.scorecard-table { width: 100%; }
.scorecard-table th {
  text-align: left; font-size: 11px; padding: 8px 10px;
  color: var(--text-tertiary); border-bottom: 1px solid var(--border);
}
.scorecard-table td { padding: 10px; font-size: 13px; border-bottom: 1px solid var(--border-light); }
.scorecard-table .metric-name { font-weight: 500; }

/* ── Week column header (matches prototype .sc-wk-th) ──────────────── */
.sc-wk-th {
  text-align: center; cursor: pointer; transition: background .15s;
  padding: 8px 10px; min-width: 72px;
}
.sc-wk-th:hover { background: var(--accent-bg); color: var(--accent); }

/* ── Week value cells (matches prototype .week-cell) ───────────────── */
.week-cell { text-align: center; font-weight: 500; }
.week-cell.green { color: var(--success); background: var(--success-bg); }
.week-cell.red   { color: var(--danger);  background: var(--danger-bg);  }

/* ── Card (matches prototype .card) ────────────────────────────────── */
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

/* ── Metrics grid row (matches prototype .metrics-row) ─────────────── */
.metrics-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 12px;
  align-items: stretch;
}

/* ── Metric card (matches prototype .metric-card) ──────────────────── */
.metric-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  padding: 16px 18px;
  box-shadow: var(--shadow-sm);
  min-width: 0;
  position: relative;
  overflow: hidden;
}
.metric-card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
}

/* ── Metric card typography (matches prototype exactly) ─────────────── */
.metric-label  { font-size: 13px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 500; }
.metric-value  { font-size: 30px; font-weight: 800; letter-spacing: -1px; color: var(--text-primary); }
.metric-target { font-size: 12px; color: var(--text-tertiary); margin-top: 4px; }

/* ── Data table (matches prototype .data-table) ─────────────────────── */
.data-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 14px; }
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
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}
.data-table tbody tr { cursor: pointer; transition: background 0.1s; }
.data-table tbody tr:hover { background: var(--accent-bg); }
.data-table tbody tr:last-child td { border-bottom: none; }
.sc-row-active { background: var(--accent-light) !important; }

/* ── Status badge ────────────────────────────────────────────────────── */
.badge {
  display: inline-flex; align-items: center;
  font-size: 11px; font-weight: 500;
  padding: 3px 10px; border-radius: 20px;
}

/* ── Edit / Delete action buttons (matches prototype .tl-action-btn) ── */
.tl-action-btn {
  border: 1px solid var(--border); border-radius: 6px;
  background: var(--bg-primary); color: var(--text-secondary);
  cursor: pointer; font-family: var(--font);
  font-size: 11px; font-weight: 600; padding: 5px 8px;
}
.tl-action-btn:hover { border-color: var(--accent); color: var(--accent); }
.tl-action-delete { color: var(--danger); }
.tl-action-delete:hover { border-color: var(--danger); color: var(--danger); }

/* ── Buttons (matches prototype .btn variants) ─────────────────────── */
.btn {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: var(--radius);
  font-size: 12px; font-weight: 600; cursor: pointer;
  border: none; font-family: var(--font); transition: all .12s;
}
.btn-primary {
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  box-shadow: 0 1px 4px rgba(224,123,57,0.30);
  border-radius: 7px; letter-spacing: 0.1px;
}
.btn-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
  box-shadow: 0 2px 8px rgba(224,123,57,0.40);
}
.btn-primary:disabled { opacity: .6; cursor: not-allowed; }
.btn-secondary {
  background: var(--bg-primary); color: var(--text-primary);
  border: 1px solid var(--border); border-radius: 7px; font-weight: 500;
}
.btn-secondary:hover:not(:disabled) { background: var(--bg-secondary); }
.btn-secondary:disabled { opacity: .4; cursor: not-allowed; }
.btn-sm { padding: 5px 10px; font-size: 11px; }

/* ── Modal form controls (matches prototype .form-group etc.) ──────── */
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

/* ── Modal section dividers ─────────────────────────────────────────── */
.sc-section-label {
  font-size: 11px; font-weight: 600; color: var(--text-tertiary);
  text-transform: uppercase; letter-spacing: .05em;
  margin-bottom: 8px; padding-bottom: 4px; border-bottom: 1px solid var(--border);
}
</style>
