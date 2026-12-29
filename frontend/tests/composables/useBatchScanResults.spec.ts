import { useBatchScanFilters } from '@/composables/useBatchScanFilters'
import { useBatchScanResults } from '@/composables/useBatchScanResults'
import { useScannerStore } from '@/stores/industry/scanner'
import { PAGE_SIZE } from '@/utils/batchScanOptions'
import { batchScanItem } from './batchScanFixtures'
import { mountComposable } from './mountComposable'

function mountResults() {
  return mountComposable(() => {
    const filters = useBatchScanFilters()
    filters.minMarginFilter.value = null
    filters.minDailyVolFilter.value = null
    return { filters, results: useBatchScanResults(filters) }
  }).result
}

function names(items: Array<{ typeName: string | null }>): Array<string | null> {
  return items.map(item => item.typeName)
}

describe('useBatchScanResults', () => {
  it('sorts by ISK per day descending and keeps unknown amounts last in both directions', () => {
    const { results } = mountResults()
    useScannerStore().scanResults = [
      batchScanItem({ typeId: 1, typeName: 'Unknown', iskPerDay: null }),
      batchScanItem({ typeId: 2, typeName: 'Low', iskPerDay: 10 }),
      batchScanItem({ typeId: 3, typeName: 'High', iskPerDay: 900 }),
    ]

    const descending = names(results.filteredResults.value)
    results.toggleSort('iskPerDay')
    const ascending = names(results.filteredResults.value)

    expect({ descending, ascending }).toEqual({
      descending: ['High', 'Low', 'Unknown'],
      ascending: ['Low', 'High', 'Unknown'],
    })
  })

  it('filters by category label, minimum margin and minimum daily volume', () => {
    const { filters, results } = mountResults()
    useScannerStore().scanResults = [
      batchScanItem({ typeId: 1, typeName: 'Kept', categoryLabel: 'Drones', marginPercent: 20, dailyVolume: 80 }),
      batchScanItem({ typeId: 2, typeName: 'Wrong category', categoryLabel: 'Rigs', marginPercent: 20, dailyVolume: 80 }),
      batchScanItem({ typeId: 3, typeName: 'Unknown margin', categoryLabel: 'Drones', marginPercent: null, dailyVolume: 80 }),
      batchScanItem({ typeId: 4, typeName: 'Thin volume', categoryLabel: 'Drones', marginPercent: 20, dailyVolume: 5 }),
    ]

    filters.categoryFilter.value = 'drones'
    filters.minMarginFilter.value = 10
    filters.minDailyVolFilter.value = 50

    expect(names(results.filteredResults.value)).toEqual(['Kept'])
  })

  it('keeps only the favorites when the favorites category is selected', () => {
    const { filters, results } = mountResults()
    const scannerStore = useScannerStore()
    scannerStore.scanResults = [batchScanItem({ typeId: 1, typeName: 'Starred' }), batchScanItem({ typeId: 2, typeName: 'Plain' })]
    scannerStore.favorites = [{ typeId: 1, createdAt: '2026-01-01T00:00:00Z' }]

    filters.categoryFilter.value = 'favorites'

    expect(names(results.filteredResults.value)).toEqual(['Starred'])
  })

  it('slices the results by page and returns to the first page when the sort changes', () => {
    const { results } = mountResults()
    useScannerStore().scanResults = Array.from({ length: PAGE_SIZE + 5 }, (_, index) => batchScanItem({ typeId: index + 1, iskPerDay: index }))

    results.currentPage.value = 2
    const secondPage = results.paginatedResults.value.length
    results.toggleSort('marginPercent')

    expect({ secondPage, totalPages: results.totalPages.value, pageAfterSort: results.currentPage.value }).toEqual({ secondPage: 5, totalPages: 2, pageAfterSort: 1 })
  })
})
