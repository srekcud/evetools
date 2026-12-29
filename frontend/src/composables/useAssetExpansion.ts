import { ref, type Ref } from 'vue'
import { AUTO_EXPAND_MAX_LOCATIONS, COLLAPSE_LOCATIONS_ROW_THRESHOLD } from '@/constants/assetsConstants'
import type { AssetLocationSummaryRow, AssetSummary } from '@/types'

interface AssetExpansionSources {
  fullSummary: Readonly<Ref<AssetSummary | null>>
  summaryLocations: Readonly<Ref<AssetLocationSummaryRow[]>>
  loadLocation: (locationId: number) => Promise<void>
  loadContainer: (itemId: number) => Promise<void>
  reportLoadFailure: (failure: unknown) => void
}

export function useAssetExpansion(sources: AssetExpansionSources) {
  const expandedContainers = ref<Set<number>>(new Set())
  const collapsedLocations = ref<Set<string>>(new Set())

  async function openContainer(itemId: number) {
    try {
      await sources.loadContainer(itemId)
    } catch (e) {
      sources.reportLoadFailure(e)
    }
  }

  function toggleContainer(itemId: number) {
    if (expandedContainers.value.has(itemId)) {
      expandedContainers.value.delete(itemId)
    } else {
      expandedContainers.value.add(itemId)
      void openContainer(itemId)
    }
    expandedContainers.value = new Set(expandedContainers.value)
  }

  function expandContainers(itemIds: Iterable<number>) {
    expandedContainers.value = new Set([...expandedContainers.value, ...itemIds])
  }

  async function loadExpandedLocations() {
    const pending = sources.summaryLocations.value.filter(location => !collapsedLocations.value.has(location.locationName))
    try {
      await Promise.all(pending.map(location => sources.loadLocation(location.locationId)))
    } catch (e) {
      sources.reportLoadFailure(e)
    }
  }

  function toggleLocation(locationName: string) {
    if (collapsedLocations.value.has(locationName)) {
      collapsedLocations.value.delete(locationName)
      void loadExpandedLocations()
    } else {
      collapsedLocations.value.add(locationName)
    }
    collapsedLocations.value = new Set(collapsedLocations.value)
  }

  function reopenLocation(locationName: string) {
    const reopened = new Set(collapsedLocations.value)
    reopened.delete(locationName)
    collapsedLocations.value = reopened
  }

  function applyDefaultOpenState(alreadyShown: ReadonlySet<string> = new Set()) {
    const rows = sources.fullSummary.value?.locations ?? []
    const itemCount = sources.fullSummary.value?.itemCount ?? 0
    if (rows.length <= AUTO_EXPAND_MAX_LOCATIONS && itemCount <= COLLAPSE_LOCATIONS_ROW_THRESHOLD) {
      return
    }
    collapsedLocations.value = new Set(
      rows.map(row => row.locationName).filter(name => !alreadyShown.has(name) || collapsedLocations.value.has(name)),
    )
  }

  function resetExpansion() {
    expandedContainers.value = new Set()
    collapsedLocations.value = new Set()
  }

  return {
    expandedContainers,
    collapsedLocations,
    toggleContainer,
    toggleLocation,
    expandContainers,
    reopenLocation,
    loadExpandedLocations,
    applyDefaultOpenState,
    resetExpansion,
  }
}
