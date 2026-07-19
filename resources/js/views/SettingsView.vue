<template>
  <div>
    <!-- API key missing banner -->
    <Transition name="banner-fade">
      <div
        v-if="!loading && !hasApiKey"
        class="mb-4 flex items-center gap-3 px-4 py-3 bg-[var(--warning-bg)] border border-[rgba(184,110,10,0.25)] rounded-xl text-[13px] text-[var(--warning-text)]"
      >
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="flex-shrink-0">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
        <span>
          Anthropic API key is not configured — AI features will not work until a key is added.
          <button @click="activeTab = 'api'" class="underline font-medium ml-1">Go to API configuration →</button>
        </span>
      </div>
    </Transition>

    <!-- Toast notification (sticky to top of scroll area) -->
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
        <svg v-if="toast.type === 'success'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="flex-shrink-0">
          <polyline points="20 6 9 17 4 12"/>
        </svg>
        <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="flex-shrink-0">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        {{ toast.message }}
      </div>
    </Transition>

    <!-- Loading skeleton -->
    <div v-if="loading" class="flex flex-col md:flex-row gap-5 w-full">
      <div class="flex flex-row flex-wrap md:flex-col gap-1 md:w-[200px] md:flex-shrink-0">
        <div v-for="i in 6" :key="i" class="h-9 w-[140px] md:w-full bg-bg-tertiary rounded-lg animate-pulse"></div>
      </div>
      <div class="tw-card flex-1 min-w-0">
        <div class="h-5 w-40 bg-bg-tertiary rounded animate-pulse mb-[14px]"></div>
        <div class="flex flex-col gap-4">
          <div v-for="i in 4" :key="i" class="h-10 bg-bg-tertiary rounded-lg animate-pulse"></div>
        </div>
      </div>
    </div>

    <!-- Settings layout — flex gives more reliable full-width behaviour than grid in WP admin -->
    <div v-else class="flex flex-col md:flex-row gap-5 w-full">

      <!-- Left nav — matches .settings-nav / .settings-nav-item from prototype exactly -->
      <nav class="flex flex-row flex-wrap md:flex-col gap-0.5 md:w-[200px] md:flex-shrink-0 md:self-start">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          @click="activeTab = tab.id"
          :class="[
            'px-[14px] py-2 text-[13px] rounded-lg cursor-pointer whitespace-nowrap text-left transition-colors',
            activeTab === tab.id
              ? 'bg-accent-light text-accent font-medium'
              : 'text-text-secondary hover:bg-[var(--nav-hover)]',
          ]"
        >{{ tab.label }}</button>
      </nav>

      <!-- Right panels — flex-1 fills remaining width; min-w-0 prevents overflow -->
      <div class="flex-1 min-w-0">

        <!-- ══════════════════════════════════════
             API Configuration
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'api'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <h2 :class="titleCls">API configuration</h2>
          </div>
          <div class="flex flex-col gap-[18px]">

            <!-- API key -->
            <div :class="groupCls">
              <label :class="labelCls">Anthropic API key</label>
              <input
                v-model="form.anthropic_api_key"
                type="password"
                placeholder="sk-ant-api03-..."
                :class="monoInputCls"
                autocomplete="new-password"
              />
              <p :class="hintCls">
                Your key is encrypted at rest using AES-256-CBC.
                <a href="https://console.anthropic.com/settings/keys" target="_blank" rel="noopener noreferrer" class="text-accent hover:underline">Get your API key →</a>
              </p>
            </div>

            <!-- Model + Effort -->
            <div class="flex flex-col sm:flex-row gap-[14px] items-start">
              <div :class="[groupCls, 'flex-[2]']">
                <label :class="labelCls">Default model</label>
                <select v-model="form.default_model" :class="selectCls">
                  <optgroup label="─── Opus (Flagship) ───">
                    <option value="claude-opus-4-8">claude-opus-4-8 — flagship · $15/$75 per 1M</option>
                  </optgroup>
                  <optgroup label="─── Sonnet (Balanced) ───">
                    <option value="claude-sonnet-4-20250514">claude-sonnet-4-20250514 — recommended · $3/$15 per 1M</option>
                  </optgroup>
                  <optgroup label="─── Haiku (Fast & cheap) ───">
                    <option value="claude-haiku-4-5-20251001">claude-haiku-4-5-20251001 — cheapest · $0.80/$4 per 1M</option>
                  </optgroup>
                </select>
                <p :class="hintCls">Per-system-prompt overrides are set in System Prompts — this default applies when no system prompt is assigned.</p>
              </div>
              <div :class="[groupCls, 'flex-1']">
                <label :class="labelCls">Response effort</label>
                <select v-model="form.effort" :class="selectCls">
                  <option value="low">Low — faster, cheaper</option>
                  <option value="medium">Medium (default)</option>
                  <option value="high">High — more thorough</option>
                  <option value="max">Max — deepest analysis</option>
                </select>
                <p :class="hintCls">Maps to sampling temperature: low=0.10, medium=0.30, high=0.70, max=1.00.</p>
              </div>
            </div>

            <!-- Extended thinking — shown only when effort = max -->
            <Transition name="panel-fade">
              <div
                v-if="form.effort === 'max'"
                class="flex flex-col gap-3 bg-[var(--purple-bg)] border border-[rgba(139,92,246,0.30)] rounded-xl px-[14px] py-3"
              >
                <div class="flex items-center justify-between gap-3">
                  <div>
                    <div class="text-[13px] font-semibold text-[var(--purple-text)] flex items-center gap-[6px]">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-purple flex-shrink-0">
                        <circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/>
                      </svg>
                      Extended thinking mode
                      <span class="text-[10px] px-[6px] py-[2px] rounded bg-purple text-white font-semibold ml-1">Max only</span>
                    </div>
                    <p class="text-[12px] text-[var(--purple-text)] mt-[3px] leading-[1.5]">
                      Claude reasons step-by-step before responding. Best for PROD bug analysis and multi-layer issues. Uses significantly more tokens.
                    </p>
                  </div>
                  <label class="flex items-center gap-2 cursor-pointer flex-shrink-0">
                    <input v-model="form.thinking_enabled" type="checkbox" class="cursor-pointer" />
                    <span class="text-[12px] text-[var(--purple-text)] font-medium">Enable</span>
                  </label>
                </div>
              </div>
            </Transition>

            <!-- Prompt caching -->
            <div :class="groupCls">
              <label :class="labelCls">Enable prompt caching</label>
              <p :class="hintCls">Caches system prompt + KB context for 90% cost reduction on subsequent requests. Uses Anthropic's prompt caching feature.</p>
              <label class="flex items-center gap-2 cursor-pointer text-[13px]">
                <input v-model="form.prompt_caching_enabled" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
                Enable prompt caching (recommended)
              </label>
            </div>

            <!-- Response caching -->
            <div :class="groupCls">
              <label :class="labelCls">Enable response caching</label>
              <p :class="hintCls">Cache AI responses for similar tickets. If a new ticket matches &gt;85% similarity, serve the cached analysis without a new API call.</p>
              <label class="flex items-center gap-2 cursor-pointer text-[13px]">
                <input v-model="form.response_caching_enabled" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
                Enable response caching
              </label>
            </div>

            <!-- Connection status -->
            <div :class="groupCls">
              <label :class="labelCls">API connection status</label>
              <!-- No key configured -->
              <div
                v-if="connectionStatus === null"
                class="flex items-center gap-2 px-[14px] py-[10px] bg-bg-secondary rounded-lg border border-border-light"
              >
                <span class="w-[7px] h-[7px] rounded-full bg-text-tertiary flex-shrink-0"></span>
                <span class="text-[12px] text-text-secondary font-medium">Not configured — enter an API key above to enable AI features.</span>
              </div>
              <!-- Key exists or test passed -->
              <div
                v-else-if="connectionStatus.ok"
                class="flex items-center gap-2 px-[14px] py-[10px] bg-[var(--success-bg)] rounded-lg border border-[rgba(26,138,86,0.15)]"
              >
                <span class="w-[7px] h-[7px] rounded-full bg-success flex-shrink-0"></span>
                <span class="text-[12px] text-[var(--success-text)] font-medium font-mono">
                  {{ connectionStatus.label }}
                </span>
              </div>
              <!-- Test failed -->
              <div
                v-else
                class="flex items-center gap-2 px-[14px] py-[10px] bg-[var(--danger-bg)] rounded-lg border border-[rgba(212,43,43,0.15)]"
              >
                <span class="w-[7px] h-[7px] rounded-full bg-danger flex-shrink-0"></span>
                <span class="text-[12px] text-[var(--danger-text)] font-medium">{{ connectionStatus.message }}</span>
              </div>
            </div>

            <!-- Buttons -->
            <div class="flex gap-2 flex-wrap items-center">
              <button @click="saveApiSettings" :disabled="saving || testing" :class="btnPrimary">
                {{ saving ? 'Saving…' : 'Save settings' }}
              </button>
              <button @click="testConnection" :disabled="testing || saving" :class="btnSecondary">
                {{ testing ? 'Testing…' : 'Test connection' }}
              </button>
              <button v-if="hasApiKey" @click="disconnectApiKey" :disabled="saving || testing" :class="btnDanger">
                Disconnect API key
              </button>
            </div>

          </div>
        </div>

        <!-- ══════════════════════════════════════
             Prompt caching
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'cache'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <h2 :class="titleCls">Prompt caching</h2>
            <span class="bg-[var(--success-bg)] text-[var(--success-text)] font-semibold text-[11px] px-[8px] py-[3px] rounded-full">Recommended</span>
          </div>
          <div class="flex flex-col gap-[18px]">

            <div :class="groupCls">
              <label :class="labelCls">Cache system prompt + KB context</label>
              <p :class="hintCls">Keep stable instructions and knowledge base context cached so repeat ticket analysis is faster and cheaper.</p>
              <label class="flex items-center gap-2 cursor-pointer text-[13px]">
                <input v-model="form.prompt_caching_enabled" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
                Enable Anthropic prompt caching
              </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-[14px]">
              <div :class="groupCls">
                <label :class="labelCls">Cache TTL</label>
                <select v-model="form.cache_ttl" :class="selectCls">
                  <option value="1h">1 hour</option>
                  <option value="24h">24 hours</option>
                  <option value="7d">7 days</option>
                </select>
              </div>
              <div :class="groupCls">
                <label :class="labelCls">Cache mode</label>
                <select v-model="form.cache_mode" :class="selectCls">
                  <option value="system+kb">System prompt + top KB matches</option>
                  <option value="system">System prompt only</option>
                  <option value="disabled">Disable cache reads</option>
                </select>
              </div>
            </div>

            <!-- Savings estimate -->
            <div class="bg-bg-secondary border border-border-light rounded-xl p-[18px] box-shadow-none">
              <div class="text-[13px] text-text-secondary font-medium mb-[6px]">Estimated savings</div>
              <div class="text-[30px] font-extrabold tracking-[-1px] text-success">$14.20/mo</div>
              <div class="text-[11px] text-text-tertiary mt-1">Based on current 94.2% cache hit rate</div>
            </div>

            <div class="flex gap-2">
              <button @click="saveCacheSettings" :disabled="saving" :class="btnPrimary">
                {{ saving ? 'Saving…' : 'Save caching settings' }}
              </button>
            </div>

          </div>
        </div>

        <!-- ══════════════════════════════════════
             Knowledge base
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'kb'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <h2 :class="titleCls">Knowledge base</h2>
          </div>
          <div class="flex flex-col gap-[18px]">

            <div :class="groupCls">
              <label :class="labelCls">Public documentation URLs</label>
              <textarea
                v-model="form.kb_base_url"
                :class="textareaCls"
                rows="5"
                placeholder="https://www.buddyboss.com/resources/docs/"
              ></textarea>
              <p :class="hintCls">One URL per line. These sources are crawled and matched to tickets.</p>
            </div>

            <!-- Stats -->
            <div class="grid grid-cols-3 gap-3">
              <div class="bg-bg-primary border border-border rounded-xl p-[16px] relative overflow-hidden shadow-[var(--shadow-sm)]">
                <div class="absolute top-0 left-0 right-0 h-[3px] bg-border"></div>
                <div class="text-[13px] text-text-secondary font-medium mb-[6px]">Indexed articles</div>
                <div class="text-[30px] font-extrabold tracking-[-1px] text-text-primary">—</div>
                <div class="text-[11px] text-text-tertiary mt-1">Not yet synced</div>
              </div>
              <div class="bg-bg-primary border border-border rounded-xl p-[16px] relative overflow-hidden shadow-[var(--shadow-sm)]">
                <div class="absolute top-0 left-0 right-0 h-[3px] bg-border"></div>
                <div class="text-[13px] text-text-secondary font-medium mb-[6px]">KB match rate</div>
                <div class="text-[30px] font-extrabold tracking-[-1px] text-text-primary">—</div>
                <div class="text-[11px] text-text-tertiary mt-1">Across ticket analysis</div>
              </div>
              <div class="bg-bg-primary border border-border rounded-xl p-[16px] relative overflow-hidden shadow-[var(--shadow-sm)]">
                <div class="absolute top-0 left-0 right-0 h-[3px] bg-border"></div>
                <div class="text-[13px] text-text-secondary font-medium mb-[6px]">Refresh</div>
                <div class="text-[24px] font-extrabold tracking-[-1px] text-text-primary">Weekly</div>
                <div class="text-[11px] text-text-tertiary mt-1">WP-Cron schedule</div>
              </div>
            </div>

            <div class="flex gap-2 flex-wrap">
              <button @click="saveKbSettings" :disabled="saving" :class="btnPrimary">
                {{ saving ? 'Saving…' : 'Save KB sources' }}
              </button>
              <button :disabled="true" :class="btnSecondary" title="KB sync available after Phase 3.8">
                Run sync now
              </button>
            </div>

          </div>
        </div>

        <!-- ══════════════════════════════════════
             Notifications
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'notifications'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <h2 :class="titleCls">Notifications</h2>
          </div>
          <div class="flex flex-col gap-[18px]">

            <label class="flex items-center gap-2 cursor-pointer text-[13px]">
              <input v-model="form.notify_qa_low" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
              Notify when QA score is below 60
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-[13px]">
              <input v-model="form.notify_prod_p1" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
              Notify when PROD bug is classified as P1/P2
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-[13px]">
              <input v-model="form.notify_weekly_summary" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
              Send weekly scorecard summary by email
            </label>

            <div :class="groupCls">
              <label :class="labelCls">Notification email</label>
              <input v-model="form.notification_email" type="email" placeholder="you@example.com" :class="inputCls" />
            </div>

            <div class="flex gap-2">
              <button @click="saveNotificationSettings" :disabled="saving" :class="btnPrimary">
                {{ saving ? 'Saving…' : 'Save notification settings' }}
              </button>
            </div>

          </div>
        </div>

        <!-- ══════════════════════════════════════
             Data & privacy
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'privacy'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <h2 :class="titleCls">Data & privacy</h2>
          </div>
          <div class="flex flex-col gap-[18px]">

            <label class="flex items-center gap-2 cursor-pointer text-[13px]">
              <input v-model="form.mask_emails" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" disabled />
              Mask customer emails in AI prompts
              <span class="text-[11px] text-text-tertiary ml-1">(always enabled)</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-[13px]">
              <input v-model="form.exclude_private_notes" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
              Exclude private notes from AI analysis
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-[13px]">
              <input v-model="form.delete_cache_30d" true-value="1" false-value="0" type="checkbox" class="cursor-pointer" />
              Delete cached analyses after 30 days
            </label>

            <div :class="groupCls">
              <label :class="labelCls">Retention period</label>
              <select v-model="form.retention_period" :class="selectCls">
                <option value="30d">30 days</option>
                <option value="90d">90 days</option>
                <option value="1y">1 year</option>
                <option value="forever">Keep until manually deleted</option>
              </select>
            </div>

            <div class="flex gap-2">
              <button @click="savePrivacySettings" :disabled="saving" :class="btnPrimary">
                {{ saving ? 'Saving…' : 'Save privacy settings' }}
              </button>
            </div>

            <!-- Danger zone -->
            <div class="border-t border-border-light pt-[18px] flex flex-col gap-3">
              <div class="text-[13px] font-semibold text-text-primary">Danger zone</div>
              <div class="flex gap-2 flex-wrap">
                <button
                  @click="clearConversations"
                  :disabled="clearing"
                  class="bg-bg-primary text-danger border border-danger border-opacity-30 rounded-[7px] font-medium px-[10px] py-[5px] text-[11px] hover:bg-[var(--danger-bg)] cursor-pointer disabled:opacity-50"
                >
                  {{ clearing ? 'Clearing…' : 'Clear conversation history' }}
                </button>
                <button
                  @click="exportData"
                  :disabled="exporting"
                  :class="btnSecondary"
                >
                  {{ exporting ? 'Exporting…' : 'Export all data (JSON)' }}
                </button>
              </div>
              <p :class="hintCls">Clearing conversation history permanently removes all AI chat messages and cannot be undone.</p>
            </div>

          </div>
        </div>

        <!-- ══════════════════════════════════════
             Google Sheets
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'google'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <div style="display:flex;align-items:center;gap:10px;">
              <h2 :class="titleCls">Google Sheets sync</h2>
              <!-- Setup guide button -->
              <button @click="showGoogleGuide = true" style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;border:1.5px solid var(--accent);background:var(--accent-light);color:var(--accent);cursor:pointer;transition:all .15s;font-family:var(--font);" title="View setup instructions">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                Setup guide
              </button>
            </div>
            <!-- Connection status pill -->
            <span v-if="form.google_connected === '1'" style="display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;background:var(--success-bg);color:var(--success-text);">
              <span style="width:6px;height:6px;border-radius:50%;background:var(--success);display:inline-block;"></span> Connected
            </span>
            <span v-else style="display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;background:var(--bg-tertiary);color:var(--text-tertiary);">
              <span style="width:6px;height:6px;border-radius:50%;background:var(--text-tertiary);display:inline-block;"></span> Not connected
            </span>
          </div>

          <p class="text-[12px] text-text-secondary leading-[1.6] mb-5">
            Create OAuth credentials in <strong>Google Cloud Console</strong>, then paste them here. One-time authorisation — all future syncs are automatic.
          </p>

          <!-- ── Setup guide modal ── -->
          <Teleport to="body">
            <Transition name="modal-fade">
              <div v-if="showGoogleGuide" style="position:fixed;inset:0;background:rgba(0,0,0,.46);z-index:9000;display:flex;align-items:center;justify-content:center;padding:16px;" @click.self="showGoogleGuide = false">
                <div style="background:var(--bg-primary);border-radius:var(--radius-lg);width:620px;max-width:96vw;max-height:88vh;box-shadow:0 12px 48px rgba(0,0,0,.22);display:flex;flex-direction:column;overflow:hidden;" @click.stop>

                  <!-- Header -->
                  <div style="padding:16px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-shrink:0;">
                    <div>
                      <div style="font-size:15px;font-weight:700;color:var(--text-primary);">Google Cloud OAuth setup guide</div>
                      <div style="font-size:11px;color:var(--text-tertiary);margin-top:2px;">One-time 5-minute setup. You only need to do this once.</div>
                    </div>
                    <button @click="showGoogleGuide = false" style="border:none;background:none;cursor:pointer;font-size:20px;color:var(--text-secondary);line-height:1;padding:4px;">&times;</button>
                  </div>

                  <!-- Body (scrollable) -->
                  <div style="padding:20px;overflow-y:auto;display:flex;flex-direction:column;gap:18px;">

                    <!-- Step 1 -->
                    <div style="display:flex;gap:14px;align-items:flex-start;">
                      <div style="width:28px;height:28px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">1</div>
                      <div style="flex:1;">
                        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">Create a Google Cloud project</div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;">
                          Go to <a href="https://console.cloud.google.com" target="_blank" rel="noopener" style="color:var(--accent);font-weight:600;text-decoration:none;">console.cloud.google.com</a>
                          → click the project dropdown at the top → <strong>New Project</strong> → name it anything (e.g. <em>TicketWise AI</em>) → click <strong>Create</strong>.
                        </div>
                      </div>
                    </div>

                    <div style="height:1px;background:var(--border-light);"></div>

                    <!-- Step 2 -->
                    <div style="display:flex;gap:14px;align-items:flex-start;">
                      <div style="width:28px;height:28px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">2</div>
                      <div style="flex:1;">
                        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">Enable the Google Sheets API</div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;">
                          In your project go to <strong>APIs &amp; Services → Library</strong> → search <em>"Google Sheets API"</em> → click it → click <strong>Enable</strong>.
                        </div>
                      </div>
                    </div>

                    <div style="height:1px;background:var(--border-light);"></div>

                    <!-- Step 3 -->
                    <div style="display:flex;gap:14px;align-items:flex-start;">
                      <div style="width:28px;height:28px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">3</div>
                      <div style="flex:1;">
                        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">Configure the OAuth consent screen</div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;">
                          Go to <strong>APIs &amp; Services → OAuth consent screen</strong> → choose <strong>External</strong> → fill in App name (e.g. <em>TicketWise AI</em>) and your BuddyBoss email → click <strong>Save and Continue</strong> through all steps. No scopes need to be added manually.
                        </div>
                      </div>
                    </div>

                    <div style="height:1px;background:var(--border-light);"></div>

                    <!-- Step 4 -->
                    <div style="display:flex;gap:14px;align-items:flex-start;">
                      <div style="width:28px;height:28px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">4</div>
                      <div style="flex:1;">
                        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">Create OAuth 2.0 credentials</div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;">
                          Go to <strong>APIs &amp; Services → Credentials</strong> → click <strong>+ Create Credentials → OAuth client ID</strong>
                          → Application type: <strong>Web application</strong> → name it anything.
                        </div>
                        <div style="margin-top:8px;padding:10px 12px;background:#fff8e6;border:1px solid #f5c842;border-radius:var(--radius);font-size:11px;color:#7a4606;">
                          <strong>Under "Authorised redirect URIs" add this exact URL:</strong><br>
                          <code style="font-family:monospace;word-break:break-all;font-size:11px;display:block;margin-top:4px;background:rgba(0,0,0,.05);padding:4px 8px;border-radius:4px;">{{ callbackUrl }}</code>
                        </div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;margin-top:8px;">
                          Click <strong>Create</strong>. A popup shows your <strong>Client ID</strong> and <strong>Client Secret</strong> — copy both and paste them into the fields on this page.
                        </div>
                      </div>
                    </div>

                    <div style="height:1px;background:var(--border-light);"></div>

                    <!-- Step 5 -->
                    <div style="display:flex;gap:14px;align-items:flex-start;">
                      <div style="width:28px;height:28px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">5</div>
                      <div style="flex:1;">
                        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">Get your Google Sheet ID</div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;">
                          Open your BuddyBoss EOS Google Sheet. The Sheet ID is in the URL:
                        </div>
                        <div style="margin-top:6px;padding:8px 12px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:var(--radius);font-size:11px;font-family:monospace;word-break:break-all;color:var(--text-secondary);">
                          docs.google.com/spreadsheets/d/<strong style="color:var(--accent);">[SHEET ID HERE]</strong>/edit
                        </div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;margin-top:6px;">
                          Copy the highlighted part and paste it into the <strong>Google Sheet ID</strong> field below.
                          The tab name is <strong>Scorecard Metrics</strong> and owner filter is <strong>Rezwan</strong> — both are pre-filled.
                        </div>
                      </div>
                    </div>

                    <div style="height:1px;background:var(--border-light);"></div>

                    <!-- Step 6 -->
                    <div style="display:flex;gap:14px;align-items:flex-start;">
                      <div style="width:28px;height:28px;border-radius:50%;background:var(--success);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">✓</div>
                      <div style="flex:1;">
                        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">Save &amp; Connect</div>
                        <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;">
                          Fill in Client ID, Client Secret, and Sheet ID → click <strong>Save &amp; Connect Google</strong> → a Google login popup opens → sign in with your <strong>BuddyBoss Google account</strong> → approve access. Done! All future syncs are one click from the Scorecard page.
                        </div>
                      </div>
                    </div>

                  </div>

                  <!-- Footer -->
                  <div style="padding:12px 20px;border-top:1px solid var(--border);background:var(--bg-secondary);display:flex;align-items:center;justify-content:space-between;flex-shrink:0;">
                    <a href="https://console.cloud.google.com" target="_blank" rel="noopener" style="font-size:11px;color:var(--accent);font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                      <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                      Open Google Cloud Console
                    </a>
                    <button @click="showGoogleGuide = false" :class="btnPrimary">Got it</button>
                  </div>

                </div>
              </div>
            </Transition>
          </Teleport>

          <div class="flex flex-col gap-[18px]">

            <!-- Step 1: Credentials -->
            <div style="padding:16px;border:1px solid var(--border);border-radius:var(--radius-lg);background:var(--bg-secondary);">
              <div class="text-[12px] font-semibold text-text-primary mb-3" style="text-transform:uppercase;letter-spacing:.05em;">Step 1 — OAuth credentials</div>
              <div class="flex flex-col gap-[14px]">
                <div :class="groupCls">
                  <label :class="labelCls">Google OAuth Client ID</label>
                  <input v-model="form.google_client_id" :class="inputCls" placeholder="xxxxxx.apps.googleusercontent.com" autocomplete="off" />
                  <p class="text-[11px] text-text-tertiary mt-1">From Google Cloud Console → Credentials → OAuth 2.0 Client IDs</p>
                </div>
                <div :class="groupCls">
                  <label :class="labelCls">Google OAuth Client Secret</label>
                  <input v-model="form.google_client_secret" :class="inputCls" type="password" placeholder="GOCSPX-…" autocomplete="new-password" />
                </div>
              </div>
              <div style="margin-top:14px;padding:10px 12px;background:#fff8e6;border:1px solid #f5c842;border-radius:var(--radius);font-size:11px;color:#7a4606;line-height:1.6;">
                <strong>Redirect URI to add in Google Cloud Console:</strong><br>
                <code style="font-family:var(--font-mono,monospace);word-break:break-all;font-size:11px;">{{ callbackUrl }}</code>
              </div>
            </div>

            <!-- Step 2: Sheet configuration -->
            <div style="padding:16px;border:1px solid var(--border);border-radius:var(--radius-lg);background:var(--bg-secondary);">
              <div class="text-[12px] font-semibold text-text-primary mb-3" style="text-transform:uppercase;letter-spacing:.05em;">Step 2 — Sheet configuration</div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-[14px]">
                <div :class="[groupCls, 'sm:col-span-2']">
                  <label :class="labelCls">Google Sheet ID</label>
                  <input v-model="form.google_sheet_id" :class="inputCls" placeholder="1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgVE2upms" autocomplete="off" />
                  <p class="text-[11px] text-text-tertiary mt-1">From the sheet URL: docs.google.com/spreadsheets/d/<strong>{this part}</strong>/edit</p>
                </div>
                <div :class="groupCls">
                  <label :class="labelCls">Tab / sheet name</label>
                  <input v-model="form.google_sheet_tab" :class="inputCls" placeholder="Scorecard Metrics" />
                </div>
                <div :class="groupCls">
                  <label :class="labelCls">Owner name to filter</label>
                  <input v-model="form.google_owner_name" :class="inputCls" placeholder="Rezwan" />
                  <p class="text-[11px] text-text-tertiary mt-1">Must match exactly what's in the Owner column</p>
                </div>
              </div>
            </div>

            <!-- Step 3: Connect / Disconnect -->
            <div style="padding:16px;border:1px solid var(--border);border-radius:var(--radius-lg);background:var(--bg-secondary);">
              <div class="text-[12px] font-semibold text-text-primary mb-3" style="text-transform:uppercase;letter-spacing:.05em;">Step 3 — Authorise</div>
              <div v-if="form.google_connected === '1'" class="flex items-center gap-3 flex-wrap">
                <div style="display:flex;align-items:center;gap:6px;font-size:13px;color:var(--success-text);">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                  Google Sheets is connected.
                  <span v-if="form.google_last_sync" style="color:var(--text-tertiary);font-size:11px;">Last sync: {{ fmtSyncDate(form.google_last_sync) }}</span>
                </div>
                <button @click="saveGoogleSettings" :disabled="saving" :class="btnPrimary" style="margin-left:auto;">
                  {{ saving ? 'Saving…' : 'Save' }}
                </button>
                <button @click="disconnectGoogle" :disabled="googleDisconnecting" :class="btnSecondary">
                  {{ googleDisconnecting ? 'Disconnecting…' : 'Disconnect' }}
                </button>
              </div>
              <div v-else class="flex items-center gap-3 flex-wrap">
                <p class="text-[12px] text-text-secondary flex-1">Save credentials above first, then click Connect to authorise with your BuddyBoss Google account.</p>
                <button @click="saveAndConnect" :disabled="googleConnecting || saving" :class="btnPrimary">
                  {{ googleConnecting ? 'Waiting for Google…' : 'Save & Connect Google' }}
                </button>
              </div>
            </div>

          </div>
        </div>

        <!-- ══════════════════════════════════════
             Import / export
        ══════════════════════════════════════ -->
        <div v-show="activeTab === 'import'" :class="cardCls">
          <div class="flex justify-between items-center mb-[14px]">
            <h2 :class="titleCls">Import / export</h2>
          </div>
          <div class="flex flex-col gap-[18px]">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-[14px]">
              <!-- Import -->
              <div class="bg-bg-secondary border border-border rounded-xl p-[18px]">
                <div class="flex justify-between items-center mb-[14px]">
                  <h3 class="text-[14px] font-bold tracking-[-0.2px] text-text-primary">Import data</h3>
                </div>
                <p class="text-[12px] text-text-secondary leading-[1.6] mb-3">
                  Upload CSV exports for tickets, ticket logs, Jira escalations, or task lists.
                </p>
                <label class="cursor-pointer">
                  <input ref="csvInput" type="file" accept=".csv" class="hidden" @change="handleCsvImport" />
                  <span :class="btnSecondary">Choose CSV</span>
                </label>
                <p v-if="importStatus" class="mt-2 text-[11px]" :class="importStatus.ok ? 'text-[var(--success-text)]' : 'text-[var(--danger-text)]'">
                  {{ importStatus.message }}
                </p>
              </div>

              <!-- Export -->
              <div class="bg-bg-secondary border border-border rounded-xl p-[18px]">
                <div class="flex justify-between items-center mb-[14px]">
                  <h3 class="text-[14px] font-bold tracking-[-0.2px] text-text-primary">Export archive</h3>
                </div>
                <p class="text-[12px] text-text-secondary leading-[1.6] mb-3">
                  Download all local TicketWise data for backup or migration.
                </p>
                <button @click="exportData" :disabled="exporting" :class="btnPrimary">
                  {{ exporting ? 'Exporting…' : 'Export JSON' }}
                </button>
              </div>
            </div>

            <div :class="groupCls">
              <label :class="labelCls">Backup frequency</label>
              <select v-model="form.backup_frequency" :class="selectCls">
                <option value="manual">Manual only</option>
                <option value="weekly">Weekly reminder</option>
                <option value="monthly">Monthly reminder</option>
              </select>
            </div>

          </div>
        </div>

      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import { useApi } from '../composables/useApi.js'

const api   = useApi()
const route = useRoute()

// ── Tabs ─────────────────────────────────────────────────────────────────────

const tabs = [
  { id: 'api',           label: 'API configuration' },
  { id: 'cache',         label: 'Prompt caching' },
  { id: 'kb',            label: 'Knowledge base' },
  { id: 'notifications', label: 'Notifications' },
  { id: 'privacy',       label: 'Data & privacy' },
  { id: 'google',        label: 'Google Sheets' },
  { id: 'import',        label: 'Import / export' },
]

const activeTab = ref('api')

// ── Form state ────────────────────────────────────────────────────────────────

const form = reactive({
  // API tab
  anthropic_api_key:     '',
  default_model:         'claude-sonnet-4-20250514',
  effort:                'medium',
  thinking_enabled:      false,
  prompt_caching_enabled:   '1',
  response_caching_enabled: '1',

  // Prompt caching tab
  cache_ttl:   '24h',
  cache_mode:  'system+kb',

  // Knowledge base tab
  kb_base_url: '',

  // Notifications tab
  notify_qa_low:         '1',
  notify_prod_p1:        '1',
  notify_weekly_summary: '0',
  notification_email:    '',

  // Data & privacy tab
  mask_emails:           '1',
  exclude_private_notes: '1',
  delete_cache_30d:      '0',
  retention_period:      '90d',

  // Import/export tab
  backup_frequency: 'weekly',

  // Google Sheets tab
  google_client_id:     '',
  google_client_secret: '',
  google_sheet_id:      '',
  google_sheet_tab:     'Scorecard Metrics',
  google_owner_name:    'Rezwan',
  google_connected:     '0',
  google_last_sync:     '',
})

// ── UI state ──────────────────────────────────────────────────────────────────

const loading   = ref(true)
const saving    = ref(false)
const testing   = ref(false)
const exporting = ref(false)
const clearing  = ref(false)

const connectionStatus = ref(null)
const importStatus     = ref(null)
const csvInput         = ref(null)

const toast = reactive({ show: false, type: 'success', message: '' })
let toastTimer = null

// ── Derived ───────────────────────────────────────────────────────────────────

const hasApiKey = computed(() => form.anthropic_api_key.trim().length > 0)

// ── Effort ↔ temperature mapping ──────────────────────────────────────────────

const EFFORT_TEMPS = { low: '0.10', medium: '0.30', high: '0.70', max: '1.00' }

function tempToEffort(temp) {
  const t = parseFloat(temp)
  if (t <= 0.15) return 'low'
  if (t <= 0.45) return 'medium'
  if (t <= 0.80) return 'high'
  return 'max'
}

// ── Toast helper ──────────────────────────────────────────────────────────────

function showToast(type, message) {
  clearTimeout(toastTimer)
  Object.assign(toast, { show: true, type, message })
  toastTimer = setTimeout(() => { toast.show = false }, 4000)
}

onUnmounted(() => clearTimeout(toastTimer))

// ── Load settings ─────────────────────────────────────────────────────────────

onMounted(async () => {
  // Navigate directly to a tab if ?tab=xxx is in the URL
  const validTabs = tabs.map(t => t.id)
  const tabParam  = route.query?.tab
  if (tabParam && validTabs.includes(tabParam)) {
    activeTab.value = tabParam
  }

  loading.value = true
  const res = await api.get('settings')
  if (res.success && res.data) {
    const s = res.data
    form.anthropic_api_key        = s.anthropic_api_key        ?? ''
    form.default_model            = s.default_model            ?? 'claude-sonnet-4-20250514'
    form.effort                   = tempToEffort(s.default_temperature ?? '0.30')
    form.prompt_caching_enabled   = s.prompt_caching_enabled   === '1' ? '1' : '0'
    form.response_caching_enabled = s.response_caching_enabled === '0' ? '0' : '1'
    form.cache_ttl                = s.cache_ttl                ?? '24h'
    form.cache_mode               = s.cache_mode               ?? 'system+kb'
    form.exclude_private_notes    = s.exclude_private_notes    === '0' ? '0' : '1'
    form.delete_cache_30d         = s.delete_cache_30d         === '1' ? '1' : '0'
    form.retention_period         = s.retention_period         ?? '90d'
    form.notify_qa_low            = s.notify_qa_low            === '0' ? '0' : '1'
    form.notify_prod_p1           = s.notify_prod_p1           === '0' ? '0' : '1'
    form.notify_weekly_summary    = s.notify_weekly_summary    === '1' ? '1' : '0'
    form.notification_email       = s.notification_email       ?? ''
    form.kb_base_url              = s.kb_base_url              ?? ''
    form.google_client_id         = s.google_client_id         ?? ''
    form.google_client_secret     = s.google_client_secret     ?? ''
    form.google_sheet_id          = s.google_sheet_id          ?? ''
    form.google_sheet_tab         = s.google_sheet_tab         || 'Scorecard Metrics'
    form.google_owner_name        = s.google_owner_name        || 'Rezwan'
    form.google_connected         = s.google_connected         ?? '0'
    form.google_last_sync         = s.google_last_sync         ?? ''

    // Show green immediately if key is already configured — no need to test on every load
    if (form.anthropic_api_key.trim().length > 0) {
      connectionStatus.value = { ok: true, label: 'Connected — key configured' }
    }
  } else if (!res.success) {
    showToast('error', res.message || 'Could not load settings.')
  }
  loading.value = false
})

// ── Save helpers ──────────────────────────────────────────────────────────────

async function saveApiSettings() {
  saving.value = true
  const key = form.anthropic_api_key.trim()
  const isNewKey = key.length > 0 && !key.startsWith('sk-ant-...')

  const payload = {
    default_model:            form.default_model,
    default_temperature:      EFFORT_TEMPS[form.effort] ?? '0.30',
    prompt_caching_enabled:   form.prompt_caching_enabled,
    response_caching_enabled: form.response_caching_enabled,
  }
  if (isNewKey) payload.anthropic_api_key = key

  const res = await api.post('settings', payload)
  if (res.success) {
    showToast('success', res.message || 'Settings saved.')
    const fresh = await api.get('settings')
    if (fresh.success && fresh.data) {
      form.anthropic_api_key = fresh.data.anthropic_api_key ?? ''
    }
    if (isNewKey) {
      // New key saved — auto-test so user gets immediate confirmation
      await runConnectionTest()
    } else if (form.anthropic_api_key.trim().length > 0 && connectionStatus.value === null) {
      connectionStatus.value = { ok: true, label: 'Connected — key configured' }
    }
  } else {
    showToast('error', res.message || 'Could not save settings.')
  }
  saving.value = false
}

async function saveCacheSettings() {
  saving.value = true
  const res = await api.post('settings', {
    prompt_caching_enabled: form.prompt_caching_enabled,
    cache_ttl:              form.cache_ttl,
    cache_mode:             form.cache_mode,
  })
  showToast(res.success ? 'success' : 'error', res.message || (res.success ? 'Saved.' : 'Failed to save.'))
  saving.value = false
}

async function saveKbSettings() {
  saving.value = true
  const res = await api.post('settings', { kb_base_url: form.kb_base_url })
  showToast(res.success ? 'success' : 'error', res.message || (res.success ? 'Saved.' : 'Failed to save.'))
  saving.value = false
}

async function saveNotificationSettings() {
  saving.value = true
  const res = await api.post('settings', {
    notify_qa_low:         form.notify_qa_low,
    notify_prod_p1:        form.notify_prod_p1,
    notify_weekly_summary: form.notify_weekly_summary,
    notification_email:    form.notification_email,
  })
  showToast(res.success ? 'success' : 'error', res.message || (res.success ? 'Saved.' : 'Failed to save.'))
  saving.value = false
}

async function savePrivacySettings() {
  saving.value = true
  const res = await api.post('settings', {
    exclude_private_notes: form.exclude_private_notes,
    delete_cache_30d:      form.delete_cache_30d,
    retention_period:      form.retention_period,
  })
  showToast(res.success ? 'success' : 'error', res.message || (res.success ? 'Saved.' : 'Failed to save.'))
  saving.value = false
}

// ── Disconnect API key ────────────────────────────────────────────────────────

async function disconnectApiKey() {
  if (!confirm('Remove the stored API key? All AI features will stop working until a new key is entered.')) return
  saving.value = true
  const res = await api.post('settings', { anthropic_api_key: '' })
  if (res.success) {
    form.anthropic_api_key = ''
    connectionStatus.value = null
    showToast('success', 'API key removed. Enter a new key to restore AI features.')
  } else {
    showToast('error', res.message || 'Could not remove API key.')
  }
  saving.value = false
}

// ── Test connection ───────────────────────────────────────────────────────────

async function runConnectionTest() {
  testing.value = true
  const res = await api.post('settings/test-connection', {})
  if (res.success) {
    const model = res.data?.model ?? form.default_model
    connectionStatus.value = { ok: true, label: `Connected — ${model} available` }
  } else {
    const msg = res.message || 'Connection test failed.'
    connectionStatus.value = { ok: false, message: `Not connected — ${msg}` }
  }
  testing.value = false
}

async function testConnection() {
  await runConnectionTest()
}

// ── Clear conversation history ────────────────────────────────────────────────

async function clearConversations() {
  if (!confirm('This will permanently delete all AI conversation history. This cannot be undone. Continue?')) return
  // Endpoint available in Phase 3.x — stub for now
  showToast('error', 'Clear history endpoint not yet available. Coming in a future phase.')
}

// ── Export data ───────────────────────────────────────────────────────────────

async function exportData() {
  exporting.value = true
  const settingsRes = await api.get('settings')
  const data = {
    exported_at: new Date().toISOString(),
    plugin: 'TicketWise AI',
    settings: settingsRes.success ? settingsRes.data : {},
    note: 'Full data export (tickets, conversations, AI logs) will be available after Phase 3 is complete.',
  }

  try {
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' })
    const url  = URL.createObjectURL(blob)
    const a    = document.createElement('a')
    a.href     = url
    a.download = `ticketwise-export-${new Date().toISOString().split('T')[0]}.json`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    showToast('success', 'Export downloaded successfully.')
  } catch {
    showToast('error', 'Export failed. Please try again.')
  }

  exporting.value = false
}

// ── CSV import ────────────────────────────────────────────────────────────────

function handleCsvImport(event) {
  const file = event.target.files?.[0]
  if (!file) return
  if (!file.name.endsWith('.csv')) {
    importStatus.value = { ok: false, message: 'Please select a .csv file.' }
    return
  }
  // Full CSV import endpoint available in Phase 3.x
  importStatus.value = { ok: false, message: 'CSV import endpoint not yet available. Coming in a future phase.' }
  if (csvInput.value) csvInput.value.value = ''
}

// ── Google Sheets ─────────────────────────────────────────────────────────────

const googleConnecting    = ref(false)
const googleDisconnecting = ref(false)
const showGoogleGuide     = ref(false)

const callbackUrl = computed(() =>
  (window.ticketwiseAI?.restUrl ?? '/wp-json/ticketwise-ai/v1/') + 'google/callback'
)

async function saveGoogleSettings() {
  saving.value = true
  const res = await api.post('settings', {
    google_client_id:     form.google_client_id.trim(),
    google_client_secret: form.google_client_secret.trim(),
    google_sheet_id:      form.google_sheet_id.trim(),
    google_sheet_tab:     form.google_sheet_tab.trim() || 'Scorecard Metrics',
    google_owner_name:    form.google_owner_name.trim() || 'Rezwan',
  })
  if (res.success) {
    showToast('success', 'Google settings saved.')
  } else {
    showToast('error', res.message || 'Could not save Google settings.')
  }
  saving.value = false
}

async function saveAndConnect() {
  await saveGoogleSettings()
  if (!form.google_client_id || !form.google_client_secret || !form.google_sheet_id) {
    showToast('error', 'Please fill in Client ID, Client Secret, and Sheet ID first.')
    return
  }
  googleConnecting.value = true
  try {
    const res = await api.get('google/auth-url')
    if (!res?.success) { showToast('error', res?.message || 'Could not get auth URL.'); return }

    const popup = window.open(res.data.url, 'tw-google-auth', 'width=520,height=640,left=200,top=80')

    const handler = (e) => {
      if (e.data?.type !== 'tw-google-auth') return
      window.removeEventListener('message', handler)
      if (e.data.success) {
        showToast('success', 'Google Sheets connected!')
        form.google_connected = '1'
      } else {
        showToast('error', 'Google connection failed. Please try again.')
      }
      googleConnecting.value = false
    }
    window.addEventListener('message', handler)

    const check = setInterval(() => {
      if (!popup || popup.closed) {
        clearInterval(check)
        window.removeEventListener('message', handler)
        googleConnecting.value = false
      }
    }, 800)
  } catch {
    showToast('error', 'Network error. Please try again.')
    googleConnecting.value = false
  }
}

async function disconnectGoogle() {
  if (!confirm('Disconnect Google Sheets? You can reconnect at any time.')) return
  googleDisconnecting.value = true
  const res = await api.post('google/disconnect', {})
  if (res?.success) {
    showToast('success', 'Google account disconnected.')
    form.google_connected = '0'
    form.google_last_sync = ''
  } else {
    showToast('error', res?.message || 'Failed to disconnect.')
  }
  googleDisconnecting.value = false
}

function fmtSyncDate(str) {
  if (!str) return 'Never'
  const d = new Date(str)
  if (isNaN(d.getTime())) return str
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
    + ' at ' + d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' })
}

// ── Reusable class strings ────────────────────────────────────────────────────

const cardCls     = 'tw-card'
const titleCls    = 'text-[14px] font-bold tracking-[-0.2px] text-text-primary'
const groupCls    = 'flex flex-col gap-[6px]'
const labelCls    = 'text-[12px] font-medium text-text-primary'
const hintCls     = 'text-[11px] text-text-tertiary'

const inputCls    = 'w-full px-3 py-[9px] border border-border rounded-lg text-[14px] bg-bg-primary text-text-primary focus:outline-none focus:border-accent'
const monoInputCls = 'w-full px-3 py-[9px] border border-border rounded-lg text-[12px] font-mono bg-bg-primary text-text-primary focus:outline-none focus:border-accent'
const selectCls   = 'w-full px-3 py-[9px] border border-border rounded-lg text-[14px] bg-bg-primary text-text-primary focus:outline-none focus:border-accent'
const textareaCls = 'w-full px-3 py-[9px] border border-border rounded-lg text-[14px] bg-bg-primary text-text-primary focus:outline-none focus:border-accent min-h-[120px] resize-y leading-[1.6]'

const btnPrimary   = 'bg-gradient-to-br from-accent to-accent-hover text-white rounded-[7px] font-semibold px-[10px] py-[5px] text-[11px] shadow-[0_1px_4px_rgba(224,123,57,0.30)] hover:shadow-[0_2px_8px_rgba(224,123,57,0.40)] disabled:opacity-50 cursor-pointer'
const btnSecondary = 'bg-bg-primary text-text-primary border border-border rounded-[7px] font-medium px-[10px] py-[5px] text-[11px] hover:bg-bg-secondary cursor-pointer disabled:opacity-50'
const btnDanger    = 'bg-bg-primary text-danger border border-[rgba(212,43,43,0.35)] rounded-[7px] font-medium px-[10px] py-[5px] text-[11px] hover:bg-[var(--danger-bg)] cursor-pointer disabled:opacity-50'
</script>

<style scoped>
.banner-fade-enter-active,
.banner-fade-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}
.banner-fade-enter-from,
.banner-fade-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

.panel-fade-enter-active,
.panel-fade-leave-active {
  transition: opacity 0.18s ease;
}
.panel-fade-enter-from,
.panel-fade-leave-to {
  opacity: 0;
}
</style>
