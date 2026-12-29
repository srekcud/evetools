import { ref, watch, type Ref } from 'vue'
import { ASSET_SEARCH_MIN_LENGTH } from '@/constants/assetsConstants'
import type { AssetViewMode } from '@/utils/assetFilterQuery'
import type { AssetSummary } from '@/types'

interface AssetsLoaderSources {
  viewMode: Readonly<Ref<AssetViewMode>>
  selectedCharacterId: Readonly<Ref<string | null>>
  searchQuery: Readonly<Ref<string>>
  selectedSolarSystem: Ref<string>
  selectedLocation: Ref<string>
  selectedDivision: Ref<string>
  solarSystems: Readonly<Ref<string[]>>
  locations: Readonly<Ref<{ name: string }[]>>
  divisions: Readonly<Ref<{ name: string }[]>>
  fullSummary: Readonly<Ref<AssetSummary | null>>
  nextRefreshAt: Ref<string | null>
  error: Ref<string>
  showKeptSummary: (division: string) => boolean
  loadSummary: (division: string) => Promise<void>
  reloadLoaded: () => Promise<void>
  fetchPinned: () => Promise<void>
  applyDefaultOpenState: (alreadyShown?: ReadonlySet<string>) => void
  loadExpandedLocations: () => Promise<void>
  searchOnServer: (query: string) => Promise<void>
  reportLoadFailure: (failure: unknown) => void
}

export function useAssetsLoader(sources: AssetsLoaderSources) {
  const isLoading = ref(false)
  const isReloading = ref(false)
  const hasLoadedCurrentOwner = ref(false)
  let fetchSequence = 0
  let loadedDivision = ''

  function dropFiltersMissingFromSummary() {
    if (sources.selectedSolarSystem.value && !sources.solarSystems.value.includes(sources.selectedSolarSystem.value)) {
      sources.selectedSolarSystem.value = ''
    }
    if (sources.selectedLocation.value && !sources.locations.value.some(location => location.name === sources.selectedLocation.value)) {
      sources.selectedLocation.value = ''
    }
    if (sources.selectedDivision.value && !sources.divisions.value.some(division => division.name === sources.selectedDivision.value)) {
      sources.selectedDivision.value = ''
    }
  }

  async function fetchAssets() {
    if (sources.viewMode.value === 'character' && !sources.selectedCharacterId.value) return

    const sequence = ++fetchSequence
    const isReload = hasLoadedCurrentOwner.value
    const isShowingKept = !isReload && sources.showKeptSummary(sources.selectedDivision.value)
    isLoading.value = !isReload && !isShowingKept
    isReloading.value = isReload || isShowingKept
    if (isShowingKept) sources.applyDefaultOpenState()
    const keptLocationNames = new Set(isShowingKept ? sources.fullSummary.value?.locations.map(row => row.locationName) : [])
    sources.error.value = ''

    const isCorporationRequest = sources.viewMode.value === 'corporation'
    if (isCorporationRequest) {
      void sources.fetchPinned()
    }

    try {
      loadedDivision = sources.selectedDivision.value
      await sources.loadSummary(loadedDivision)
      if (sequence !== fetchSequence) return
      sources.nextRefreshAt.value = isCorporationRequest ? (sources.fullSummary.value?.nextRefreshAt ?? null) : null
      hasLoadedCurrentOwner.value = true
      dropFiltersMissingFromSummary()
      if (isReload) {
        await sources.reloadLoaded()
      } else {
        sources.applyDefaultOpenState(keptLocationNames)
      }
      if (sequence !== fetchSequence) return
      await sources.loadExpandedLocations()
      if (sources.searchQuery.value.trim().length >= ASSET_SEARCH_MIN_LENGTH) {
        await sources.searchOnServer(sources.searchQuery.value)
      }
    } catch (e) {
      if (sequence !== fetchSequence) return
      sources.reportLoadFailure(e)
    } finally {
      if (sequence === fetchSequence) {
        isLoading.value = false
        isReloading.value = false
      }
    }
  }

  function resetLoading() {
    fetchSequence++
    hasLoadedCurrentOwner.value = false
    isReloading.value = false
    isLoading.value = false
  }

  watch(sources.selectedDivision, async (division) => {
    if (!hasLoadedCurrentOwner.value || division === loadedDivision) {
      return
    }
    loadedDivision = division
    try {
      await sources.loadSummary(division)
    } catch (e) {
      sources.reportLoadFailure(e)
    }
  })

  return { isLoading, isReloading, fetchAssets, resetLoading }
}
