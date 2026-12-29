import { computed, ref } from 'vue'
import { useScannerStore } from '@/stores/industry/scanner'
import { useTypeNames } from '@/composables/useTypeNames'
import type { BatchScanFilters } from '@/composables/useBatchScanFilters'
import type { BatchScanItem } from '@/stores/industry/types'
import { ALL_CATEGORIES, CATEGORY_LABEL_MAP, FAVORITES_CATEGORY, PAGE_SIZE } from '@/utils/batchScanOptions'

export type SortKey = 'typeName' | 'categoryLabel' | 'marginPercent' | 'profitPerUnit' | 'dailyVolume' | 'iskPerDay' | 'materialCost' | 'exportCost' | 'importCost' | 'sellPrice' | 'meUsed' | 'activityType'

export function useBatchScanResults(filters: Pick<BatchScanFilters, 'categoryFilter' | 'appliedMinMargin' | 'minDailyVolFilter'>) {
  const scannerStore = useScannerStore()
  const { typeNameLabel } = useTypeNames()

  const sortKey = ref<SortKey>('iskPerDay')
  const sortAsc = ref(false)
  const currentPage = ref(1)

  function sortValue(item: BatchScanItem): BatchScanItem[SortKey] {
    return sortKey.value === 'typeName' ? typeNameLabel(item.typeName, item.typeId) : item[sortKey.value]
  }

  const filteredResults = computed((): BatchScanItem[] => {
    let items = [...(scannerStore.scanResults ?? [])]

    if (filters.categoryFilter.value === FAVORITES_CATEGORY) {
      items = items.filter(i => scannerStore.isFavorite(i.typeId))
    } else if (filters.categoryFilter.value !== ALL_CATEGORIES) {
      const label = CATEGORY_LABEL_MAP[filters.categoryFilter.value]
      items = items.filter(i => i.categoryLabel === label)
    }
    const minMargin = filters.appliedMinMargin.value
    if (minMargin != null) {
      // An unknown margin never satisfies a minimum margin
      items = items.filter(i => i.marginPercent != null && i.marginPercent >= minMargin)
    }
    const minDailyVol = filters.minDailyVolFilter.value
    if (minDailyVol != null) {
      items = items.filter(i => i.dailyVolume != null && i.dailyVolume >= minDailyVol)
    }

    items.sort((a, b) => {
      const aVal = sortValue(a)
      const bVal = sortValue(b)
      // Unknown amounts stay last whatever the sort direction
      if (aVal == null || bVal == null) {
        return Number(aVal == null) - Number(bVal == null)
      }
      if (typeof aVal === 'string' && typeof bVal === 'string') {
        return sortAsc.value ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal)
      }
      const diff = (aVal as number) - (bVal as number)
      return sortAsc.value ? diff : -diff
    })

    return items
  })

  const totalPages = computed(() => Math.max(1, Math.ceil(filteredResults.value.length / PAGE_SIZE)))

  const paginatedResults = computed(() => {
    const start = (currentPage.value - 1) * PAGE_SIZE
    return filteredResults.value.slice(start, start + PAGE_SIZE)
  })

  function toggleSort(key: SortKey): void {
    if (sortKey.value === key) {
      sortAsc.value = !sortAsc.value
    } else {
      sortKey.value = key
      sortAsc.value = false
    }
    currentPage.value = 1
  }

  return { sortKey, sortAsc, currentPage, filteredResults, totalPages, paginatedResults, toggleSort }
}
