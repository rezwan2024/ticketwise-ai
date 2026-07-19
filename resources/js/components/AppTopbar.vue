<template>
  <header class="flex-shrink-0 flex items-center gap-4 px-6 bg-white border-b border-[var(--border)]"
          style="height: 52px;">
    <!-- Hamburger — tablet/mobile only -->
    <button
      v-if="!isDesktop"
      class="p-1.5 -ml-1.5 rounded text-[var(--text-secondary)] hover:bg-[var(--bg-secondary)] transition-colors"
      aria-label="Toggle sidebar"
      @click="$emit('toggle-sidebar')"
    >
      <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <line x1="3" y1="6"  x2="21" y2="6"/>
        <line x1="3" y1="12" x2="21" y2="12"/>
        <line x1="3" y1="18" x2="21" y2="18"/>
      </svg>
    </button>

    <span class="text-[17px] font-bold tracking-[-0.3px] text-[var(--text-primary)]">
      {{ pageTitle }}
    </span>
    <span class="text-[13px] text-[var(--text-tertiary)] font-normal">
      {{ pageBreadcrumb }}
    </span>
  </header>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'

const props = defineProps({
  isDesktop: { type: Boolean, required: true },
})
defineEmits(['toggle-sidebar'])

const route = useRoute()

const pageTitle = computed(() => route.meta?.title ?? 'TicketWise AI')
const pageBreadcrumb = computed(() => route.meta?.breadcrumb ?? `TicketWise AI / ${route.meta?.title ?? ''}`)
</script>
