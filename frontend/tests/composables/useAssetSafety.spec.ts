import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useAssetSafety } from '@/composables/useAssetSafety'
import type { PackagedVolumeCatalog } from '@/utils/assetVolume'
import type { Asset } from '@/types'
import { assetRow, locationRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const SAFETY_ID = 777
const SAFETY_NAME = 'Asset Safety (Jita)'
const CATALOG: PackagedVolumeCatalog = { volumes: new Map([[34, 2]]), excludedTypeIds: new Set() }

function mountSafety(options: { catalog?: PackagedVolumeCatalog | null; fullListLoaded?: boolean; selectedDivision?: string } = {}) {
  const selectedSolarSystem = ref('')
  const selectedLocation = ref('')
  const sources = {
    summaryLocations: ref([
      locationRow({ locationId: SAFETY_ID, locationName: SAFETY_NAME, solarSystemName: null, itemCount: 4, shipCount: 1 }),
      locationRow(),
    ]),
    rootRows: ref(new Map<number, Asset[]>([[SAFETY_ID, [
      assetRow({ itemId: 1, quantity: 3, divisionName: 'Hangar 1' }),
      assetRow({ itemId: 2, quantity: 5, divisionName: 'Hangar 2' }),
    ]]])),
    childRows: ref(new Map<number, Asset[]>()),
    fullListLoaded: ref(options.fullListLoaded ?? true),
    packagedVolumeCatalog: ref(options.catalog ?? null),
    selectedDivision: ref(options.selectedDivision ?? ''),
    selectedSolarSystem,
    selectedLocation,
    isInSelectedDivision: (asset: Asset) => asset.divisionName === options.selectedDivision,
    reopenLocation: vi.fn(),
    loadExpandedLocations: vi.fn().mockResolvedValue(undefined),
  }
  return { safety: mountComposable(() => useAssetSafety(sources)).result, sources }
}

describe('useAssetSafety', () => {
  it('lists the asset safety locations of the summary', () => {
    expect(mountSafety().safety.assetSafetyLocations.value).toEqual([
      { locationName: SAFETY_NAME, solarSystemName: 'Jita', itemCount: 4, shipCount: 1 },
    ])
  })

  it('needs the volumes only when there is an asset safety location and a catalog', () => {
    expect(mountSafety().safety.assetSafetyNeedsVolume.value).toBe(false)
    expect(mountSafety({ catalog: CATALOG }).safety.assetSafetyNeedsVolume.value).toBe(true)
  })

  it('has no volumes until the whole list is loaded', () => {
    expect(mountSafety({ catalog: CATALOG, fullListLoaded: false }).safety.assetSafetyVolumes.value).toBeNull()
  })

  it('sums the volume of the asset safety rows', () => {
    const volumes = mountSafety({ catalog: CATALOG }).safety.assetSafetyVolumes.value

    expect(volumes?.get(SAFETY_NAME)?.cubicMeters).toBe(16)
  })

  it('counts only the rows of the selected division', () => {
    const volumes = mountSafety({ catalog: CATALOG, selectedDivision: 'Hangar 2' }).safety.assetSafetyVolumes.value

    expect(volumes?.get(SAFETY_NAME)?.cubicMeters).toBe(10)
  })

  it('filters on the system and the location, reopens it and loads the expanded locations', async () => {
    const { safety, sources } = mountSafety()

    await safety.showAssetSafetyContent(SAFETY_NAME)

    expect(sources.selectedSolarSystem.value).toBe('Jita')
    expect(sources.selectedLocation.value).toBe(SAFETY_NAME)
    expect(sources.reopenLocation).toHaveBeenCalledWith(SAFETY_NAME)
    expect(sources.loadExpandedLocations).toHaveBeenCalledTimes(1)
  })

  it('ignores an unknown asset safety location', async () => {
    const { safety, sources } = mountSafety()

    await safety.showAssetSafetyContent('Asset Safety (Nowhere)')
    await flushPromises()

    expect(sources.loadExpandedLocations).not.toHaveBeenCalled()
  })
})
