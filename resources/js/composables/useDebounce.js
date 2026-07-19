import { ref, watch } from 'vue'

/**
 * Returns a debounced copy of `source` that updates after `delay` ms of inactivity.
 *
 * Usage:
 *   const search = ref('')
 *   const debouncedSearch = useDebounced(search, 300)
 *   watch(debouncedSearch, (val) => fetchResults(val))
 */
export function useDebounced(source, delay = 300) {
  const debounced = ref(source.value)
  let timer = null

  watch(source, (val) => {
    clearTimeout(timer)
    timer = setTimeout(() => { debounced.value = val }, delay)
  })

  return debounced
}

/**
 * Returns a debounced function wrapper.
 *
 * Usage:
 *   const search = useDebounceFn((val) => fetchResults(val), 300)
 *   search(query)
 */
export function useDebounceFn(fn, delay = 300) {
  let timer = null
  return (...args) => {
    clearTimeout(timer)
    timer = setTimeout(() => fn(...args), delay)
  }
}
