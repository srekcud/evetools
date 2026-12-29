import { computed, type Ref } from 'vue'
import { matchedThroughSearch, matchesLocationRow } from '@/composables/useAssetSearch'
import type { AssetSearchState } from '@/composables/useAssetBrowse'
import { useTypeNames } from '@/composables/useTypeNames'
import { filterTypeGroups, groupAssetsByType } from '@/utils/assetsByType'
import { summarizeVolume, type PackagedVolumeCatalog, type VolumeSummary } from '@/utils/assetVolume'
import { projectPinnedFirst } from '@/utils/pinnedContainers'
import type { AssetLocationSort } from '@/utils/assetFilterQuery'
import type { Asset, AssetLocationSummaryRow } from '@/types'

export interface DivisionCount {
  name: string
  count: number
}

export interface LocationSummary {
  locationId: number
  locationType: string
  locationName: string
  solarSystemName: string | null
  assets: Asset[]
  totalQuantity: number
  shipCount: number
  divisions: DivisionCount[]
  volume: VolumeSummary | null
  contentsLoaded: boolean
  isLoadingContents: boolean
}

interface AssetGroupingSources {
  rootRows: Readonly<Ref<Map<number, Asset[]>>>
  childRows: Readonly<Ref<Map<number, Asset[]>>>
  summaryLocations: Readonly<Ref<AssetLocationSummaryRow[]>>
  loadingLocationIds: Readonly<Ref<Set<number>>>
  fullListLoaded: Readonly<Ref<boolean>>
  packagedVolumeCatalog: Readonly<Ref<PackagedVolumeCatalog | null>>
  projectPinnedItemIds: Readonly<Ref<Set<number>>>
  activeSearch: Readonly<Ref<AssetSearchState | null>>
  normalizedSearchQuery: Readonly<Ref<string>>
  visibleContainerContents: Readonly<Ref<Map<number, Asset[]>>>
  searchQuery: Readonly<Ref<string>>
  isTypeView: Readonly<Ref<boolean>>
  selectedDivision: Readonly<Ref<string>>
  selectedSolarSystem: Readonly<Ref<string>>
  selectedLocation: Readonly<Ref<string>>
  locationSort: Readonly<Ref<AssetLocationSort>>
}

function compareDivisions(a: DivisionCount, b: DivisionCount): number {
  return b.count - a.count || a.name.localeCompare(b.name)
}

export function useAssetGrouping(sources: AssetGroupingSources) {
  const { typeNameLabel } = useTypeNames()

  function isInSelectedDivision(asset: Asset): boolean {
    return !sources.selectedDivision.value || asset.divisionName === sources.selectedDivision.value
  }

  const poolAssets = computed(() => [
    ...Array.from(sources.rootRows.value.values()).flat(),
    ...Array.from(sources.childRows.value.values()).flat(),
  ])

  const typeViewAssets = computed(() => {
    if (sources.selectedDivision.value === '') {
      return poolAssets.value
    }
    const assets = Array.from(sources.rootRows.value.values()).flat().filter(isInSelectedDivision)
    const queue = [...assets]
    for (let index = 0; index < queue.length; index++) {
      const contents = sources.childRows.value.get(queue[index].itemId)
      if (contents !== undefined) {
        assets.push(...contents)
        queue.push(...contents)
      }
    }
    return assets
  })

  const assetsByItemId = computed(() => new Map(poolAssets.value.map(a => [a.itemId, a])))

  function getContentsOfItem(itemId: number): Asset[] {
    return sources.visibleContainerContents.value.get(itemId) ?? []
  }

  function compareLocations(a: LocationSummary, b: LocationSummary): number {
    if (sources.locationSort.value === 'volume' && a.volume !== null && b.volume !== null) {
      return b.volume.cubicMeters - a.volume.cubicMeters || a.locationName.localeCompare(b.locationName)
    }
    if (sources.locationSort.value !== 'name') {
      return b.totalQuantity - a.totalQuantity || a.locationName.localeCompare(b.locationName)
    }
    return a.locationName.localeCompare(b.locationName)
  }

  const visibleLocationRows = computed(() => {
    let rows = sources.summaryLocations.value
    if (sources.selectedSolarSystem.value) {
      rows = rows.filter(row => row.solarSystemName === sources.selectedSolarSystem.value)
    }
    if (sources.selectedLocation.value) {
      rows = rows.filter(row => row.locationName === sources.selectedLocation.value)
    }
    const state = sources.activeSearch.value
    if (state !== null) {
      return rows.filter(row => state.locationIds.has(row.locationId) || state.rootLocationIds.has(row.locationId))
    }
    const query = sources.normalizedSearchQuery.value
    if (query !== '' && !sources.isTypeView.value) {
      return rows.filter(row => matchesLocationRow(row, query))
    }
    return rows
  })

  function rowsOfLocation(row: AssetLocationSummaryRow): Asset[] {
    let rows = sources.rootRows.value.get(row.locationId) ?? []
    if (sources.selectedDivision.value) {
      rows = rows.filter(isInSelectedDivision)
    }
    const state = sources.activeSearch.value
    if (state !== null && !state.locationIds.has(row.locationId)) {
      rows = matchedThroughSearch(rows, state)
    }
    return projectPinnedFirst(rows, sources.projectPinnedItemIds.value)
  }

  const assetsByLocation = computed<LocationSummary[]>(() => {
    const catalog = sources.fullListLoaded.value ? sources.packagedVolumeCatalog.value : null
    return visibleLocationRows.value.map((row) => {
      const locationAssets = rowsOfLocation(row)
      return {
        locationId: row.locationId,
        locationType: row.locationType,
        locationName: row.locationName,
        solarSystemName: row.solarSystemName,
        assets: locationAssets,
        totalQuantity: row.itemCount,
        shipCount: row.shipCount,
        divisions: sources.selectedDivision.value ? [] : [...row.divisions].sort(compareDivisions),
        volume: catalog === null ? null : summarizeVolume(locationAssets, getContentsOfItem, catalog),
        contentsLoaded: sources.rootRows.value.has(row.locationId),
        isLoadingContents: sources.loadingLocationIds.value.has(row.locationId),
      }
    }).sort(compareLocations)
  })

  const typeGroups = computed(() => {
    if (!sources.isTypeView.value || !sources.fullListLoaded.value) {
      return []
    }
    return filterTypeGroups(
      groupAssetsByType(typeViewAssets.value, asset => typeNameLabel(asset.typeName, asset.typeId)),
      { solarSystem: sources.selectedSolarSystem.value, location: sources.selectedLocation.value, searchQuery: sources.searchQuery.value },
    )
  })

  const largestLocationQuantity = computed(() =>
    assetsByLocation.value.reduce((largest, location) => Math.max(largest, location.totalQuantity), 0),
  )

  return {
    isInSelectedDivision,
    typeViewAssets,
    assetsByItemId,
    getContentsOfItem,
    assetsByLocation,
    typeGroups,
    largestLocationQuantity,
  }
}
