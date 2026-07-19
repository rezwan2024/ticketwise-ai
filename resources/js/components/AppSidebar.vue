<template>
  <!-- Backdrop (non-desktop only) -->
  <Transition name="sidebar-fade">
    <div
      v-if="!isDesktop && open"
      class="absolute inset-0 z-30 bg-black/40"
      @click="$emit('close')"
    />
  </Transition>

  <!-- Sidebar -->
  <nav
    :class="[
      'flex flex-col flex-shrink-0 overflow-y-auto overflow-x-hidden z-40',
      'bg-white border-r border-[var(--border)]',
      'transition-[width,transform] duration-200 ease-in-out',
      isDesktop
        ? (collapsed ? 'relative w-[64px] h-full translate-x-0' : 'relative w-[248px] h-full translate-x-0')
        : 'absolute top-0 left-0 h-full w-[248px]',
      !isDesktop && !open ? '-translate-x-full' : 'translate-x-0',
      isDesktop && collapsed ? 'sidebar-collapsed' : '',
    ]"
  >
    <!-- Brand -->
    <div
      class="pt-5 pb-4 border-b-2 border-[var(--border)] flex items-center"
      :class="isDesktop && collapsed ? 'px-0 justify-center' : 'px-[18px] justify-between gap-2'"
    >
      <div v-if="!(isDesktop && collapsed)" class="min-w-0">
        <h1 class="flex items-center gap-[10px] text-[17px] font-bold tracking-[-0.4px] text-[var(--text-primary)]">
          <span class="flex items-center justify-center w-[34px] h-[34px] rounded-[9px] text-[15px] font-extrabold text-white flex-shrink-0"
                style="background: linear-gradient(135deg, #E07B39 0%, #C96B2A 100%); box-shadow: 0 2px 8px rgba(224,123,57,0.35);">
            T
          </span>
          <span>TicketWise AI</span>
        </h1>
        <small class="block mt-1 ml-[44px] text-[11px] text-[var(--text-tertiary)]">v1.0.0 · BuddyBoss</small>
      </div>
      <button
        v-if="isDesktop"
        class="flex-shrink-0 w-6 h-6 flex items-center justify-center rounded text-[var(--text-tertiary)] hover:bg-[var(--bg-secondary)] hover:text-[var(--text-primary)] transition-colors"
        :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        @click="toggleCollapse"
      >
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <rect x="3" y="4" width="18" height="16" rx="2"/>
          <line x1="9" y1="4" x2="9" y2="20"/>
          <polyline v-if="collapsed" points="14 9 17 12 14 15"/>
          <polyline v-else points="6 9 3 12 6 15"/>
        </svg>
      </button>
    </div>

    <!-- Nav — Workspace -->
    <div v-if="!(isDesktop && collapsed)" class="pt-5 pb-[6px] px-[18px] text-[11px] font-medium uppercase tracking-[1.5px] text-[var(--text-tertiary)]">
      Workspace
    </div>
    <NavItem to="/dashboard" :active="isActive('/dashboard', true)" @click="navigate('/dashboard')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <rect x="3" y="3" width="7" height="7" rx="1.5"/>
          <rect x="14" y="3" width="7" height="7" rx="1.5"/>
          <rect x="3" y="14" width="7" height="7" rx="1.5"/>
          <rect x="14" y="14" width="7" height="7" rx="1.5"/>
        </svg>
      </template>
      Dashboard
    </NavItem>
    <NavItem to="/tickets" :active="isActive('/tickets')" @click="navigate('/tickets')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
          <polyline points="22,6 12,13 2,6"/>
        </svg>
      </template>
      Ticket analysis
    </NavItem>
    <NavItem to="/ticket-log" :active="isActive('/ticket-log')" @click="navigate('/ticket-log')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M4 5h16"/><path d="M4 12h16"/><path d="M4 19h16"/>
          <path d="M7 5v14"/><path d="M17 5v14"/>
        </svg>
      </template>
      Ticket log
    </NavItem>
    <NavItem to="/qa-review" :active="isActive('/qa-review')" @click="navigate('/qa-review')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M9 11l3 3L22 4"/>
          <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
        </svg>
      </template>
      QA review
    </NavItem>
    <NavItem to="/prod" :active="isActive('/prod')" @click="navigate('/prod')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <circle cx="12" cy="12" r="3"/>
          <path d="M20.5 9.5a9 9 0 0 0-1-2.4l1.7-1.7-2.1-2.1-1.7 1.7a9 9 0 0 0-2.4-1V1.5h-3v2.5a9 9 0 0 0-2.4 1L7.9 3.3 5.8 5.4l1.7 1.7a9 9 0 0 0-1 2.4H4v3h2.5a9 9 0 0 0 1 2.4l-1.7 1.7 2.1 2.1 1.7-1.7a9 9 0 0 0 2.4 1V20.5h3v-2.5a9 9 0 0 0 2.4-1l1.7 1.7 2.1-2.1-1.7-1.7a9 9 0 0 0 1-2.4H22.5v-3h-2z"/>
        </svg>
      </template>
      PROD
    </NavItem>
    <NavItem to="/jira-escalations" :active="isActive('/jira-escalations')" @click="navigate('/jira-escalations')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
          <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
        </svg>
      </template>
      Jira escalations
    </NavItem>
    <NavItem to="/study-tickets" :active="isActive('/study-tickets')" @click="navigate('/study-tickets')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/>
          <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>
        </svg>
      </template>
      Study tickets
    </NavItem>
    <NavItem to="/task-list" :active="isActive('/task-list')" @click="navigate('/task-list')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <rect x="3" y="5" width="6" height="6" rx="1"/>
          <rect x="3" y="13" width="6" height="6" rx="1"/>
          <line x1="13" y1="8" x2="21" y2="8"/>
          <line x1="13" y1="16" x2="21" y2="16"/>
        </svg>
      </template>
      Task list
    </NavItem>

    <!-- Nav — AI -->
    <div v-if="!(isDesktop && collapsed)" class="pt-5 pb-[6px] px-[18px] text-[11px] font-medium uppercase tracking-[1.5px] text-[var(--text-tertiary)]">
      AI
    </div>
    <NavItem to="/system-prompts" :active="isActive('/system-prompts')" @click="navigate('/system-prompts')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M12 2a4 4 0 0 1 4 4v2a4 4 0 0 1-8 0V6a4 4 0 0 1 4-4z"/>
          <path d="M6 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2"/>
        </svg>
      </template>
      System prompts
    </NavItem>
    <NavItem to="/knowledge-base" :active="isActive('/knowledge-base')" @click="navigate('/knowledge-base')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
          <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
        </svg>
      </template>
      Knowledge base
    </NavItem>

    <!-- Nav — Performance -->
    <div v-if="!(isDesktop && collapsed)" class="pt-5 pb-[6px] px-[18px] text-[11px] font-medium uppercase tracking-[1.5px] text-[var(--text-tertiary)]">
      Performance
    </div>
    <NavItem to="/scorecard" :active="isActive('/scorecard')" @click="navigate('/scorecard')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <line x1="18" y1="20" x2="18" y2="10"/>
          <line x1="12" y1="20" x2="12" y2="4"/>
          <line x1="6" y1="20" x2="6" y2="14"/>
        </svg>
      </template>
      Scorecard
    </NavItem>
    <NavItem to="/rocks" :active="isActive('/rocks')" @click="navigate('/rocks')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
          <polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
      </template>
      Rocks tracker
    </NavItem>
    <NavItem to="/api-costs" :active="isActive('/api-costs')" @click="navigate('/api-costs')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
        </svg>
      </template>
      API costs
    </NavItem>

    <!-- Nav — System -->
    <div v-if="!(isDesktop && collapsed)" class="pt-5 pb-[6px] px-[18px] text-[11px] font-medium uppercase tracking-[1.5px] text-[var(--text-tertiary)]">
      System
    </div>
    <NavItem to="/settings" :active="isActive('/settings')" @click="navigate('/settings')">
      <template #icon>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <circle cx="12" cy="12" r="3"/>
          <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.68 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
        </svg>
      </template>
      Settings
    </NavItem>

    <!-- Footer -->
    <div
      class="mt-auto py-[14px] border-t border-[var(--border)] flex items-center gap-[10px]"
      :class="isDesktop && collapsed ? 'px-0 justify-center' : 'px-[18px]'"
    >
      <div class="w-8 h-8 rounded-full bg-accent flex items-center justify-center text-white text-[12px] font-semibold flex-shrink-0">
        {{ agentAvatar }}
      </div>
      <div v-if="!(isDesktop && collapsed)">
        <div class="text-[12px] font-medium text-[var(--text-primary)]">{{ agentName }}</div>
        <div class="text-[11px] text-[var(--text-tertiary)]">{{ agentRole }}</div>
      </div>
    </div>
  </nav>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NavItem from './NavItem.vue'

const props = defineProps({
  open:      { type: Boolean, required: true },
  isDesktop: { type: Boolean, required: true },
})
const emit = defineEmits(['close'])

const route  = useRoute()
const router = useRouter()

const agentName   = computed(() => window.ticketwiseAI?.agentName   ?? 'Rezwan')
const agentRole   = computed(() => window.ticketwiseAI?.agentRole   ?? 'Support Agent')
const agentAvatar = computed(() => window.ticketwiseAI?.agentAvatar ?? 'RA')

// Desktop-only sidebar collapse — persisted so the preference sticks across page loads.
const collapsed = ref(localStorage.getItem('tw-sidebar-collapsed') === '1')
function toggleCollapse() {
  collapsed.value = !collapsed.value
  localStorage.setItem('tw-sidebar-collapsed', collapsed.value ? '1' : '0')
}

function navigate(to) {
  router.push(to)
  if (!props.isDesktop) emit('close')
}

function isActive(basePath, exact = false) {
  if (exact) return route.path === basePath
  return route.path === basePath || route.path.startsWith(basePath + '/')
}
</script>

<style scoped>
/* Collapsed rail: hide nav labels/badges, center icons. :deep() reaches into
   NavItem's own scoped styles since it's a child component. */
.sidebar-collapsed :deep(.nav-label),
.sidebar-collapsed :deep(.nav-badge) {
  display: none !important;
}
.sidebar-collapsed :deep(a) {
  justify-content: center !important;
  padding-left: 0 !important;
  padding-right: 0 !important;
  gap: 0 !important;
}
</style>
