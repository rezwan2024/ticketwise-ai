<template>
  <div>

    <!-- ── Toast notification (sticky top of scroll area) ──────────────────── -->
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

    <!-- ── Loading skeleton ─────────────────────────────────────────────────── -->
    <div v-if="loading" class="animate-pulse">
      <div class="flex justify-between items-center mb-4">
        <div class="h-4 w-[420px] bg-bg-tertiary rounded"></div>
        <div class="h-8 w-[120px] bg-bg-tertiary rounded-lg"></div>
      </div>
      <div class="tw-grid-3">
        <div v-for="i in 5" :key="i" class="h-[230px] bg-bg-tertiary rounded-xl"></div>
      </div>
    </div>

    <!-- ── Error state ──────────────────────────────────────────────────────── -->
    <div v-else-if="error" class="flex flex-col items-center justify-center py-16 text-center">
      <svg class="mb-3" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="1.5">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
      </svg>
      <div class="text-[14px] font-semibold text-text-primary mb-1">Failed to load system prompts</div>
      <div class="text-[12px] text-text-tertiary mb-4">{{ error }}</div>
      <button
        @click="load"
        class="text-[12px] font-medium px-4 py-2 rounded-lg text-white"
        style="background:var(--accent);"
      >Retry</button>
    </div>

    <!-- ── Page content ─────────────────────────────────────────────────────── -->
    <template v-else>

      <!-- ── Page header: description + Create system prompt button ─────────────── -->
      <div class="flex justify-between items-center mb-4">
        <p class="text-[13px] text-text-secondary">
          Create specialized system prompts with different instructions and knowledge base configurations for different ticket types.
        </p>
        <button
          @click="openCreate"
          class="inline-flex items-center gap-[6px] rounded-lg border-none cursor-pointer text-white flex-shrink-0 ml-4"
          style="font-size:11px;padding:5px 10px;font-family:var(--font);background:linear-gradient(135deg,#E07B39 0%,#C96B2A 100%);box-shadow:0 1px 4px rgba(224,123,57,0.30);"
        >+ Create system prompt</button>
      </div>

      <!-- ── Empty state ─────────────────────────────────────────────────── -->
      <div
        v-if="!systemPrompts.length"
        class="tw-card flex flex-col items-center justify-center py-16 text-center"
      >
        <div class="text-[32px] mb-3">🤖</div>
        <div class="text-[14px] font-semibold text-text-primary mb-1">No system prompts yet</div>
        <div class="text-[13px] text-text-tertiary mb-4">Create your first system prompt to start analysing tickets with AI.</div>
        <button
          @click="openCreate"
          class="inline-flex items-center gap-[6px] rounded-lg border-none cursor-pointer text-white"
          style="font-size:12px;padding:8px 16px;font-family:var(--font);background:linear-gradient(135deg,#E07B39 0%,#C96B2A 100%);box-shadow:0 1px 4px rgba(224,123,57,0.30);"
        >+ Create system prompt</button>
      </div>

      <!-- ── 3-column system prompt cards grid ─────────────────────────────────── -->
      <div v-else class="tw-grid-3">
        <SystemPromptCard
          v-for="prompt in systemPrompts"
          :key="prompt.id"
          :prompt="prompt"
          @edit="openEdit"
          @delete="confirmDeleteSystemPrompt"
        />
      </div>

    </template>

    <!-- ── Create / edit modal ──────────────────────────────────────────────── -->
    <SystemPromptModal
      :open="showModal"
      :prompt="editingSystemPrompt"
      @close="closeModal"
      @saved="onModalSaved"
      @deleted="onModalDeleted"
    />

  </div>
</template>

<script setup>
import { ref, reactive, onMounted, onUnmounted } from 'vue'
import { useApi } from '../composables/useApi.js'
import SystemPromptCard  from '../components/SystemPromptCard.vue'
import SystemPromptModal from '../components/SystemPromptModal.vue'

const api = useApi()

// ── State ─────────────────────────────────────────────────────────────────────

const systemPrompts       = ref([])
const loading             = ref(true)
const error               = ref(null)

const showModal           = ref(false)
const editingSystemPrompt = ref(null) // null = create mode, object = edit mode

const toast = reactive({ show: false, type: 'success', message: '' })
let toastTimer = null

// ── Toast ─────────────────────────────────────────────────────────────────────

function showToast(type, message) {
  clearTimeout(toastTimer)
  Object.assign(toast, { show: true, type, message })
  toastTimer = setTimeout(() => { toast.show = false }, 4000)
}

onUnmounted(() => clearTimeout(toastTimer))

// ── Load system prompts ───────────────────────────────────────────────────────

async function load() {
  loading.value = true
  error.value   = null
  const res = await api.get('system-prompts')
  loading.value = false
  if (res.success) {
    systemPrompts.value = res.data ?? []
  } else {
    error.value = res.message || 'Could not load system prompts.'
  }
}

onMounted(load)

// ── Modal ─────────────────────────────────────────────────────────────────────

function openCreate() {
  editingSystemPrompt.value = null
  showModal.value           = true
}

function openEdit(prompt) {
  editingSystemPrompt.value = prompt
  showModal.value           = true
}

function closeModal() {
  showModal.value = false
}

function onModalSaved(prompt) {
  if (!prompt) return
  const idx = systemPrompts.value.findIndex(p => p.id === prompt.id)
  if (idx !== -1) {
    systemPrompts.value[idx] = prompt
    showToast('success', 'System prompt updated.')
  } else {
    systemPrompts.value.push(prompt)
    showToast('success', 'System prompt created.')
  }
  closeModal()
}

function onModalDeleted(promptId) {
  if (!promptId) return
  systemPrompts.value = systemPrompts.value.filter(p => p.id !== promptId)
  showToast('success', 'System prompt deleted.')
  closeModal()
}

// ── Card delete (with confirm) ────────────────────────────────────────────────

async function confirmDeleteSystemPrompt(prompt) {
  if (!window.confirm(`Delete system prompt "${prompt.name}"? This cannot be undone.`)) return

  const res = await api.del(`system-prompts/${prompt.id}`)
  if (res.success) {
    systemPrompts.value = systemPrompts.value.filter(p => p.id !== prompt.id)
    showToast('success', `"${prompt.name}" deleted.`)
  } else {
    showToast('error', res.message || 'Could not delete system prompt.')
  }
}
</script>

<style scoped>
.banner-fade-enter-active,
.banner-fade-leave-active {
  transition: opacity 0.2s ease;
}
.banner-fade-enter-from,
.banner-fade-leave-to {
  opacity: 0;
}
</style>
