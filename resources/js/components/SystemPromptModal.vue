<template>
  <!--
    System prompt create/edit modal — matches #agent-modal / .agent-modal-box from HTML prototype exactly.

    Create mode: prop prompt = null
    Edit mode:   prop prompt = system prompt object (pre-fills form, shows Delete button in footer)

    Delete confirmation is a two-step inline footer state — no second modal needed.
    API errors are shown as an inline red bar at the top of the body.
  -->
  <Transition name="modal-fade">
    <div
      v-if="open"
      class="fixed inset-0 z-[9200] flex items-center justify-center"
      style="background:rgba(0,0,0,0.42);"
      @click.self="handleBackdropClick"
    >

      <!-- ── Modal box: 560px, radius-lg, max 95vw / 90vh ─────────────────── -->
      <div
        class="bg-bg-primary rounded-xl overflow-y-auto w-[560px] max-w-[95vw] max-h-[90vh]"
        style="box-shadow:0 8px 40px rgba(26,16,8,0.18);"
      >

        <!-- ── Header: padding 18px 20px 14px, border-bottom ─────────────── -->
        <div class="flex items-center justify-between border-b border-border" style="padding:18px 20px 14px;">
          <span class="text-[15px] font-bold text-text-primary">
            {{ isEditing ? 'Edit system prompt' : 'Create system prompt' }}
          </span>
          <button
            @click="$emit('close')"
            class="bg-transparent border-none cursor-pointer text-text-tertiary hover:text-text-primary transition-colors"
            style="font-size:20px;line-height:1;padding:0;"
          >&times;</button>
        </div>

        <!-- ── Body: padding 20px, flex col, gap 14px ────────────────────── -->
        <div class="flex flex-col" style="padding:20px;gap:14px;">

          <!-- Inline API error bar -->
          <div
            v-if="apiError"
            class="flex items-center gap-2 px-3 py-[9px] rounded-lg text-[12px]"
            style="background:var(--danger-bg);color:var(--danger);border:1px solid rgba(212,43,43,0.20);"
          >
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="flex-shrink-0">
              <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            {{ apiError }}
          </div>

          <!-- ── Name + Icon row ──────────────────────────────────────────── -->
          <!-- gap 12px, align-items flex-start -->
          <div class="flex items-start" style="gap:12px;">

            <!-- Name — flex:1 -->
            <div class="flex flex-col gap-[6px] flex-1">
              <label class="text-[12px] font-medium text-text-primary">
                Name <span style="color:var(--danger);">*</span>
              </label>
              <input
                v-model="form.name"
                type="text"
                placeholder="e.g. Refund specialist"
                :class="[inputCls, nameError ? 'border-danger' : '']"
                @input="nameError = false; apiError = null"
              />
              <div v-if="nameError" class="text-[11px] mt-[3px]" style="color:var(--danger);">Name is required</div>
            </div>

            <!-- Icon — width 90px -->
            <div class="flex flex-col gap-[6px]" style="width:90px;">
              <label class="text-[12px] font-medium text-text-primary">Icon</label>
              <input
                v-model="form.icon"
                type="text"
                placeholder="🤖"
                maxlength="4"
                :class="inputCls"
                style="text-align:center;font-size:18px;"
              />
            </div>

          </div>

          <!-- ── Description ────────────────────────────────────────────── -->
          <div class="flex flex-col gap-[6px]">
            <label class="text-[12px] font-medium text-text-primary">
              Description <span style="color:var(--danger);">*</span>
            </label>
            <input
              v-model="form.description"
              type="text"
              placeholder="Short description shown on the card"
              :class="[inputCls, descError ? 'border-danger' : '']"
              @input="descError = false; apiError = null"
            />
            <div v-if="descError" class="text-[11px] mt-[3px]" style="color:var(--danger);">Description is required</div>
          </div>

          <!-- ── Trigger keywords ──────────────────────────────────────── -->
          <div class="flex flex-col gap-[6px]">
            <label class="text-[12px] font-medium text-text-primary">
              Trigger keywords
              <span class="text-[11px] font-normal text-text-tertiary">(comma-separated, used for auto-routing)</span>
            </label>
            <input
              v-model="form.trigger_keywords"
              type="text"
              placeholder="e.g. ios, android, app, push notifications"
              :class="inputCls"
            />
          </div>

          <!-- ── System prompt ─────────────────────────────────────────── -->
          <div class="flex flex-col gap-[6px]">
            <label class="text-[12px] font-medium text-text-primary">
              System prompt <span style="color:var(--danger);">*</span>
            </label>
            <textarea
              v-model="form.system_prompt"
              rows="7"
              placeholder="Describe the role, rules, and context variables it can access..."
              :class="[monoTextareaCls, promptError ? 'border-danger' : '']"
              @input="promptError = false; apiError = null"
            ></textarea>
            <div v-if="promptError" class="text-[11px] mt-[3px]" style="color:var(--danger);">System prompt is required</div>
          </div>

          <!-- ── Model / Temperature / Max tokens row ───────────────────── -->
          <!-- gap 12px -->
          <div class="flex" style="gap:12px;">

            <!-- Model — flex:2 -->
            <div class="flex flex-col gap-[6px]" style="flex:2;">
              <label class="text-[12px] font-medium text-text-primary">Model</label>
              <select v-model="form.model" :class="selectCls">
                <optgroup label="─── Opus (Flagship) ───">
                  <option value="claude-opus-4-8">claude-opus-4-8 — latest flagship</option>
                </optgroup>
                <optgroup label="─── Sonnet (Balanced) ───">
                  <option value="claude-sonnet-4-20250514">claude-sonnet-4-20250514 — recommended</option>
                </optgroup>
                <optgroup label="─── Haiku (Fast &amp; cheap) ───">
                  <option value="claude-haiku-4-5-20251001">claude-haiku-4-5-20251001 — cheapest</option>
                </optgroup>
              </select>
            </div>

            <!-- Temperature — flex:1 -->
            <div class="flex flex-col gap-[6px]" style="flex:1;">
              <label class="text-[12px] font-medium text-text-primary">Temperature</label>
              <input
                v-model.number="form.temperature"
                type="number"
                min="0" max="1" step="0.1"
                :class="inputCls"
              />
            </div>

            <!-- Max tokens — flex:1 -->
            <div class="flex flex-col gap-[6px]" style="flex:1;">
              <label class="text-[12px] font-medium text-text-primary">Max tokens</label>
              <input
                v-model.number="form.max_tokens"
                type="number"
                min="256" max="8000" step="256"
                :class="inputCls"
              />
            </div>

          </div>
        </div>

        <!-- ── Footer: padding 14px 20px, border-top, flex end ───────────── -->
        <div class="flex items-center border-t border-border" style="padding:14px 20px;gap:8px;justify-content:flex-end;">

          <!-- Delete system prompt — only shown in edit mode, two-step confirm -->
          <template v-if="isEditing">

            <!-- Step 1 — show delete button -->
            <template v-if="!confirmingDelete">
              <button
                @click="confirmingDelete = true"
                class="inline-flex items-center rounded-lg border transition-colors"
                style="margin-right:auto;font-size:11px;padding:5px 10px;font-family:var(--font);background:var(--danger-bg);color:var(--danger);border-color:var(--danger);"
              >Delete system prompt</button>
            </template>

            <!-- Step 2 — confirm row -->
            <template v-else>
              <span class="text-[12px] font-medium" style="margin-right:auto;color:var(--danger);">
                Delete this system prompt permanently?
              </span>
              <button
                @click="confirmingDelete = false"
                :class="cancelBtnCls"
              >No, cancel</button>
              <button
                @click="doDelete"
                :disabled="deleting"
                class="inline-flex items-center rounded-lg border transition-colors disabled:opacity-60"
                style="font-size:11px;padding:5px 10px;font-family:var(--font);background:var(--danger-bg);color:var(--danger);border-color:var(--danger);"
              >{{ deleting ? 'Deleting…' : 'Yes, delete' }}</button>
            </template>

          </template>

          <!-- Cancel + Save (always shown unless delete confirm is active) -->
          <template v-if="!confirmingDelete">
            <button @click="$emit('close')" :class="cancelBtnCls">Cancel</button>
            <button
              @click="save"
              :disabled="saving"
              class="inline-flex items-center rounded-lg border-none cursor-pointer text-white disabled:opacity-60 transition-colors"
              style="font-size:11px;padding:5px 10px;font-family:var(--font);background:linear-gradient(135deg,#E07B39 0%,#C96B2A 100%);box-shadow:0 1px 4px rgba(224,123,57,0.30);"
            >{{ saving ? 'Saving…' : (isEditing ? 'Save changes' : 'Create system prompt') }}</button>
          </template>

        </div>
      </div>
    </div>
  </Transition>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { useApi } from '../composables/useApi.js'

const props = defineProps({
  open:   { type: Boolean, required: true },
  prompt: { type: Object,  default: null  }, // null = create mode
})

const emit = defineEmits(['close', 'saved', 'deleted'])

const api = useApi()

// ── Derived ───────────────────────────────────────────────────────────────────

const isEditing = computed(() => props.prompt !== null)

// ── Form state ────────────────────────────────────────────────────────────────

const form = reactive({
  name:             '',
  icon:             '🤖',
  description:      '',
  trigger_keywords: '',
  system_prompt:    '',
  model:            'claude-haiku-4-5-20251001',
  temperature:      0.3,
  max_tokens:       2000,
})

// ── UI state ──────────────────────────────────────────────────────────────────

const nameError        = ref(false)
const descError        = ref(false)
const promptError      = ref(false)
const apiError         = ref(null)
const saving           = ref(false)
const deleting         = ref(false)
const confirmingDelete = ref(false)

// ── Populate form when editing ────────────────────────────────────────────────

watch(
  () => props.prompt,
  (prompt) => {
    if (prompt) {
      form.name             = prompt.name             ?? ''
      form.icon             = prompt.icon             ?? '🤖'
      form.description      = prompt.description      ?? ''
      form.trigger_keywords = prompt.trigger_keywords ?? ''
      form.system_prompt    = prompt.system_prompt    ?? ''
      form.model            = prompt.model            ?? 'claude-haiku-4-5-20251001'
      form.temperature      = parseFloat(prompt.temperature) || 0.3
      form.max_tokens       = parseInt(prompt.max_tokens)    || 2000
    } else {
      form.name             = ''
      form.icon             = '🤖'
      form.description      = ''
      form.trigger_keywords = ''
      form.system_prompt    = ''
      form.model            = 'claude-haiku-4-5-20251001'
      form.temperature      = 0.3
      form.max_tokens       = 2000
    }
    nameError.value        = false
    descError.value        = false
    promptError.value      = false
    apiError.value         = null
    confirmingDelete.value = false
  },
  { immediate: true },
)

// ── Validation ────────────────────────────────────────────────────────────────

function validate() {
  nameError.value   = !form.name.trim()
  descError.value   = !form.description.trim()
  promptError.value = !form.system_prompt.trim()
  return !nameError.value && !descError.value && !promptError.value
}

// ── Save ──────────────────────────────────────────────────────────────────────

async function save() {
  if (!validate()) return
  saving.value  = true
  apiError.value = null

  const payload = {
    name:             form.name.trim(),
    icon:             form.icon.trim() || '🤖',
    description:      form.description.trim(),
    trigger_keywords: form.trigger_keywords.trim(),
    system_prompt:    form.system_prompt,
    model:            form.model,
    temperature:      parseFloat(form.temperature) || 0.3,
    max_tokens:       parseInt(form.max_tokens)    || 2000,
  }

  const res = isEditing.value
    ? await api.put(`system-prompts/${props.prompt.id}`, payload)
    : await api.post('system-prompts', payload)

  saving.value = false

  if (res.success) {
    emit('saved', res.data)
  } else {
    apiError.value = res.message || 'Could not save system prompt. Please try again.'
  }
}

// ── Delete ────────────────────────────────────────────────────────────────────

async function doDelete() {
  deleting.value = true
  apiError.value = null

  const res = await api.del(`system-prompts/${props.prompt.id}`)
  deleting.value = false

  if (res.success) {
    emit('deleted', props.prompt.id)
  } else {
    confirmingDelete.value = false
    apiError.value = res.message || 'Could not delete system prompt. Please try again.'
  }
}

// ── Backdrop click ────────────────────────────────────────────────────────────

function handleBackdropClick() {
  if (!saving.value && !deleting.value) {
    emit('close')
  }
}

// ── Reusable class strings (match SettingsView.vue exactly) ──────────────────

const inputCls = 'w-full px-3 py-[9px] border border-border rounded-lg text-[14px] bg-bg-primary text-text-primary focus:outline-none focus:border-accent'
const selectCls = 'w-full px-3 py-[9px] border border-border rounded-lg text-[14px] bg-bg-primary text-text-primary focus:outline-none focus:border-accent'
const monoTextareaCls = 'w-full px-3 py-[9px] border border-border rounded-lg text-[12px] font-mono bg-bg-primary text-text-primary focus:outline-none focus:border-accent min-h-[120px] resize-y leading-[1.6]'
const cancelBtnCls = 'inline-flex items-center rounded-lg border border-border bg-bg-primary text-text-primary hover:bg-bg-secondary transition-colors cursor-pointer' +
                     ' ' + 'text-[11px]' + ' ' + 'py-[5px] px-[10px]'
</script>

<style scoped>
/* Backdrop fade — enter/leave in 180ms */
.modal-fade-enter-active,
.modal-fade-leave-active {
  transition: opacity 0.18s ease;
}
.modal-fade-enter-from,
.modal-fade-leave-to {
  opacity: 0;
}
</style>
