<template>
  <div v-if="totalPages > 1" class="tw-pag">
    <button :disabled="modelValue <= 1" @click="emit('update:modelValue', modelValue - 1)" class="tw-pag-btn">
      ‹ Prev
    </button>
    <span class="tw-pag-info">{{ modelValue }} / {{ totalPages }}</span>
    <button :disabled="modelValue >= totalPages" @click="emit('update:modelValue', modelValue + 1)" class="tw-pag-btn">
      Next ›
    </button>
    <span class="tw-pag-count">{{ total }} total</span>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  modelValue: { type: Number, default: 1 },
  total:      { type: Number, default: 0 },
  perPage:    { type: Number, default: 20 },
})
const emit = defineEmits(['update:modelValue'])

const totalPages = computed(() => Math.ceil(props.total / props.perPage))
</script>

<style scoped>
.tw-pag {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-top: 14px;
  justify-content: flex-end;
}
.tw-pag-btn {
  padding: 5px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--bg-primary);
  font-size: 12px;
  cursor: pointer;
  font-family: var(--font);
  color: var(--text-secondary);
  transition: background .15s;
}
.tw-pag-btn:hover:not(:disabled) { background: var(--bg-secondary); }
.tw-pag-btn:disabled { opacity: .4; cursor: not-allowed; }
.tw-pag-info  { font-size: 12px; color: var(--text-tertiary); }
.tw-pag-count { font-size: 11px; color: var(--text-tertiary); margin-left: 4px; }
</style>
