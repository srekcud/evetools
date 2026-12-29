import { ref, watch, type Ref } from 'vue'
import { recallCount, rememberCount } from '@/services/lastKnownCounts'

export function useLastKnownCount(key: string, currentCount: () => number): Ref<number | undefined> {
  const lastKnownCount = ref(recallCount(key))

  watch(currentCount, (count) => {
    if (count < 1) return
    lastKnownCount.value = count
    rememberCount(key, count)
  }, { immediate: true })

  return lastKnownCount
}
