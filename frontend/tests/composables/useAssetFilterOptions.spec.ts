import { ref } from 'vue'
import { useAssetFilterOptions } from '@/composables/useAssetFilterOptions'
import type { AssetSummary } from '@/types'
import { AMARR_ID, locationRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const summary: AssetSummary = {
  itemCount: 30,
  typeCount: 3,
  systemCount: 2,
  locationCount: 3,
  lastSyncedAt: null,
  locations: [
    locationRow({ divisions: [{ name: 'Hangar 2', count: 4 }, { name: 'Hangar 1', count: 1 }] }),
    locationRow({ locationId: AMARR_ID, locationName: 'Structure #1022', solarSystemName: 'Amarr', divisions: [{ name: 'Hangar 1', count: 2 }] }),
    locationRow({ locationId: 1, locationName: 'Location #5', solarSystemName: null }),
  ],
}

function mountOptions(selectedSystem = '') {
  const selectedSolarSystem = ref(selectedSystem)
  return mountComposable(() => useAssetFilterOptions(ref(summary), selectedSolarSystem)).result
}

describe('useAssetFilterOptions', () => {
  it('lists the solar systems that hold assets in alphabetical order', () => {
    expect(mountOptions().solarSystems.value).toEqual(['Amarr', 'Jita'])
  })

  it('sums the item count of a division over every location', () => {
    expect(mountOptions().divisions.value).toEqual([
      { name: 'Hangar 1', rowCount: 3 },
      { name: 'Hangar 2', rowCount: 4 },
    ])
  })

  it('labels unresolved locations with their solar system when it is known', () => {
    expect(mountOptions().locations.value.map(location => location.label)).toEqual([
      'Jita IV',
      'Unknown location',
      'Unknown structure (Amarr)',
    ])
  })

  it('narrows the locations to the selected solar system', () => {
    expect(mountOptions('Amarr').locations.value.map(location => location.name)).toEqual(['Structure #1022'])
  })
})
