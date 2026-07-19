<template>
  <div class="flex h-full overflow-hidden relative">
    <!-- Backdrop for non-desktop sidebar -->
    <Transition name="sidebar-fade">
      <div
        v-if="!isDesktop && sidebarOpen"
        class="absolute inset-0 z-30 bg-black/40"
        @click="sidebarOpen = false"
      />
    </Transition>

    <AppSidebar
      :open="isDesktop || sidebarOpen"
      :is-desktop="isDesktop"
      @close="sidebarOpen = false"
    />

    <div class="flex flex-col flex-1 min-w-0 overflow-hidden">
      <AppTopbar
        v-if="!route.meta?.hideTopbar"
        :is-desktop="isDesktop"
        @toggle-sidebar="sidebarOpen = !sidebarOpen"
      />

      <!-- Global API key missing banner -->
      <Transition name="banner-fade">
        <div v-if="apiKeyMissing && !bannerDismissed" class="api-key-banner">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <span>Anthropic API key is not configured. AI features will not work until a key is set.</span>
          <router-link to="/settings" class="api-key-link">Go to Settings →</router-link>
          <button class="api-key-dismiss" @click="bannerDismissed = true" aria-label="Dismiss">✕</button>
        </div>
      </Transition>

      <main
        :class="isFullScreen
          ? 'flex-1 overflow-hidden'
          : 'flex-1 overflow-y-auto p-5 bg-[var(--bg-secondary)]'"
      >
        <RouterView />
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, provide } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { useBreakpoint } from '@/composables/useBreakpoint.js'
import { useApi } from '@/composables/useApi.js'
import AppSidebar from '@/components/AppSidebar.vue'
import AppTopbar  from '@/components/AppTopbar.vue'

const { isDesktop } = useBreakpoint()
const sidebarOpen    = ref(false)
const route          = useRoute()
const isFullScreen   = computed(() => !!route.meta?.fullScreen)

// Pages that hide AppTopbar (hideTopbar meta) still need a way to open the
// sidebar on tablet/mobile, since that button normally lives in AppTopbar.
provide('isDesktop', isDesktop)
provide('toggleSidebar', () => { sidebarOpen.value = !sidebarOpen.value })

// API key check
const { get } = useApi()
const apiKeyMissing   = ref(false)
const bannerDismissed = ref(false)

onMounted(async () => {
  try {
    const res = await get('/settings')
    if (res.success) {
      const key = res.data?.anthropic_api_key ?? ''
      apiKeyMissing.value = !key || key === 'sk-ant-...'
    }
  } catch {
    // silently ignore — don't block the app
  }
})
</script>

<style scoped>
.api-key-banner {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 16px;
  background: #fff8e6;
  border-bottom: 1px solid #f5c842;
  font-size: 13px;
  color: #7a4606;
  flex-shrink: 0;
  flex-wrap: wrap;
}
.api-key-link {
  font-weight: 600;
  color: var(--accent);
  text-decoration: none;
  white-space: nowrap;
}
.api-key-link:hover { text-decoration: underline; }
.api-key-dismiss {
  margin-left: auto;
  background: none;
  border: none;
  cursor: pointer;
  font-size: 12px;
  color: #7a4606;
  padding: 2px 6px;
  border-radius: 4px;
  line-height: 1;
}
.api-key-dismiss:hover { background: rgba(0,0,0,.06); }
.banner-fade-enter-active,
.banner-fade-leave-active { transition: opacity .2s, max-height .2s; }
.banner-fade-enter-from,
.banner-fade-leave-to { opacity: 0; max-height: 0; }
</style>
