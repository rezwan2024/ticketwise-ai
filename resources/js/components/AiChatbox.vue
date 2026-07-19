<template>
  <div class="chatbox-root">

    <!-- Sub-header: breadcrumb + new chat -->
    <div v-if="!hideHeader" class="chatbox-header">
      <div class="chatbox-breadcrumb">
        <span class="breadcrumb-parent">{{ parentTitle }}</span>
        <span class="breadcrumb-sep">/</span>
        <span class="breadcrumb-conv">{{ convTitle }}</span>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2">
          <polyline points="6 9 12 15 18 9"/>
        </svg>
      </div>
    </div>

    <!-- API key missing banner -->
    <div v-if="apiKeyMissing" class="api-key-banner">
      Anthropic API key not configured.
      <router-link to="/settings" class="api-key-link">Go to Settings →</router-link>
    </div>

    <!-- Quick-action pills (shown above messages, optional) -->
    <div v-if="quickActions.length" class="quick-actions-bar">
      <button
        v-for="action in quickActions"
        :key="action"
        class="td-pill"
        @click="useSuggestion(action)"
      >{{ action }}</button>
    </div>

    <!-- Messages scroll area -->
    <div ref="messagesEl" class="messages-area">

      <!-- Context pill -->
      <div v-if="contextPillText" style="text-align:center;">
        <span class="context-pill">{{ contextPillText }}</span>
      </div>

      <!-- Loading skeleton -->
      <div v-if="loadingMessages" class="messages-loading">
        <div class="skeleton-line" style="width:65%;"></div>
        <div class="skeleton-line" style="width:80%;margin-top:8px;"></div>
        <div class="skeleton-line" style="width:50%;margin-top:8px;"></div>
      </div>

      <!-- Empty state (no messages yet) -->
      <div v-else-if="!loadingMessages && messages.length === 0" class="empty-state">
        No messages yet. Start the conversation below.
      </div>

      <!-- Messages -->
      <template v-else>
        <template v-for="msg in messages" :key="msg.id">
          <!-- User message -->
          <div v-if="msg.role === 'user'" class="msg-user">
            <!-- Inline image previews (only for just-sent messages; not in history) -->
            <div v-if="msg.images?.length" class="msg-user-images">
              <img
                v-for="(url, i) in msg.images"
                :key="i"
                :src="url"
                class="msg-user-image"
                @click="openImagePreview(url)"
              >
            </div>
            <span v-if="msg.content">{{ msg.content }}</span>
          </div>

          <!-- AI message -->
          <div v-else class="msg-ai">
            <div class="msg-ai-content"><template v-for="(seg, i) in parseBoldSegments(msg.content)" :key="i"><strong v-if="seg.bold">{{ seg.text }}</strong><template v-else>{{ seg.text }}</template></template></div>
            <!-- Per-message actions -->
            <div class="msg-ai-actions">
              <button class="msg-action-btn" @click="copyText(msg.content)" title="Copy">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="9" y="9" width="13" height="13" rx="2" ry="2"/>
                  <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
                </svg>
                Copy
              </button>
              <button
                class="msg-action-btn"
                :class="{ 'rating-active-up': msg.rating === 1 }"
                @click="rateMessage(msg, 1)"
                title="Helpful"
              >👍</button>
              <button
                class="msg-action-btn"
                :class="{ 'rating-active-down': msg.rating === -1 }"
                @click="rateMessage(msg, -1)"
                title="Not helpful"
              >👎</button>
            </div>
          </div>
        </template>
      </template>

      <!-- Sending/typing indicator -->
      <div v-if="sending" class="msg-ai">
        <div class="typing-dots">
          <span></span><span></span><span></span>
        </div>
      </div>

      <!-- Send error (non-key error) -->
      <div v-if="sendError && !apiKeyMissing" class="send-error">
        {{ sendError }}
        <button class="retry-btn" @click="retrySend">Retry</button>
      </div>

    </div>

    <!-- Image lightbox overlay -->
    <Teleport to="body">
      <div v-if="lightboxUrl" class="img-lightbox" @click="lightboxUrl = null">
        <img :src="lightboxUrl" class="img-lightbox-img" @click.stop>
        <button class="img-lightbox-close" @click="lightboxUrl = null">✕</button>
      </div>
    </Teleport>

    <!-- Hidden file input -->
    <input
      ref="fileInputEl"
      type="file"
      accept="image/jpeg,image/png,image/gif,image/webp"
      multiple
      style="display:none"
      @change="handleFileSelect"
    >

    <!-- Input area -->
    <div class="input-outer">

      <!-- Image preview strip -->
      <div v-if="attachedImages.length" class="img-preview-strip">
        <div
          v-for="img in attachedImages"
          :key="img.id"
          class="img-preview-item"
        >
          <img :src="img.dataUrl" class="img-preview-thumb" @click="openImagePreview(img.dataUrl)">
          <button class="img-preview-remove" @click="removeImage(img.id)" title="Remove">✕</button>
        </div>
      </div>

      <div
        class="input-wrap"
        :class="{ 'input-wrap-focused': inputFocused }"
      >
        <textarea
          ref="textareaEl"
          v-model="inputText"
          rows="2"
          placeholder="Write a message... (paste or drop images)"
          class="chat-textarea"
          :disabled="sending"
          @keydown="handleKeydown"
          @paste="handlePaste"
          @focus="inputFocused = true"
          @blur="inputFocused = false"
        />
        <div class="input-toolbar">
          <div class="toolbar-left">
            <button
              class="attach-btn"
              title="Attach image"
              @click="fileInputEl.click()"
              @mouseover="e => e.target.style.background = 'var(--bg-tertiary)'"
              @mouseout="e => e.target.style.background = 'transparent'"
            >+</button>
            <button class="copy-draft-btn" @click="copyDraft" title="Copy last AI response">Copy draft</button>
          </div>
          <div class="toolbar-right">
            <!-- Model selector -->
            <div ref="modelSelectorEl" class="model-selector" @click.stop="toggleModelDropdown">
              {{ modelLabel }}
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="6 9 12 15 18 9"/>
              </svg>
            </div>
            <!-- Send button -->
            <button
              class="send-btn"
              :disabled="sending || !inputText.trim()"
              @click="send"
              title="Send (Enter)"
            >
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5">
                <line x1="22" y1="2" x2="11" y2="13"/>
                <polygon points="22 2 15 22 11 13 2 9 22 2"/>
              </svg>
            </button>
            <!-- Status dot -->
            <div class="status-dot"></div>
          </div>
        </div>
      </div>
      <div class="disclaimer">TicketWise AI can make mistakes. Always review before sending to customer.</div>
    </div>

  </div>

  <!-- Dropdown teleported to body to escape overflow:hidden on input-wrap -->
  <Teleport to="body">
    <div
      v-if="showModelDropdown"
      class="model-dropdown-portal"
      :style="dropdownPortalStyle"
    >
      <button
        v-for="m in MODELS"
        :key="m.value"
        class="model-option-portal"
        :class="{ 'model-option-portal-active': selectedModel === m.value }"
        @click.stop="selectModel(m.value)"
      >{{ m.label }}</button>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useApi } from '@/composables/useApi.js'

const props = defineProps({
  conversationId: { type: Number, default: null },
  parentTitle:    { type: String, default: '' },
  convTitle:      { type: String, default: '' },
  convModel:      { type: String, default: 'claude-haiku-4-5-20251001' },
  contextPillText: { type: String, default: '' },
  hideHeader:     { type: Boolean, default: false },
  suggestions: {
    type: Array,
    default: () => [
      'Make reply shorter',
      'Check Jira for this bug',
      'Explain root cause simply',
      'Find similar resolved tickets',
      'Add TrustPilot ask',
      'Translate to Spanish',
    ],
  },
  quickActions: { type: Array, default: () => [] },
})

const emit = defineEmits(['new-chat', 'conversation-updated'])

const api = useApi()

const MODELS = [
  { value: 'claude-haiku-4-5-20251001', label: 'Haiku 4.5' },
  { value: 'claude-sonnet-4-6',         label: 'Sonnet 4.6' },
  { value: 'claude-opus-4-6',           label: 'Opus 4.6' },
]

const messages          = ref([])
const loadingMessages   = ref(false)
const sending           = ref(false)
const inputText         = ref('')
const inputFocused      = ref(false)
const defaultModel      = ref('claude-haiku-4-5-20251001')
const selectedModel     = ref(props.convModel || 'claude-haiku-4-5-20251001')
const showModelDropdown = ref(false)
const apiKeyMissing     = ref(false)
const sendError         = ref('')
const lastFailedContent = ref('')

const messagesEl      = ref(null)
const textareaEl      = ref(null)
const modelSelectorEl = ref(null)
const fileInputEl     = ref(null)

// Image attachments — cleared after each send
const attachedImages  = ref([])   // [{ id, dataUrl, mimeType, base64 }]

// Splits **bold** markers into plain-text segments so the template can render
// real <strong> tags without ever using v-html on AI-generated content.
function parseBoldSegments(text) {
  if (!text) return []
  const parts = String(text).split(/(\*\*[^*]+\*\*)/g)
  return parts
    .filter(part => part !== '')
    .map(part => {
      const isBold = part.startsWith('**') && part.endsWith('**')
      return { text: isBold ? part.slice(2, -2) : part, bold: isBold }
    })
}
const lightboxUrl     = ref(null) // full-size preview overlay

// Fixed position for the teleported dropdown — recomputed each time it opens.
const dropdownPortalStyle = ref({})

function toggleModelDropdown() {
  if (!showModelDropdown.value && modelSelectorEl.value) {
    const rect = modelSelectorEl.value.getBoundingClientRect()
    dropdownPortalStyle.value = {
      position: 'fixed',
      bottom:   `${window.innerHeight - rect.top + 6}px`,
      right:    `${window.innerWidth  - rect.right}px`,
      zIndex:   9999,
    }
  }
  showModelDropdown.value = !showModelDropdown.value
}

const modelLabel = computed(() => {
  const m = MODELS.find(m => m.value === selectedModel.value)
  return m ? m.label : 'Haiku 4.5'
})

// ── Lifecycle ──────────────────────────────────────────────────────────

onMounted(async () => {
  document.addEventListener('click', closeDropdownOnOutside)
  // Fetch the default model from settings once on mount.
  try {
    const res = await api.get('settings')
    if (res.success && res.data?.default_model) {
      defaultModel.value = res.data.default_model
      // Apply as fallback only if convModel prop is not already set.
      if (!props.convModel) {
        selectedModel.value = res.data.default_model
      }
    }
  } catch { /* silent — falls back to Haiku */ }
  if (props.conversationId) loadMessages()
})

onUnmounted(() => {
  document.removeEventListener('click', closeDropdownOnOutside)
})

// ── Watch ──────────────────────────────────────────────────────────────

watch(() => props.conversationId, (newId) => {
  messages.value = []
  sendError.value = ''
  apiKeyMissing.value = false
  if (newId) loadMessages()
})

watch(() => props.convModel, (model) => {
  selectedModel.value = model || defaultModel.value
})

// ── API calls ──────────────────────────────────────────────────────────

async function loadMessages() {
  if (!props.conversationId) return
  loadingMessages.value = true
  try {
    const res = await api.get(`conversations/${props.conversationId}/messages`)
    if (res.success) {
      messages.value = res.data || []
      await nextTick()
      scrollToBottom()
    }
  } finally {
    loadingMessages.value = false
  }
}

async function send() {
  const content = inputText.value.trim()
  const hasImages = attachedImages.value.length > 0
  if ((!content && !hasImages) || sending.value || !props.conversationId) return

  sending.value = true
  sendError.value = ''
  apiKeyMissing.value = false
  lastFailedContent.value = content

  // Snapshot images before clearing so we can attach them to the displayed message
  const sentImages = attachedImages.value.map(img => img.dataUrl)
  const payload = {
    content,
    model: selectedModel.value,
    ...(hasImages && {
      images: attachedImages.value.map(img => ({ mime_type: img.mimeType, data: img.base64 }))
    }),
  }

  inputText.value = ''
  attachedImages.value = []

  await nextTick()
  scrollToBottom()

  const res = await api.post(`conversations/${props.conversationId}/messages`, payload)

  sending.value = false

  if (res.success) {
    if (res.data.user_message) {
      messages.value.push({ ...res.data.user_message, images: sentImages })
    }
    if (res.data.assistant_message) messages.value.push(res.data.assistant_message)
    if (res.data.conversation) emit('conversation-updated', res.data.conversation)
    lastFailedContent.value = ''
  } else {
    if (res.data?.user_message) {
      messages.value.push({ ...res.data.user_message, images: sentImages })
    }
    if (res.data?.api_key_missing) {
      apiKeyMissing.value = true
    } else {
      sendError.value = res.message || 'Could not send message. Please try again.'
    }
  }

  await nextTick()
  scrollToBottom()
}

async function retrySend() {
  if (!lastFailedContent.value) return
  inputText.value = lastFailedContent.value
  sendError.value = ''
}

async function rateMessage(msg, rating) {
  const newRating = msg.rating === rating ? 0 : rating
  const res = await api.patch(`messages/${msg.id}/rating`, { rating: newRating })
  if (res.success) {
    msg.rating = res.data.rating
  }
}

// ── Helpers ────────────────────────────────────────────────────────────

function handleKeydown(e) {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault()
    send()
  }
}

async function selectModel(value) {
  selectedModel.value     = value
  showModelDropdown.value = false
  if (props.conversationId) {
    try {
      await api.patch(`conversations/${props.conversationId}`, { model: value })
    } catch { /* non-fatal — model is also sent on next message */ }
  }
}

function closeDropdownOnOutside() {
  showModelDropdown.value = false
}

function useSuggestion(text) {
  inputText.value = text
  nextTick(() => textareaEl.value?.focus())
}

// ── Image handling ─────────────────────────────────────────────

function handlePaste(e) {
  const items = e.clipboardData?.items
  if (!items) return
  for (const item of items) {
    if (item.type.startsWith('image/')) {
      e.preventDefault()
      const file = item.getAsFile()
      if (file) readImageFile(file)
    }
  }
}

function handleFileSelect(e) {
  const files = e.target.files
  if (!files) return
  for (const file of files) {
    if (file.type.startsWith('image/')) readImageFile(file)
  }
  e.target.value = '' // reset so same file can be re-selected
}

function readImageFile(file) {
  if (file.size > 5 * 1024 * 1024) {
    sendError.value = `"${file.name}" is too large. Maximum image size is 5 MB.`
    return
  }
  const reader = new FileReader()
  reader.onload = (ev) => {
    const dataUrl = ev.target.result
    const base64  = dataUrl.split(',')[1]
    attachedImages.value.push({
      id:       Date.now() + Math.random(),
      dataUrl,
      mimeType: file.type,
      base64,
    })
  }
  reader.readAsDataURL(file)
}

function removeImage(id) {
  attachedImages.value = attachedImages.value.filter(img => img.id !== id)
}

function openImagePreview(url) {
  lightboxUrl.value = url
}

function copyText(text) {
  navigator.clipboard?.writeText(text).catch(() => {})
}

function copyDraft() {
  const lastAi = [...messages.value].reverse().find(m => m.role === 'assistant')
  if (lastAi) copyText(lastAi.content)
}

function scrollToBottom() {
  if (messagesEl.value) {
    messagesEl.value.scrollTop = messagesEl.value.scrollHeight
  }
}
</script>

<style scoped>
.chatbox-root {
  flex: 1;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  background: var(--bg-primary);
  min-width: 0;
}

/* ── Sub-header ─────────────────────────────────────────────── */
.chatbox-header {
  padding: 10px 20px;
  border-bottom: 1px solid var(--border-light);
  display: flex;
  align-items: center;
  flex-shrink: 0;
  background: var(--bg-primary);
}
.chatbox-breadcrumb {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  min-width: 0;
}
.breadcrumb-parent {
  font-weight: 600;
  color: var(--text-primary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 220px;
}
.breadcrumb-sep { color: var(--text-tertiary); }
.breadcrumb-conv {
  color: var(--text-secondary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 180px;
}
/* ── API key banner ─────────────────────────────────────────── */
.api-key-banner {
  padding: 8px 20px;
  background: var(--accent-light);
  border-bottom: 1px solid var(--border);
  font-size: 12px;
  color: var(--accent-hover);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  gap: 8px;
}
.api-key-link {
  color: var(--accent);
  font-weight: 600;
  text-decoration: none;
}
.api-key-link:hover { text-decoration: underline; }

/* ── Messages area ──────────────────────────────────────────── */
.messages-area {
  flex: 1;
  height: 0;
  overflow-y: auto;
  overflow-x: hidden;
  padding: 28px 60px 16px;
  display: flex;
  flex-direction: column;
  gap: 20px;
  overscroll-behavior: contain;
  scroll-behavior: smooth;
}

.context-pill {
  font-size: 11px;
  color: var(--text-tertiary);
  background: var(--bg-tertiary);
  padding: 4px 14px;
  border-radius: 12px;
}

.messages-loading {
  padding: 8px 0;
}
.skeleton-line {
  height: 14px;
  background: var(--bg-tertiary);
  border-radius: 6px;
  animation: pulse 1.4s ease-in-out infinite;
}
@keyframes pulse {
  0%, 100% { opacity: 1; }
  50%       { opacity: .45; }
}

.empty-state {
  font-size: 13px;
  color: var(--text-tertiary);
  text-align: center;
  padding: 40px 0;
}

/* AI message */
.msg-ai {
  display: flex;
  flex-direction: column;
  max-width: 760px;
  width: 100%;
}
.msg-ai-content {
  font-family: var(--font);
  font-size: 16px;
  font-weight: 400;
  font-style: normal;
  line-height: 27px;
  color: #0b0b0b;
  white-space: pre-wrap;
  word-break: break-word;
  background: transparent;
}

/* Per-message action buttons — visible on hover */
.msg-ai-actions {
  display: flex;
  gap: 4px;
  margin-top: 6px;
  opacity: 0;
  transition: opacity .15s;
}
.msg-ai:hover .msg-ai-actions { opacity: 1; }
.msg-action-btn {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 11px;
  padding: 3px 8px;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: var(--bg-secondary);
  color: var(--text-tertiary);
  cursor: pointer;
  font-family: var(--font);
  transition: all .15s;
}
.msg-action-btn:hover { background: var(--bg-tertiary); color: var(--text-secondary); }
.rating-active-up  { background: var(--success-bg); color: var(--success-text); border-color: var(--success); }
.rating-active-down { background: var(--danger-bg); color: var(--danger-text); border-color: var(--danger); }

/* User message — plain, Claude-style: subtle neutral bubble, no accent color */
.msg-user {
  align-self: flex-end;
  background: var(--bg-tertiary);
  color: var(--text-primary);
  border-radius: 18px;
  padding: 11px 16px;
  font-size: 13px;
  line-height: 1.6;
  max-width: 72%;
  white-space: pre-wrap;
  word-break: break-word;
}

/* Typing indicator */
.typing-dots {
  display: inline-flex;
  gap: 4px;
  align-items: center;
  padding: 10px 0;
}
.typing-dots span {
  width: 7px;
  height: 7px;
  background: var(--text-tertiary);
  border-radius: 50%;
  animation: bounce 1.2s ease-in-out infinite;
}
.typing-dots span:nth-child(2) { animation-delay: .2s; }
.typing-dots span:nth-child(3) { animation-delay: .4s; }
@keyframes bounce {
  0%, 60%, 100% { transform: translateY(0); }
  30%            { transform: translateY(-5px); }
}

/* Send error */
.send-error {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 14px;
  background: var(--danger-bg);
  border: 1px solid var(--danger);
  border-radius: var(--radius);
  font-size: 12px;
  color: var(--danger-text);
  max-width: 600px;
}
.retry-btn {
  font-size: 11px;
  padding: 3px 10px;
  border: 1px solid var(--danger);
  border-radius: 12px;
  background: transparent;
  color: var(--danger);
  cursor: pointer;
  font-family: var(--font);
  flex-shrink: 0;
}
.retry-btn:hover { background: var(--danger-bg); }

/* ── Pills (quick-action bar above messages) ────────────────── */
.td-pill {
  font-size: 11px;
  padding: 5px 13px;
  border: 1px solid var(--border);
  border-radius: 20px;
  background: var(--bg-secondary);
  cursor: pointer;
  color: var(--text-secondary);
  font-family: var(--font);
  white-space: nowrap;
  transition: all .15s;
}
.td-pill:hover { background: var(--bg-tertiary); border-color: var(--text-tertiary); }

/* ── Image preview strip (above input) ──────────────────────── */
.img-preview-strip {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  padding: 6px 60px 0;
}
.img-preview-item {
  position: relative;
  flex-shrink: 0;
}
.img-preview-thumb {
  width: 64px;
  height: 64px;
  object-fit: cover;
  border-radius: 8px;
  border: 1.5px solid var(--border);
  cursor: pointer;
  display: block;
  transition: opacity .15s;
}
.img-preview-thumb:hover { opacity: .85; }
.img-preview-remove {
  position: absolute;
  top: -6px;
  right: -6px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: var(--text-primary);
  color: #fff;
  border: none;
  cursor: pointer;
  font-size: 9px;
  display: flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
}

/* ── Images inside user messages ────────────────────────────── */
.msg-user-images {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  margin-bottom: 6px;
}
.msg-user-image {
  max-width: 220px;
  max-height: 160px;
  border-radius: 10px;
  object-fit: cover;
  cursor: pointer;
  display: block;
  transition: opacity .15s;
}
.msg-user-image:hover { opacity: .9; }

/* ── Lightbox overlay ───────────────────────────────────────── */
.img-lightbox {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.82);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 99999;
  cursor: zoom-out;
}
.img-lightbox-img {
  max-width: 90vw;
  max-height: 90vh;
  border-radius: 10px;
  object-fit: contain;
  cursor: default;
  box-shadow: 0 8px 40px rgba(0,0,0,.5);
}
.img-lightbox-close {
  position: fixed;
  top: 20px;
  right: 24px;
  background: rgba(255,255,255,.12);
  border: none;
  color: #fff;
  font-size: 18px;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background .15s;
}
.img-lightbox-close:hover { background: rgba(255,255,255,.24); }

/* ── Input area ─────────────────────────────────────────────── */
.input-outer {
  padding: 8px 60px 16px;
  flex-shrink: 0;
}
.input-wrap {
  border: 1.5px solid var(--border);
  border-radius: 16px;
  background: var(--bg-secondary);
  overflow: hidden;
  transition: border-color .15s;
}
.input-wrap-focused { border-color: var(--accent); }

.chat-textarea {
  width: 100%;
  padding: 14px 16px 8px;
  border: none;
  background: transparent;
  font-size: 13px;
  font-family: var(--font);
  resize: none;
  outline: none;
  box-shadow: none;
  color: var(--text-primary);
  line-height: 1.5;
  display: block;
}
/* Override WP admin's default .wp-core-ui textarea:focus blue outline/shadow */
.chat-textarea:focus,
.chat-textarea:focus-visible {
  outline: none;
  box-shadow: none;
  border-color: transparent;
}
.chat-textarea::placeholder { color: var(--text-tertiary); }

.input-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 6px 12px 10px;
}
.toolbar-left, .toolbar-right {
  display: flex;
  align-items: center;
  gap: 8px;
}

.attach-btn {
  width: 28px;
  height: 28px;
  border: none;
  background: transparent;
  cursor: pointer;
  color: var(--text-tertiary);
  font-size: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  transition: background .15s;
}
.copy-draft-btn {
  padding: 4px 10px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: transparent;
  cursor: pointer;
  color: var(--text-tertiary);
  font-size: 11px;
  font-family: var(--font);
  transition: all .15s;
}
.copy-draft-btn:hover { background: var(--bg-tertiary); color: var(--text-secondary); }

.model-selector {
  position: relative;
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 11px;
  color: var(--text-tertiary);
  cursor: pointer;
  padding: 4px 8px;
  border: 1px solid var(--border);
  border-radius: 6px;
  user-select: none;
  transition: background .15s;
}
.model-selector:hover { background: var(--bg-tertiary); }

/* Teleported dropdown — rendered at body level to escape overflow:hidden */
.model-dropdown-portal {
  background: var(--bg-primary);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: 0 4px 16px rgba(0,0,0,0.12);
  min-width: 140px;
  overflow: hidden;
}
.model-option-portal {
  display: block;
  width: 100%;
  padding: 8px 14px;
  text-align: left;
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-secondary);
  background: transparent;
  border: none;
  cursor: pointer;
  transition: background .12s;
}
.model-option-portal:hover { background: var(--bg-secondary); }
.model-option-portal-active { color: var(--accent); font-weight: 600; }

.send-btn {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: var(--accent);
  border: none;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background .15s;
  flex-shrink: 0;
}
.send-btn:hover:not(:disabled) { background: var(--accent-hover); }
.send-btn:disabled { opacity: 0.5; cursor: not-allowed; }

.status-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--success);
  flex-shrink: 0;
}

.disclaimer {
  text-align: center;
  margin-top: 6px;
  font-size: 10px;
  color: var(--text-tertiary);
}

/* ── Quick-action pills bar (above messages, optional) ────────── */
.quick-actions-bar {
  padding: 6px 20px;
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  flex-shrink: 0;
  border-bottom: 1px solid var(--border-light);
  background: var(--bg-primary);
}
</style>
