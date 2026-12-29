import { computed, ref } from 'vue'
import { useScannerStore } from '@/stores/industry/scanner'
import { apiRequest } from '@/services/api'
import { ALL_CATEGORIES, FAVORITES_CATEGORY } from '@/utils/batchScanOptions'

export type MarketStructureOption = { id: number; name: string }

type UserSettingsResponse = {
  preferredMarketStructureId: number | null
  preferredMarketStructureName: string | null
  marketStructures: MarketStructureOption[]
}

const DEFAULT_MIN_MARGIN_PERCENT = 5
const DEFAULT_MIN_DAILY_VOLUME = 50

function finiteNumberOrNull(value: number | null): number | null {
  return typeof value === 'number' && Number.isFinite(value) ? value : null
}

export function useBatchScanFilters() {
  const scannerStore = useScannerStore()

  const categoryFilter = ref(ALL_CATEGORIES)
  const minMarginFilter = ref<number | null>(DEFAULT_MIN_MARGIN_PERCENT)
  const minDailyVolFilter = ref<number | null>(DEFAULT_MIN_DAILY_VOLUME)
  const sellVenueFilter = ref('structure')
  const structureIdFilter = ref<number | null>(null)
  const marketStructures = ref<MarketStructureOption[]>([])

  const scannedCategory = computed((): string => categoryFilter.value === FAVORITES_CATEGORY ? ALL_CATEGORIES : categoryFilter.value)
  const appliedMinMargin = computed((): number | null => finiteNumberOrNull(minMarginFilter.value))
  const appliedMinDailyVolume = computed((): number | null => finiteNumberOrNull(minDailyVolFilter.value))
  const filtersChangedSinceScan = computed((): boolean => {
    if (scannerStore.lastScanAt === null || scannerStore.scanLoading) return false
    const scanned = scannerStore.scanFilters
    return scanned.category !== scannedCategory.value
      || scanned.minMargin !== appliedMinMargin.value
      || scanned.minDailyVolume !== appliedMinDailyVolume.value
      || scanned.sellVenue !== sellVenueFilter.value
      || scanned.structureId !== structureIdFilter.value
  })

  async function loadMarketStructures(): Promise<void> {
    try {
      const settings = await apiRequest<UserSettingsResponse>('/me/settings')
      if (settings.marketStructures?.length > 0) {
        marketStructures.value = settings.marketStructures
        structureIdFilter.value = settings.preferredMarketStructureId ?? settings.marketStructures[0].id
      } else if (settings.preferredMarketStructureId) {
        marketStructures.value = [{ id: settings.preferredMarketStructureId, name: settings.preferredMarketStructureName ?? 'Unknown' }]
        structureIdFilter.value = settings.preferredMarketStructureId
      }
    } catch { /* best-effort */ }
  }

  return {
    categoryFilter,
    minMarginFilter,
    minDailyVolFilter,
    sellVenueFilter,
    structureIdFilter,
    marketStructures,
    scannedCategory,
    appliedMinMargin,
    appliedMinDailyVolume,
    filtersChangedSinceScan,
    loadMarketStructures,
  }
}

export type BatchScanFilters = ReturnType<typeof useBatchScanFilters>
