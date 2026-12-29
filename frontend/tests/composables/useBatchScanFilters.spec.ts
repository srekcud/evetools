import { flushPromises } from '@vue/test-utils'
import { apiRequest } from '@/services/api'
import { useBatchScanFilters } from '@/composables/useBatchScanFilters'
import { useScannerStore } from '@/stores/industry/scanner'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PREFERRED_STRUCTURE_ID = 1_000_000_000_001
const OTHER_STRUCTURE_ID = 1_000_000_000_002

function mountFilters() {
  return mountComposable(() => useBatchScanFilters()).result
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('useBatchScanFilters', () => {
  it('scans every category when the favorites category is selected', () => {
    const filters = mountFilters()

    filters.categoryFilter.value = 'favorites'

    expect(filters.scannedCategory.value).toBe('all')
  })

  it('treats a cleared or non-finite minimum as no minimum', () => {
    const filters = mountFilters()

    filters.minMarginFilter.value = null
    filters.minDailyVolFilter.value = Number.NaN

    expect({ margin: filters.appliedMinMargin.value, volume: filters.appliedMinDailyVolume.value }).toEqual({ margin: null, volume: null })
  })

  it('reports no stale filters before any scan, then reports a changed filter after a scan', () => {
    const filters = mountFilters()
    const scannerStore = useScannerStore()
    expect(filters.filtersChangedSinceScan.value).toBe(false)

    scannerStore.lastScanAt = new Date()
    scannerStore.scanFilters = { category: 'all', minMargin: 5, minDailyVolume: 50, sellVenue: 'structure', structureId: null }
    expect(filters.filtersChangedSinceScan.value).toBe(false)

    filters.minMarginFilter.value = 1
    expect(filters.filtersChangedSinceScan.value).toBe(true)
  })

  it('selects the preferred market structure among the configured ones', async () => {
    vi.mocked(apiRequest).mockResolvedValue({
      preferredMarketStructureId: PREFERRED_STRUCTURE_ID,
      preferredMarketStructureName: 'Preferred',
      marketStructures: [{ id: OTHER_STRUCTURE_ID, name: 'Other' }, { id: PREFERRED_STRUCTURE_ID, name: 'Preferred' }],
    })
    const filters = mountFilters()

    await filters.loadMarketStructures()
    await flushPromises()

    expect({ structureId: filters.structureIdFilter.value, count: filters.marketStructures.value.length }).toEqual({ structureId: PREFERRED_STRUCTURE_ID, count: 2 })
  })

  it('falls back to the preferred structure alone when no structure list is configured', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ preferredMarketStructureId: PREFERRED_STRUCTURE_ID, preferredMarketStructureName: 'Preferred', marketStructures: [] })
    const filters = mountFilters()

    await filters.loadMarketStructures()

    expect({ structureId: filters.structureIdFilter.value, structures: filters.marketStructures.value }).toEqual({
      structureId: PREFERRED_STRUCTURE_ID,
      structures: [{ id: PREFERRED_STRUCTURE_ID, name: 'Preferred' }],
    })
  })

  it('keeps the filters untouched when the settings request fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('offline'))
    const filters = mountFilters()

    await filters.loadMarketStructures()

    expect({ structureId: filters.structureIdFilter.value, structures: filters.marketStructures.value }).toEqual({ structureId: null, structures: [] })
  })
})
