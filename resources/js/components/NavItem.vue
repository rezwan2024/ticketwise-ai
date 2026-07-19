<template>
  <a :class="{ active }" @click.prevent="$emit('click')">
    <span class="nav-icon">
      <slot name="icon" />
    </span>
    <span class="nav-label"><slot /></span>
    <span
      v-if="badge"
      class="nav-badge"
      :style="{ backgroundColor: badgeColor || 'var(--accent)' }"
    >{{ badge }}</span>
  </a>
</template>

<script setup>
defineProps({
  to:         { type: String,  required: true },
  active:     { type: Boolean, default: false },
  badge:      { type: Number,  default: null },
  badgeColor: { type: String,  default: null },
})
defineEmits(['click'])
</script>

<style scoped>
/* Scoped CSS: a[data-v-xxx] specificity (0,1,1). !important on layout/spacing to beat any
   WP admin overrides and our own box-sizing reset. */
a {
  display: flex !important;
  align-items: center !important;
  gap: 10px !important;
  padding: 9px 18px !important;
  color: var(--text-secondary) !important;
  cursor: pointer !important;
  transition: all 0.15s !important;
  border-left: 3px solid transparent !important;
  border-top: none !important;
  border-right: none !important;
  border-bottom: none !important;
  font-size: 14px !important;
  font-weight: 400 !important;
  text-decoration: none !important;
  line-height: 1.4 !important;
  background: none !important;
  width: 100% !important;
  box-sizing: border-box !important;
}
a:hover {
  color: var(--text-primary) !important;
  background: var(--nav-hover) !important;
  text-decoration: none !important;
}
a.active {
  color: var(--accent) !important;
  background: var(--nav-active) !important;
  border-left-color: var(--accent) !important;
  font-weight: 600 !important;
  box-shadow: inset 3px 0 0 var(--accent) !important;
  text-decoration: none !important;
}
.nav-icon {
  width: 18px;
  height: 18px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}
.nav-icon :deep(svg) {
  width: 18px;
  height: 18px;
}
.nav-label {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.nav-badge {
  margin-left: auto;
  flex-shrink: 0;
  font-size: 10px;
  color: #fff;
  padding: 1px 7px;
  border-radius: 10px;
  font-weight: 600;
}
</style>
