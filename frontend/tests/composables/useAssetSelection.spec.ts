import { ref } from 'vue'
import { useAssetSelection } from '@/composables/useAssetSelection'
import type { LocationSummary } from '@/composables/useAssetGrouping'
import type { TypeGroup } from '@/utils/assetsByType'
import type { PackagedVolumeCatalog } from '@/utils/assetVolume'
import type { Asset } from '@/types'
import { assetRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const TRITANIUM_ID = 34
const PYERITE_ID = 35
const CATALOG: PackagedVolumeCatalog = { volumes: new Map([[TRITANIUM_ID, 0.01], [PYERITE_ID, 0.01]]), excludedTypeIds: new Set() }

function locationSummary(name: string, assets: Asset[]): LocationSummary {
  return {
    locationId: 1, locationType: 'station', locationName: name, solarSystemName: 'Jita', assets,
    totalQuantity: assets.length, shipCount: 0, divisions: [], volume: null, contentsLoaded: true, isLoadingContents: false,
  }
}

function typeGroup(typeId: number, typeName: string, totalQuantity: number): TypeGroup {
  return { typeId, typeName, categoryId: 4, totalQuantity, locations: [{ locationName: 'Jita IV', solarSystemName: 'Jita', quantity: totalQuantity }] }
}

function mountSelection(options: { fullListLoaded?: boolean; catalog?: PackagedVolumeCatalog | null } = {}) {
  const tritanium = assetRow({ itemId: 1, typeId: TRITANIUM_ID, quantity: 100 })
  const unnamed = assetRow({ itemId: 2, typeId: PYERITE_ID, typeName: null, quantity: 50 })
  return mountComposable(() => useAssetSelection({
    assetsByLocation: ref([locationSummary('Jita IV', [tritanium]), locationSummary('Amarr VIII', [unnamed])]),
    typeGroups: ref([typeGroup(TRITANIUM_ID, 'Tritanium', 100), typeGroup(PYERITE_ID, 'Pyerite', 50)]),
    typeViewAssets: ref([tritanium, unnamed]),
    visibleContainerContents: ref(new Map<number, Asset[]>()),
    fullListLoaded: ref(options.fullListLoaded ?? true),
    packagedVolumeCatalog: ref(options.catalog ?? null),
    getContentsOfItem: () => [],
  })).result
}

describe('useAssetSelection', () => {
  it('selects a location and unselects it on the second toggle', () => {
    const selection = mountSelection()

    selection.toggleLocationSelection('Jita IV')
    expect(selection.selectedLocations.value.map(location => location.locationName)).toEqual(['Jita IV'])

    selection.toggleLocationSelection('Jita IV')
    expect(selection.selectedLocations.value).toEqual([])
  })

  it('clears the location selection', () => {
    const selection = mountSelection()
    selection.toggleLocationSelection('Jita IV')

    selection.clearLocationSelection()

    expect(selection.selectedLocationNames.value.size).toBe(0)
  })

  it('summarizes the selected locations only once the whole list is loaded', () => {
    const waiting = mountSelection({ fullListLoaded: false })
    waiting.toggleLocationSelection('Jita IV')
    const loaded = mountSelection()
    loaded.toggleLocationSelection('Jita IV')

    expect(waiting.selectionSummary.value).toBeNull()
    expect(loaded.selectionSummary.value?.itemCount).toBe(100)
  })

  it('computes the volume of the selected locations when the catalog is known', () => {
    const selection = mountSelection({ catalog: CATALOG })
    selection.toggleLocationSelection('Jita IV')

    expect(selection.selectionVolume.value?.cubicMeters).toBe(1)
  })

  it('has no location volume without a catalog', () => {
    const selection = mountSelection()
    selection.toggleLocationSelection('Jita IV')

    expect(selection.selectionVolume.value).toBeNull()
  })

  it('selects a type and unselects it on the second toggle', () => {
    const selection = mountSelection()

    selection.toggleTypeSelection(TRITANIUM_ID)
    expect(selection.selectedTypeGroups.value.map(group => group.typeName)).toEqual(['Tritanium'])

    selection.toggleTypeSelection(TRITANIUM_ID)
    expect(selection.selectedTypeGroups.value).toEqual([])
  })

  it('counts the selected types without a name as unknown', () => {
    const selection = mountSelection()
    selection.toggleTypeSelection(TRITANIUM_ID)
    selection.toggleTypeSelection(PYERITE_ID)

    expect(selection.typeSelectionSummary.value.unknownTypeCount).toBe(1)
    expect(selection.typeSelectionSummary.value.itemCount).toBe(150)
  })

  it('reports the volume and the locations of the selected types', () => {
    const selection = mountSelection({ catalog: CATALOG })
    selection.toggleTypeSelection(TRITANIUM_ID)

    expect(selection.typeSelectionVolume.value?.cubicMeters).toBe(1)
    expect(selection.typeSelectionLocationNames.value).toEqual(['Jita IV'])
  })

  it('clears the type selection', () => {
    const selection = mountSelection()
    selection.toggleTypeSelection(TRITANIUM_ID)

    selection.clearTypeSelection()

    expect(selection.selectedTypeIds.value.size).toBe(0)
  })
})
