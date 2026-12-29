import { computed, type ComputedRef } from 'vue'
import type { BatchScanItem } from '@/stores/industry/types'
import { PERCENT } from '@/utils/batchScanOptions'

export type BestMarginItem = { item: BatchScanItem; marginPercent: number }
export type BestIskDayItem = { item: BatchScanItem; iskPerDay: number }

export function useBatchScanKpis(results: ComputedRef<BatchScanItem[]>) {
  const profitableCount = computed(() => results.value.filter(i => i.marginPercent != null && i.marginPercent > 0).length)
  const profitablePercent = computed(() => {
    if (results.value.length === 0) return 0
    return Math.round((profitableCount.value / results.value.length) * PERCENT)
  })

  const bestMarginItem = computed(() => {
    let best: BestMarginItem | null = null
    for (const item of results.value) {
      if (item.marginPercent != null && (best === null || item.marginPercent > best.marginPercent)) {
        best = { item, marginPercent: item.marginPercent }
      }
    }
    return best
  })

  const bestIskDayItem = computed(() => {
    let best: BestIskDayItem | null = null
    for (const item of results.value) {
      if (item.iskPerDay != null && (best === null || item.iskPerDay > best.iskPerDay)) {
        best = { item, iskPerDay: item.iskPerDay }
      }
    }
    return best
  })

  return { profitableCount, profitablePercent, bestMarginItem, bestIskDayItem }
}
