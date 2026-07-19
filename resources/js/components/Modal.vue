<template>
  <Teleport to="body">
    <Transition name="modal-fade">
      <div v-if="show" class="tw-modal-backdrop" @mousedown.self="$emit('close')">
        <div :class="['tw-modal', `tw-modal--${size}`]" role="dialog" :aria-label="title">

          <!-- Header -->
          <div class="tw-modal-header">
            <span class="tw-modal-title">{{ title }}</span>
            <button class="tw-modal-close" @click="$emit('close')" aria-label="Close">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
              </svg>
            </button>
          </div>

          <!-- Body -->
          <div class="tw-modal-body">
            <slot />
          </div>

          <!-- Footer (optional) -->
          <div v-if="$slots.footer" class="tw-modal-footer">
            <slot name="footer" />
          </div>

        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
defineProps({
  show:  { type: Boolean, default: false },
  title: { type: String,  default: '' },
  size:  { type: String,  default: 'md' }, // 'sm' | 'md' | 'lg' | 'xl'
})
defineEmits(['close'])
</script>

<style scoped>
.tw-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 1000;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
}
.tw-modal {
  background: var(--bg-primary);
  border-radius: var(--radius-lg);
  box-shadow: 0 20px 60px rgba(0,0,0,0.18);
  display: flex;
  flex-direction: column;
  max-height: calc(100vh - 80px);
  width: 100%;
  overflow: hidden;
}
.tw-modal--sm { max-width: 440px; }
.tw-modal--md { max-width: 560px; }
.tw-modal--lg { max-width: 720px; }
.tw-modal--xl { max-width: 960px; }

.tw-modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 18px 22px 16px;
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}
.tw-modal-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-primary);
}
.tw-modal-close {
  width: 28px; height: 28px;
  display: flex; align-items: center; justify-content: center;
  border: none; background: none; cursor: pointer;
  color: var(--text-tertiary);
  border-radius: 6px;
  transition: background .15s, color .15s;
}
.tw-modal-close:hover { background: var(--bg-tertiary); color: var(--text-primary); }

.tw-modal-body {
  flex: 1;
  overflow-y: auto;
  padding: 20px 22px;
}
.tw-modal-footer {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  padding: 14px 22px;
  border-top: 1px solid var(--border);
  flex-shrink: 0;
}

/* Transition */
.modal-fade-enter-active,
.modal-fade-leave-active { transition: opacity .18s ease; }
.modal-fade-enter-from,
.modal-fade-leave-to { opacity: 0; }
.modal-fade-enter-from .tw-modal { transform: scale(0.97); }
.modal-fade-enter-active .tw-modal { transition: transform .18s ease; }
</style>
