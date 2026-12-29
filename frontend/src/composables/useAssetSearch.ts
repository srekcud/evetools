import { computed, onUnmounted, watch, type Ref } from 'vue'
import { ASSET_SEARCH_DEBOUNCE_MS, ASSET_SEARCH_MIN_LENGTH, AUTO_EXPAND_MAX_LOCATIONS, SEARCH_REVEAL_CONTAINER_LIMIT } from '@/constants/assetsConstants'
import type { AssetSearchState } from '@/composables/useAssetBrowse'
import { normalizeSearchText } from '@/utils/commandPaletteSearch'
import type { Asset, AssetLocationSummaryRow } from '@/types'

interface AssetSearchSources {
  searchQuery: Readonly<Ref<string>>
  isTypeView: Readonly<Ref<boolean>>
  serverSearch: Readonly<Ref<AssetSearchState | null>>
  summaryLocations: Readonly<Ref<AssetLocationSummaryRow[]>>
  locationOfItem: Readonly<Ref<Map<number, number>>>
  childRows: Readonly<Ref<Map<number, Asset[]>>>
  runSearch: (query: string) => Promise<void>
  loadLocation: (locationId: number) => Promise<void>
  loadContainer: (itemId: number) => Promise<void>
  reopenLocation: (locationName: string) => void
  expandContainers: (itemIds: Iterable<number>) => void
  reportLoadFailure: (failure: unknown) => void
}

function containsQuery(text: string, query: string): boolean {
  return normalizeSearchText(text).includes(query)
}

export function matchesLocationRow(location: AssetLocationSummaryRow, query: string): boolean {
  return containsQuery(location.locationName, query) ||
    (location.solarSystemName !== null && containsQuery(location.solarSystemName, query))
}

export function matchedThroughSearch(rows: Asset[], state: AssetSearchState): Asset[] {
  return rows.filter(row => state.hitItemIds.has(row.itemId) || state.pathItemIds.has(row.itemId))
}

export function useAssetSearch(sources: AssetSearchSources) {
  let searchTimeoutId: ReturnType<typeof setTimeout> | null = null

  const normalizedSearchQuery = computed(() => normalizeSearchText(sources.searchQuery.value))

  const activeSearch = computed<AssetSearchState | null>(() =>
    sources.searchQuery.value.trim().length >= ASSET_SEARCH_MIN_LENGTH ? sources.serverSearch.value : null,
  )

  const searchIsTruncated = computed(() => activeSearch.value?.truncated === true)

  function showsEverythingInContainer(containerId: number, state: AssetSearchState): boolean {
    const locationId = sources.locationOfItem.value.get(containerId)
    return state.hitItemIds.has(containerId) || (locationId !== undefined && state.locationIds.has(locationId))
  }

  const visibleContainerContents = computed(() => {
    const state = activeSearch.value
    if (state === null || sources.isTypeView.value) {
      return sources.childRows.value
    }
    const visible = new Map<number, Asset[]>()
    for (const [containerId, rows] of sources.childRows.value) {
      visible.set(containerId, showsEverythingInContainer(containerId, state) ? rows : matchedThroughSearch(rows, state))
    }
    return visible
  })

  async function openLocationRow(row: AssetLocationSummaryRow) {
    sources.reopenLocation(row.locationName)
    await sources.loadLocation(row.locationId)
  }

  async function openHitContainers(locationId: number, state: AssetSearchState, opened: Set<number>) {
    const budgetLeft = () => SEARCH_REVEAL_CONTAINER_LIMIT - opened.size
    for (const path of state.pathsByLocation.get(locationId) ?? []) {
      for (const containerId of path) {
        if (opened.has(containerId)) {
          continue
        }
        if (budgetLeft() <= 0) {
          return
        }
        opened.add(containerId)
        await sources.loadContainer(containerId)
      }
    }
  }

  async function revealSearchMatches() {
    const state = activeSearch.value
    if (state === null) {
      return
    }
    const throughContent = sources.summaryLocations.value
      .filter(row => state.rootLocationIds.has(row.locationId) && !state.locationIds.has(row.locationId))
      .slice(0, AUTO_EXPAND_MAX_LOCATIONS)
    const openedContainers = new Set<number>()
    try {
      await Promise.all(throughContent.map(openLocationRow))
      for (const row of throughContent) {
        await openHitContainers(row.locationId, state, openedContainers)
      }
    } catch (e) {
      sources.reportLoadFailure(e)
      return
    }
    sources.expandContainers(openedContainers)
  }

  async function searchOnServer(query: string) {
    try {
      await sources.runSearch(query)
      await revealSearchMatches()
    } catch (e) {
      sources.reportLoadFailure(e)
    }
  }

  function stopSearchTimeout() {
    if (searchTimeoutId === null) return
    clearTimeout(searchTimeoutId)
    searchTimeoutId = null
  }

  watch(sources.searchQuery, (query) => {
    stopSearchTimeout()
    if (query.trim().length < ASSET_SEARCH_MIN_LENGTH) {
      void searchOnServer(query)
      return
    }
    searchTimeoutId = setTimeout(() => {
      searchTimeoutId = null
      void searchOnServer(query)
    }, ASSET_SEARCH_DEBOUNCE_MS)
  })

  onUnmounted(stopSearchTimeout)

  return {
    normalizedSearchQuery,
    activeSearch,
    searchIsTruncated,
    visibleContainerContents,
    searchOnServer,
    stopSearchTimeout,
  }
}
