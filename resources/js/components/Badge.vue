<template>
  <span :class="['tw-badge', `tw-badge--${variant}`]">
    <slot>{{ label }}</slot>
  </span>
</template>

<script setup>
defineProps({
  label:   { type: String, default: '' },
  variant: { type: String, default: 'neutral' },
  // Supported variants:
  // 'success' | 'warning' | 'danger' | 'info' | 'purple' | 'neutral' | 'accent'
})
</script>

<style scoped>
.tw-badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 9px;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 600;
  line-height: 1.6;
  white-space: nowrap;
  font-family: var(--font);
}
.tw-badge--success { background: var(--success-bg);  color: var(--success-text); }
.tw-badge--warning { background: var(--warning-bg);  color: var(--warning-text); }
.tw-badge--danger  { background: var(--danger-bg);   color: var(--danger-text);  }
.tw-badge--info    { background: #e0f2fe;             color: #0369a1;             }
.tw-badge--purple  { background: var(--purple-bg);   color: var(--purple-text);  }
.tw-badge--accent  { background: var(--accent-light); color: var(--accent);      }
.tw-badge--neutral { background: var(--bg-tertiary);  color: var(--text-secondary); }
</style>
