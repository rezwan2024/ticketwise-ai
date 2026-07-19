<template>
  <div class="relative bg-bg-primary border border-border-light rounded-xl p-[18px] shadow-sm overflow-hidden">
    <!-- Colored top strip — green for on-track, red for off-track, grey for neutral/no data -->
    <div class="absolute top-0 left-0 right-0 h-[3px]" :style="{ background: topColor }"></div>
    <div class="text-[13px] text-text-secondary mb-[6px] font-medium leading-tight">{{ label }}</div>
    <div class="text-[30px] font-black tracking-[-1px] text-text-primary leading-none my-1">{{ value }}</div>
    <div class="text-[11px] text-text-tertiary mt-[4px]">
      {{ targetLabel }}
      <span v-if="status === 'on-track'" class="text-success ml-1">✓</span>
      <span v-else-if="status === 'off-track'" class="text-danger ml-1">✗</span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  label:       { type: String, required: true },
  value:       { type: String, default: '—' },
  targetLabel: { type: String, default: '' },
  status:      { type: String, default: 'neutral' }, // 'on-track' | 'off-track' | 'neutral'
})

const topColor = computed(() => {
  if (props.status === 'on-track')  return 'var(--success)'
  if (props.status === 'off-track') return 'var(--danger)'
  return 'var(--border)'
})
</script>
