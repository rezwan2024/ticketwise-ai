import { ref, computed, onMounted, onBeforeUnmount } from 'vue'

export function useBreakpoint() {
  const windowWidth = ref(typeof window !== 'undefined' ? window.innerWidth : 1280)

  function onResize() {
    windowWidth.value = window.innerWidth
  }

  onMounted(() => window.addEventListener('resize', onResize))
  onBeforeUnmount(() => window.removeEventListener('resize', onResize))

  const isDesktop = computed(() => windowWidth.value >= 1280)
  const isTablet  = computed(() => windowWidth.value < 1280)
  const isMobile  = computed(() => windowWidth.value < 768)

  return { windowWidth, isDesktop, isTablet, isMobile }
}
