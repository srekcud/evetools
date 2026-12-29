import { ref, type ComputedRef } from 'vue'
import type { BatchScanItem } from '@/stores/industry/types'

const COPIED_FLAG_DURATION_MS = 2000

export function useBatchScanMultibuyCopy(results: ComputedRef<BatchScanItem[]>) {
  const copied = ref(false)

  async function copyToMultibuy(): Promise<void> {
    const lines = results.value
      .filter(item => item.marginPercent != null && item.marginPercent > 0 && item.typeName !== null)
      .map(item => `${item.typeName}\t1`)
      .join('\n')

    try {
      await navigator.clipboard.writeText(lines)
      copied.value = true
      setTimeout(() => { copied.value = false }, COPIED_FLAG_DURATION_MS)
    } catch {
      // silently fail
    }
  }

  return { copied, copyToMultibuy }
}
