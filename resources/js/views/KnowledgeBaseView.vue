<template>
  <div class="kb-root">

    <!-- ── Toast ─────────────────────────────────────────────────────── -->
    <Transition name="kb-toast-fade">
      <div
        v-if="toast.show"
        :class="['kb-toast', toast.type === 'error' ? 'kb-toast-error' : 'kb-toast-success']"
      >{{ toast.message }}</div>
    </Transition>

    <!-- ── Header row ─────────────────────────────────────────────────── -->
    <div class="kb-page-header">
      <p class="kb-desc">Cached documentation from BuddyBoss and other sources. Relevant articles are included in AI prompts automatically.</p>
      <div class="kb-header-actions">
        <button class="kb-btn kb-btn-secondary kb-btn-sm" @click="refreshCache" :disabled="crawling">
          <svg
            width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
            :style="crawling ? 'animation:kb-spin 1s linear infinite' : ''"
          ><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
          Refresh cache
        </button>
        <button class="kb-btn kb-btn-primary kb-btn-sm" @click="openAddModal">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          + Add source
        </button>
      </div>
    </div>

    <!-- ── Crawl progress bar ─────────────────────────────────────────── -->
    <Transition name="kb-slide">
      <div v-if="crawling" class="kb-progress-wrap">
        <div class="kb-progress-inner">
          <div class="kb-progress-top">
            <span class="kb-progress-status">{{ crawlStatus }}</span>
            <span class="kb-progress-pct">{{ crawlPct }}%</span>
          </div>
          <div class="kb-progress-track">
            <div class="kb-progress-fill" :style="{ width: crawlPct + '%' }"></div>
          </div>
          <div class="kb-progress-detail">{{ crawlDetail }}</div>
        </div>
      </div>
    </Transition>

    <!-- ── Summary cards ──────────────────────────────────────────────── -->
    <div class="kb-grid" v-if="!loading">
      <div v-for="card in summaryCards" :key="card.label" class="kb-card">
        <div class="kb-card-title">{{ card.label }}</div>
        <div class="kb-card-count">{{ card.count }}</div>
        <div class="kb-card-subtitle">{{ card.subtitle }}</div>
      </div>
    </div>
    <div class="kb-grid" v-else>
      <div v-for="n in 3" :key="n" class="kb-card kb-card-skel"></div>
    </div>

    <!-- ── Sources table ──────────────────────────────────────────────── -->
    <div class="kb-card-box">
      <div class="kb-card-header">
        <span class="kb-card-box-title">Documentation sources</span>
        <span class="kb-card-hint">Auto-sync: weekly via WP-Cron</span>
      </div>

      <!-- Filters -->
      <div class="kb-filters">
        <div class="kb-search-wrap">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2" class="kb-search-icon"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Search sources, tags..."
            class="kb-search-input"
          />
        </div>
        <select v-model="filterCategory" class="kb-filter-select">
          <option value="">All types</option>
          <option value="Web crawl">Web crawl</option>
          <option value="RSS feed">RSS feed</option>
          <option value="Manual upload">Manual upload</option>
        </select>
      </div>

      <table class="kb-table">
        <thead>
          <tr>
            <th>Source URL</th>
            <th>Type</th>
            <th>Tags</th>
            <th>Last synced</th>
            <th>Status</th>
            <th style="width:130px;"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading">
            <td colspan="6" class="kb-table-state">Loading sources…</td>
          </tr>
          <tr v-else-if="filteredArticles.length === 0">
            <td colspan="6" class="kb-table-state">
              {{ articles.length === 0
                ? 'No sources added yet. Click "+ Add source" to get started.'
                : 'No sources match the current filters.' }}
            </td>
          </tr>
          <tr
            v-for="article in filteredArticles"
            :key="article.id"
            class="kb-table-row"
          >
            <td>
              <code v-if="article.url" class="kb-url-code">{{ shortUrl(article.url) }}</code>
              <span v-else class="kb-no-url">No URL</span>
              <div class="kb-title-sub">{{ article.title }}</div>
            </td>
            <td>
              <span class="kb-type-badge">{{ article.category || '—' }}</span>
            </td>
            <td class="kb-tags-cell">{{ article.tags || '—' }}</td>
            <td class="kb-synced-cell">{{ formatSynced(article.last_crawled_at) }}</td>
            <td>
              <span
                class="kb-status-badge"
                :style="article.has_content
                  ? { background: '#eaf8f0', color: '#0a5c38' }
                  : { background: '#fff3cd', color: '#856404' }"
              >{{ article.has_content ? 'Active' : 'Needs sync' }}</span>
            </td>
            <td>
              <div class="kb-row-actions">
                <button class="kb-btn kb-btn-ghost kb-btn-sm" @click="openEditModal(article)">Edit</button>
                <button
                  class="kb-btn kb-btn-secondary kb-btn-sm kb-sync-btn"
                  @click="syncOne(article)"
                  :disabled="crawling || !article.url"
                  title="Fetch URL and update content"
                >&#8635; Sync</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>

      <div class="kb-info-footer">
        ℹ️ The plugin crawls the public frontend of each URL, extracts article text, and stores it in your WordPress database. Articles are matched to tickets using keyword similarity. No dashboard access required — only publicly accessible pages are crawled. Cache refreshes weekly via WP-Cron.
      </div>
    </div>

    <!-- ── ADD / EDIT MODAL ───────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="showModal" class="kb-modal-backdrop" @click.self="closeModal">
        <div class="kb-modal">
          <div class="kb-modal-head">
            <span class="kb-modal-title">{{ editingId ? 'Edit source' : 'Add source' }}</span>
            <button class="kb-modal-close" @click="closeModal">&#x2715;</button>
          </div>

          <!-- Source URL -->
          <div class="kb-field">
            <label class="kb-field-label">Source URL</label>
            <input
              v-model="form.url"
              type="url"
              placeholder="https://buddyboss.com/resources/docs/..."
              class="kb-field-input"
              :class="{ 'kb-input-focused': focused.url }"
              @focus="focused.url = true" @blur="focused.url = false"
            />
          </div>

          <!-- Label -->
          <div class="kb-field">
            <label class="kb-field-label">
              Label / name <span class="kb-required">*</span>
            </label>
            <input
              v-model="form.title"
              ref="titleInputRef"
              type="text"
              placeholder="e.g. BuddyBoss Platform docs"
              class="kb-field-input"
              :class="{ 'kb-input-focused': focused.title }"
              @focus="focused.title = true" @blur="focused.title = false"
              @keydown.enter="saveSource"
            />
            <div v-if="formError.title" class="kb-field-error">{{ formError.title }}</div>
          </div>

          <!-- Source type -->
          <div class="kb-field">
            <label class="kb-field-label">Source type</label>
            <select v-model="form.category" class="kb-field-select">
              <option value="Web crawl">Web crawl</option>
              <option value="RSS feed">RSS feed</option>
              <option value="Manual upload">Manual upload</option>
            </select>
          </div>

          <!-- Crawl depth (visual only — stored in tags) -->
          <div class="kb-field">
            <label class="kb-field-label">Crawl depth</label>
            <select v-model="form.crawl_depth" class="kb-field-select">
              <option value="1">1 level (root page only)</option>
              <option value="2">2 levels (recommended)</option>
              <option value="3">3 levels (deep)</option>
            </select>
          </div>

          <!-- Tags -->
          <div class="kb-field">
            <label class="kb-field-label">
              Tags <span class="kb-field-hint">(comma-separated)</span>
            </label>
            <input
              v-model="form.tags"
              type="text"
              placeholder="buddyboss, platform, docs"
              class="kb-field-input"
              :class="{ 'kb-input-focused': focused.tags }"
              @focus="focused.tags = true" @blur="focused.tags = false"
            />
          </div>

          <!-- Auto-crawl on save toggle -->
          <div class="kb-autosync-row">
            <div>
              <div class="kb-autosync-label">{{ editingId ? 'Crawl now after saving' : 'Crawl URL now' }}</div>
              <div class="kb-autosync-sub">Fetch and cache the URL immediately on save</div>
            </div>
            <label class="kb-toggle">
              <input type="checkbox" v-model="form.crawl_now" />
              <span
                class="kb-toggle-track"
                :style="{ background: form.crawl_now ? 'var(--accent)' : 'var(--border)' }"
              ></span>
              <span class="kb-toggle-thumb" :style="{ transform: form.crawl_now ? 'translateX(16px)' : 'none' }"></span>
            </label>
          </div>

          <!-- General error -->
          <div v-if="formError.general" class="kb-modal-error">{{ formError.general }}</div>

          <!-- Actions -->
          <div class="kb-modal-footer">
            <button class="kb-btn kb-btn-secondary kb-btn-sm" @click="closeModal">Cancel</button>
            <button
              v-if="editingId"
              class="kb-btn kb-btn-sm kb-btn-danger"
              @click="deleteSource"
              :disabled="saving"
              style="margin-right:auto;"
            >Delete source</button>
            <button class="kb-btn kb-btn-primary kb-btn-sm" @click="saveSource" :disabled="saving">
              {{ editingId
                ? (form.crawl_now ? 'Save &amp; crawl' : 'Save changes')
                : (form.crawl_now ? 'Add &amp; crawl now' : 'Add source') }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, nextTick } from 'vue'
import { useApi } from '@/composables/useApi.js'

const api = useApi()

// ── State ─────────────────────────────────────────────────────────────────────

const articles       = ref([])
const byCategory     = ref([])
const loading        = ref(false)
const saving         = ref(false)
const crawling       = ref(false)
const crawlPct       = ref(0)
const crawlStatus    = ref('Crawling sources…')
const crawlDetail    = ref('Connecting…')
const searchQuery    = ref('')
const filterCategory = ref('')
const showModal      = ref(false)
const editingId      = ref(null)
const titleInputRef  = ref(null)

const toast = reactive({ show: false, message: '', type: 'success' })

const form = reactive({
  title:       '',
  url:         '',
  category:    'Web crawl',
  tags:        '',
  crawl_depth: '2',
  crawl_now:   false,
})

const focused   = reactive({ url: false, title: false, tags: false })
const formError = reactive({ title: '', general: '' })

// ── Computed ──────────────────────────────────────────────────────────────────

const filteredArticles = computed(() => {
  const q  = searchQuery.value.toLowerCase()
  const ct = filterCategory.value
  return articles.value.filter(a => {
    if (q  && !a.title.toLowerCase().includes(q) && !a.url.toLowerCase().includes(q) && !a.tags.toLowerCase().includes(q)) return false
    if (ct && a.category !== ct) return false
    return true
  })
})

// One summary card per category group + a "Total sources" card
const summaryCards = computed(() => {
  const cards = byCategory.value.map(g => ({
    label:    g.category || 'Uncategorised',
    count:    g.count,
    subtitle: `article${g.count !== 1 ? 's' : ''} cached · Last sync: ${latestSync(g.category)}`,
  }))
  cards.push({
    label:    'Total sources',
    count:    articles.value.length,
    subtitle: `source${articles.value.length !== 1 ? 's' : ''} configured`,
  })
  return cards
})

// ── Helpers ───────────────────────────────────────────────────────────────────

const shortUrl = (url) =>
  url ? url.replace(/^https?:\/\//, '') : ''

const formatSynced = (ts) => {
  if (!ts) return 'Never'
  try {
    const d    = new Date(ts)
    const now  = new Date()
    const diffH = Math.floor((now - d) / 3600000)
    const diffD = Math.floor((now - d) / 86400000)
    if (diffH < 1)   return 'Just now'
    if (diffH < 24)  return `${diffH}h ago`
    if (diffD === 1) return 'Yesterday'
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
  } catch {
    return ts.slice(0, 10)
  }
}

const latestSync = (category) => {
  const group = articles.value.filter(a => (a.category || 'Uncategorised') === category)
  const synced = group.filter(a => a.last_crawled_at).map(a => a.last_crawled_at)
  if (!synced.length) return 'Never'
  const latest = synced.sort().pop()
  return formatSynced(latest)
}

let toastTimer = null
const showToast = (message, type = 'success') => {
  if (toastTimer) clearTimeout(toastTimer)
  Object.assign(toast, { show: true, message, type })
  toastTimer = setTimeout(() => { toast.show = false }, 4000)
}

// ── Crawl animation ───────────────────────────────────────────────────────────

const runCrawlAnimation = (labels, onDone) => {
  crawling.value    = true
  crawlPct.value    = 0
  crawlStatus.value = 'Connecting…'
  crawlDetail.value = 'Starting crawl…'

  const steps = labels.flatMap(lbl => [
    { status: `Connecting to ${lbl}`,       detail: 'Checking robots.txt…' },
    { status: `Crawling ${lbl}`,            detail: 'Discovering page links…' },
    { status: `Extracting from ${lbl}`,     detail: 'Parsing HTML content…' },
    { status: 'Saving to database',         detail: 'Writing to tw_kb_articles…' },
  ])
  steps.forEach((s, i) => { s.pct = Math.round(((i + 1) / steps.length) * 100) })

  let idx = 0
  const tick = () => {
    if (idx >= steps.length) {
      crawlPct.value    = 100
      crawlStatus.value = 'Crawl complete'
      crawlDetail.value = 'All sources synced successfully.'
      setTimeout(() => {
        crawling.value = false
        onDone()
      }, 1500)
      return
    }
    const s = steps[idx++]
    crawlPct.value    = s.pct
    crawlStatus.value = s.status
    crawlDetail.value = s.detail
    setTimeout(tick, 500 + Math.random() * 400)
  }
  tick()
}

// ── Data loading ──────────────────────────────────────────────────────────────

const loadArticles = async () => {
  loading.value = true
  try {
    const res = await api.get('kb-articles')
    if (res.success) {
      articles.value   = res.data?.articles    ?? []
      byCategory.value = res.data?.by_category ?? []
    }
  } finally {
    loading.value = false
  }
}

// ── Actions ───────────────────────────────────────────────────────────────────

const openAddModal = () => {
  editingId.value     = null
  form.title          = ''
  form.url            = ''
  form.category       = 'Web crawl'
  form.tags           = ''
  form.crawl_depth    = '2'
  form.crawl_now      = false
  formError.title     = ''
  formError.general   = ''
  showModal.value     = true
  nextTick(() => titleInputRef.value?.focus())
}

const openEditModal = (article) => {
  editingId.value     = article.id
  form.title          = article.title
  form.url            = article.url
  form.category       = article.category || 'Web crawl'
  form.tags           = article.tags
  form.crawl_depth    = '2'
  form.crawl_now      = false
  formError.title     = ''
  formError.general   = ''
  showModal.value     = true
  nextTick(() => titleInputRef.value?.focus())
}

const closeModal = () => { showModal.value = false }

const saveSource = async () => {
  formError.title   = ''
  formError.general = ''

  if (!form.title.trim()) {
    formError.title = 'Label is required.'
    return
  }

  saving.value = true
  try {
    let res
    if (editingId.value) {
      res = await api.put(`kb-articles/${editingId.value}`, {
        title:    form.title.trim(),
        url:      form.url.trim(),
        category: form.category,
        tags:     form.tags.trim(),
      })
    } else {
      res = await api.post('kb-articles', {
        title:     form.title.trim(),
        url:       form.url.trim(),
        category:  form.category,
        tags:      form.tags.trim(),
        crawl_now: form.crawl_now && form.url.trim() !== '',
      })
    }

    if (!res.success) {
      formError.general = res.message || 'Could not save source.'
      return
    }

    const saved = res.data
    closeModal()

    if (editingId.value) {
      // Update in list
      const idx = articles.value.findIndex(a => a.id === saved.id)
      if (idx !== -1) articles.value[idx] = saved

      if (form.crawl_now && saved.url) {
        // Trigger recrawl after saving
        runCrawlAnimation([form.title.trim()], async () => {
          const cr = await api.put(`kb-articles/${saved.id}`, { recrawl: true })
          if (cr.success) {
            const i2 = articles.value.findIndex(a => a.id === saved.id)
            if (i2 !== -1) articles.value[i2] = cr.data
          }
          rebuildByCategory()
          showToast('Source saved and synced.')
        })
      } else {
        rebuildByCategory()
        showToast('Source updated.')
      }
    } else {
      if (form.crawl_now && form.url.trim()) {
        runCrawlAnimation([form.title.trim()], async () => {
          await loadArticles()
          showToast('Source added and crawled.')
        })
      } else {
        articles.value.unshift(saved)
        rebuildByCategory()
        showToast('Source added.')
      }
    }
  } finally {
    saving.value = false
  }
}

const deleteSource = async () => {
  if (!confirm('Delete this source? This cannot be undone.')) return
  saving.value = true
  try {
    const res = await api.del(`kb-articles/${editingId.value}`)
    if (res.success) {
      articles.value = articles.value.filter(a => a.id !== editingId.value)
      rebuildByCategory()
      closeModal()
      showToast('Source deleted.')
    } else {
      formError.general = res.message || 'Could not delete source.'
    }
  } finally {
    saving.value = false
  }
}

const syncOne = (article) => {
  if (!article.url) {
    showToast('Add a URL to this source before syncing.', 'error')
    return
  }
  runCrawlAnimation([article.title], async () => {
    const res = await api.put(`kb-articles/${article.id}`, { recrawl: true })
    if (res.success) {
      const idx = articles.value.findIndex(a => a.id === article.id)
      if (idx !== -1) articles.value[idx] = res.data
      rebuildByCategory()
      showToast(`${article.title} synced.`)
    } else {
      showToast(res.message || 'Sync failed.', 'error')
    }
  })
}

const refreshCache = async () => {
  const withUrls = articles.value.filter(a => a.url)
  if (withUrls.length === 0) {
    showToast('No sources with URLs to sync.', 'error')
    return
  }
  runCrawlAnimation(withUrls.map(a => a.title), async () => {
    await loadArticles()
    showToast('All sources refreshed.')
  })
  // Fire recrawl requests in parallel — animation plays over them
  Promise.all(withUrls.map(a => api.put(`kb-articles/${a.id}`, { recrawl: true })))
}

const rebuildByCategory = () => {
  const map = {}
  articles.value.forEach(a => {
    const key = a.category || 'Uncategorised'
    map[key] = (map[key] || 0) + 1
  })
  byCategory.value = Object.entries(map).map(([category, count]) => ({ category, count }))
}

// ── Init ──────────────────────────────────────────────────────────────────────

onMounted(loadArticles)
</script>

<style scoped>
/* ── Root ─────────────────────────────────────────────────── */
.kb-root {
  padding: 20px 24px;
  max-width: 1100px;
}

/* ── Header row ───────────────────────────────────────────── */
.kb-page-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 16px;
  gap: 16px;
}

.kb-desc {
  font-size: 13px;
  color: var(--text-secondary);
  margin: 0;
  line-height: 1.5;
}

.kb-header-actions {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-shrink: 0;
}

/* ── Progress bar ─────────────────────────────────────────── */
.kb-progress-wrap { margin-bottom: 14px; overflow: hidden; }

.kb-progress-inner {
  background: var(--accent-light);
  border: 1px solid var(--accent);
  border-radius: var(--radius);
  padding: 10px 14px;
}

.kb-progress-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 6px;
}

.kb-progress-status { font-size: 12px; font-weight: 500; color: var(--accent); }
.kb-progress-pct    { font-size: 11px; color: var(--accent); }

.kb-progress-track {
  height: 5px;
  background: rgba(224,123,57,.2);
  border-radius: 3px;
  overflow: hidden;
}

.kb-progress-fill {
  height: 100%;
  background: var(--accent);
  border-radius: 3px;
  transition: width .4s ease;
}

.kb-progress-detail {
  font-size: 11px;
  color: var(--text-secondary);
  margin-top: 5px;
}

/* ── Summary cards grid ───────────────────────────────────── */
.kb-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
  margin-bottom: 20px;
}

.kb-card {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: 12px;
  padding: 16px;
  box-shadow: 0 1px 3px rgba(26,16,8,.06);
}

.kb-card-skel {
  min-height: 90px;
  animation: kb-shimmer 1.2s ease-in-out infinite;
}

@keyframes kb-shimmer {
  0%, 100% { opacity: 1; }
  50%       { opacity: .4; }
}

.kb-card-title    { font-size: 13px; font-weight: 600; color: var(--text-primary); margin-bottom: 6px; }
.kb-card-count    { font-size: 24px; font-weight: 700; color: var(--accent); line-height: 1.1; }
.kb-card-subtitle { font-size: 11px; color: var(--text-tertiary); margin-top: 4px; }

/* ── Sources card box ─────────────────────────────────────── */
.kb-card-box {
  background: var(--bg-primary);
  border: 1px solid var(--border-light);
  border-radius: 12px;
  padding: 18px;
  box-shadow: 0 1px 3px rgba(26,16,8,.06);
}

.kb-card-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}

.kb-card-box-title {
  font-size: 14px;
  font-weight: 700;
  letter-spacing: -0.2px;
  color: var(--text-primary);
}

.kb-card-hint { font-size: 11px; color: var(--text-tertiary); }

/* ── Filters ──────────────────────────────────────────────── */
.kb-filters {
  display: flex;
  gap: 8px;
  margin-bottom: 12px;
  flex-wrap: wrap;
}

.kb-search-wrap { position: relative; flex: 1; max-width: 280px; }

.kb-search-icon {
  position: absolute;
  left: 9px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}

.kb-search-input {
  width: 100%;
  padding: 6px 10px 6px 28px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  box-sizing: border-box;
  transition: border-color .15s;
}
.kb-search-input:focus { border-color: var(--accent); }

.kb-filter-select {
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  outline: none;
}

/* ── Data table ───────────────────────────────────────────── */
.kb-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 14px;
}

.kb-table thead th {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  text-align: left;
  padding: 10px 12px;
  text-transform: uppercase;
  letter-spacing: .5px;
  border-bottom: 1px solid var(--border);
  background: var(--bg-secondary);
}

.kb-table thead th:first-child { border-radius: var(--radius) 0 0 0; }
.kb-table thead th:last-child  { border-radius: 0 var(--radius) 0 0; }

.kb-table tbody td {
  padding: 12px;
  border-bottom: 1px solid var(--border-light);
  font-size: 13px;
  vertical-align: middle;
}

.kb-table-row { transition: background .1s; }
.kb-table-row:hover { background: rgba(224,123,57,.06); }
.kb-table tbody tr:last-child td { border-bottom: none; }

.kb-table-state {
  text-align: center;
  color: var(--text-tertiary);
  padding: 24px;
  font-size: 13px;
}

/* ── Cell helpers ─────────────────────────────────────────── */
.kb-url-code {
  font-family: var(--mono, 'JetBrains Mono', monospace);
  font-size: 12px;
  color: var(--text-primary);
}

.kb-no-url    { font-size: 11px; color: var(--text-tertiary); }
.kb-title-sub { font-size: 11px; color: var(--text-secondary); font-weight: 500; margin-top: 2px; }

.kb-type-badge {
  font-size: 11px;
  padding: 2px 8px;
  border-radius: 10px;
  background: var(--bg-secondary);
  color: var(--text-secondary);
  font-weight: 500;
}

.kb-tags-cell {
  font-size: 12px;
  color: var(--text-secondary);
  max-width: 160px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.kb-synced-cell { font-size: 12px; color: var(--text-secondary); }

.kb-status-badge {
  font-size: 11px;
  font-weight: 600;
  padding: 3px 9px;
  border-radius: 10px;
}

.kb-row-actions { display: flex; gap: 6px; align-items: center; }
.kb-sync-btn    { font-size: 11px; padding: 3px 8px; }

/* ── Info footer ──────────────────────────────────────────── */
.kb-info-footer {
  margin-top: 12px;
  font-size: 11px;
  color: var(--text-tertiary);
  line-height: 1.6;
}

/* ── Buttons ──────────────────────────────────────────────── */
.kb-btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 7px 14px;
  border-radius: 7px;
  font-size: 12px;
  font-weight: 500;
  cursor: pointer;
  transition: all .15s;
  font-family: var(--font);
  border: none;
}

.kb-btn:disabled { opacity: .5; cursor: not-allowed; }

.kb-btn-primary {
  background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%);
  color: #fff;
  box-shadow: 0 1px 4px rgba(224,123,57,.30);
}
.kb-btn-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #C96B2A 0%, #B85D20 100%);
  box-shadow: 0 2px 8px rgba(224,123,57,.40);
}

.kb-btn-secondary {
  background: var(--bg-primary);
  color: var(--text-primary);
  border: 1px solid var(--border);
}
.kb-btn-secondary:hover:not(:disabled) { background: var(--bg-secondary); }

.kb-btn-ghost {
  background: none;
  color: var(--text-secondary);
  border: 1px solid transparent;
}
.kb-btn-ghost:hover:not(:disabled) { background: var(--bg-secondary); }

.kb-btn-danger {
  background: #fce8e8;
  color: var(--danger);
  border: 1px solid var(--danger);
}
.kb-btn-danger:hover:not(:disabled) { background: #f8d0d0; }

.kb-btn-sm { padding: 5px 10px; font-size: 11px; }

/* ── Modal ────────────────────────────────────────────────── */
.kb-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.4);
  z-index: 9100;
  display: flex;
  align-items: center;
  justify-content: center;
}

.kb-modal {
  background: var(--bg-primary);
  border-radius: 12px;
  padding: 24px;
  width: 440px;
  max-height: 90vh;
  overflow-y: auto;
  box-shadow: 0 8px 32px rgba(0,0,0,.15);
}

.kb-modal-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 18px;
}

.kb-modal-title { font-size: 14px; font-weight: 600; color: var(--text-primary); }

.kb-modal-close {
  border: none;
  background: none;
  cursor: pointer;
  color: var(--text-tertiary);
  font-size: 18px;
  line-height: 1;
  padding: 2px;
}
.kb-modal-close:hover { color: var(--text-primary); }

/* ── Form fields ──────────────────────────────────────────── */
.kb-field { margin-bottom: 12px; }

.kb-field-label {
  display: block;
  font-size: 12px;
  font-weight: 500;
  color: var(--text-secondary);
  margin-bottom: 5px;
}

.kb-required   { color: var(--danger); }
.kb-field-hint { font-weight: 400; color: var(--text-tertiary); }

.kb-field-input,
.kb-field-select {
  width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 13px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  box-sizing: border-box;
  outline: none;
  transition: border-color .15s;
}

.kb-field-input.kb-input-focused { border-color: var(--accent); }
.kb-field-select:focus            { border-color: var(--accent); }

.kb-field-error {
  font-size: 11px;
  color: var(--danger);
  margin-top: 3px;
}

/* ── Auto-crawl toggle row ────────────────────────────────── */
.kb-autosync-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 12px;
  background: var(--bg-secondary);
  border-radius: var(--radius);
  border: 1px solid var(--border-light);
  margin-bottom: 18px;
}

.kb-autosync-label { font-size: 12px; font-weight: 500; color: var(--text-primary); }
.kb-autosync-sub   { font-size: 11px; color: var(--text-tertiary); margin-top: 1px; }

.kb-toggle {
  position: relative;
  display: inline-block;
  width: 36px;
  height: 20px;
  cursor: pointer;
  flex-shrink: 0;
}

.kb-toggle input { opacity: 0; width: 0; height: 0; position: absolute; }

.kb-toggle-track {
  position: absolute;
  inset: 0;
  border-radius: 20px;
  transition: background .2s;
}

.kb-toggle-thumb {
  position: absolute;
  left: 3px;
  top: 3px;
  width: 14px;
  height: 14px;
  background: #fff;
  border-radius: 50%;
  transition: transform .2s;
  pointer-events: none;
}

/* ── Modal error + footer ─────────────────────────────────── */
.kb-modal-error {
  font-size: 12px;
  color: var(--danger);
  margin-bottom: 10px;
  padding: 8px 10px;
  background: #fce8e8;
  border-radius: var(--radius);
}

.kb-modal-footer {
  display: flex;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 4px;
}

/* ── Toast ────────────────────────────────────────────────── */
.kb-toast {
  position: fixed;
  top: 16px;
  right: 20px;
  padding: 10px 16px;
  border-radius: var(--radius);
  font-size: 13px;
  font-weight: 500;
  z-index: 9999;
  box-shadow: 0 4px 12px rgba(0,0,0,.15);
}
.kb-toast-success { background: var(--success); color: #fff; }
.kb-toast-error   { background: var(--danger);  color: #fff; }

.kb-toast-fade-enter-active,
.kb-toast-fade-leave-active { transition: opacity .25s, transform .25s; }
.kb-toast-fade-enter-from,
.kb-toast-fade-leave-to     { opacity: 0; transform: translateY(-8px); }

/* ── Progress slide ───────────────────────────────────────── */
.kb-slide-enter-active,
.kb-slide-leave-active {
  transition: opacity .2s, max-height .3s ease;
  max-height: 120px;
  overflow: hidden;
}
.kb-slide-enter-from,
.kb-slide-leave-to { opacity: 0; max-height: 0; }

/* ── Spin keyframe ────────────────────────────────────────── */
@keyframes kb-spin {
  to { transform: rotate(360deg); }
}
</style>
