import { ref } from 'vue'
import { useAssetGrouping } from '@/composables/useAssetGrouping'
import type { AssetSearchState } from '@/composables/useAssetBrowse'
import type { AssetLocationSort } from '@/utils/assetFilterQuery'
import type { PackagedVolumeCatalog } from '@/utils/assetVolume'
import type { Asset } from '@/types'
import { AMARR_ID, assetRow, JITA_ID, locationRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const CONTAINER_ID = 100
const FUEL_BLOCK_ID = 101
const ORE_ID = 102

interface GroupingOptions {
  selectedDivision?: string
  selectedSolarSystem?: string
  selectedLocation?: string
  locationSort?: AssetLocationSort
  isTypeView?: boolean
  fullListLoaded?: boolean
  activeSearch?: AssetSearchState | null
  catalog?: PackagedVolumeCatalog | null
  projectPinnedItemIds?: Set<number>
  searchQuery?: string
}

function mountGrouping(options: GroupingOptions = {}) {
  const jitaRows = [
    assetRow({ itemId: CONTAINER_ID, typeId: 3296, typeName: 'Station Container', quantity: 1, divisionName: 'Hangar 1' }),
    assetRow({ itemId: ORE_ID, typeId: 35, typeName: 'Pyerite', quantity: 20, divisionName: 'Hangar 2' }),
  ]
  const childRows = new Map<number, Asset[]>([[CONTAINER_ID, [assetRow({ itemId: FUEL_BLOCK_ID, typeId: 4246, typeName: 'Fuel Block', quantity: 7, locationId: CONTAINER_ID, locationType: 'item' })]]])
  const rootRows = new Map<number, Asset[]>([[JITA_ID, jitaRows]])
  const grouping = mountComposable(() => useAssetGrouping({
    rootRows: ref(rootRows),
    childRows: ref(childRows),
    summaryLocations: ref([
      locationRow({ itemCount: 3, divisions: [{ name: 'Hangar 1', count: 1 }, { name: 'Hangar 2', count: 2 }] }),
      locationRow({ locationId: AMARR_ID, locationName: 'Amarr VIII', solarSystemName: 'Amarr', itemCount: 1 }),
    ]),
    loadingLocationIds: ref(new Set([AMARR_ID])),
    fullListLoaded: ref(options.fullListLoaded ?? true),
    packagedVolumeCatalog: ref(options.catalog ?? null),
    projectPinnedItemIds: ref(options.projectPinnedItemIds ?? new Set<number>()),
    activeSearch: ref(options.activeSearch ?? null),
    normalizedSearchQuery: ref(''),
    visibleContainerContents: ref(childRows),
    searchQuery: ref(options.searchQuery ?? ''),
    isTypeView: ref(options.isTypeView ?? false),
    selectedDivision: ref(options.selectedDivision ?? ''),
    selectedSolarSystem: ref(options.selectedSolarSystem ?? ''),
    selectedLocation: ref(options.selectedLocation ?? ''),
    locationSort: ref(options.locationSort ?? 'items'),
  })).result
  return grouping
}

describe('useAssetGrouping', () => {
  it('sorts the locations by item count by default', () => {
    expect(mountGrouping().assetsByLocation.value.map(location => location.locationName)).toEqual(['Jita IV', 'Amarr VIII'])
  })

  it('sorts the locations by name on request', () => {
    expect(mountGrouping({ locationSort: 'name' }).assetsByLocation.value.map(location => location.locationName)).toEqual(['Amarr VIII', 'Jita IV'])
  })

  it('sorts the locations by volume once the catalog is known', () => {
    const catalog: PackagedVolumeCatalog = { volumes: new Map([[3296, 1], [35, 1], [4246, 1]]), excludedTypeIds: new Set() }

    const locations = mountGrouping({ locationSort: 'volume', catalog }).assetsByLocation.value

    expect(locations.map(location => location.locationName)).toEqual(['Jita IV', 'Amarr VIII'])
    expect(locations[0].volume?.cubicMeters).toBe(28)
  })

  it('flags the contents of a location as loaded or loading', () => {
    const [jita, amarr] = mountGrouping().assetsByLocation.value

    expect([amarr.contentsLoaded, amarr.isLoadingContents, jita.contentsLoaded, jita.isLoadingContents]).toEqual([false, true, true, false])
  })

  it('narrows the locations to the selected solar system and location', () => {
    const grouping = mountGrouping({ selectedSolarSystem: 'Jita', selectedLocation: 'Jita IV' })

    expect(grouping.assetsByLocation.value.map(location => location.locationName)).toEqual(['Jita IV'])
  })

  it('keeps only the rows of the selected division and drops the division counts', () => {
    const jita = mountGrouping({ selectedDivision: 'Hangar 2' }).assetsByLocation.value.find(location => location.locationName === 'Jita IV')

    expect(jita?.assets.map(row => row.itemId)).toEqual([ORE_ID])
    expect(jita?.divisions).toEqual([])
  })

  it('orders the division counts of a location by size', () => {
    const jita = mountGrouping().assetsByLocation.value.find(location => location.locationName === 'Jita IV')

    expect(jita?.divisions.map(division => division.name)).toEqual(['Hangar 2', 'Hangar 1'])
  })

  it('keeps the contents of a container of the selected division in the type view pool', () => {
    const grouping = mountGrouping({ selectedDivision: 'Hangar 1' })

    expect(grouping.typeViewAssets.value.map(row => row.itemId)).toEqual([CONTAINER_ID, FUEL_BLOCK_ID])
  })

  it('shows only the rows reached by the search in a location that did not match itself', () => {
    const activeSearch: AssetSearchState = {
      query: 'pyer', truncated: false, locationIds: new Set(), rootLocationIds: new Set([JITA_ID]),
      hitItemIds: new Set([ORE_ID]), pathItemIds: new Set(), pathsByLocation: new Map(),
    }

    const locations = mountGrouping({ activeSearch }).assetsByLocation.value

    expect(locations.map(location => location.locationName)).toEqual(['Jita IV'])
    expect(locations[0].assets.map(row => row.itemId)).toEqual([ORE_ID])
  })

  it('groups the pool by type only in the type view once the whole list is loaded', () => {
    expect(mountGrouping({ isTypeView: true, fullListLoaded: false }).typeGroups.value).toEqual([])
    expect(mountGrouping({ isTypeView: true }).typeGroups.value.map(group => group.typeName).sort()).toEqual(['Fuel Block', 'Pyerite', 'Station Container'])
  })

  it('reports the largest item count and indexes the pool by item id', () => {
    const grouping = mountGrouping()

    expect(grouping.largestLocationQuantity.value).toBe(3)
    expect(grouping.assetsByItemId.value.get(FUEL_BLOCK_ID)?.typeName).toBe('Fuel Block')
    expect(grouping.getContentsOfItem(CONTAINER_ID).map(row => row.itemId)).toEqual([FUEL_BLOCK_ID])
    expect(grouping.getContentsOfItem(ORE_ID)).toEqual([])
  })
})
