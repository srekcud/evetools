import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useAssetExpansion } from '@/composables/useAssetExpansion'
import { AUTO_EXPAND_MAX_LOCATIONS, COLLAPSE_LOCATIONS_ROW_THRESHOLD } from '@/constants/assetsConstants'
import type { AssetSummary } from '@/types'
import { AMARR_ID, JITA_ID, locationRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const CONTAINER_ID = 1050000000201

function mountExpansion(summary: AssetSummary | null = null) {
  const locations = [locationRow(), locationRow({ locationId: AMARR_ID, locationName: 'Amarr VIII' })]
  const loadLocation = vi.fn().mockResolvedValue(undefined)
  const loadContainer = vi.fn().mockResolvedValue(undefined)
  const reportLoadFailure = vi.fn()
  const expansion = mountComposable(() => useAssetExpansion({
    fullSummary: ref(summary),
    summaryLocations: ref(locations),
    loadLocation,
    loadContainer,
    reportLoadFailure,
  })).result
  return { expansion, loadLocation, loadContainer, reportLoadFailure }
}

describe('useAssetExpansion', () => {
  it('expands a container and loads its contents on the first toggle', () => {
    const { expansion, loadContainer } = mountExpansion()

    expansion.toggleContainer(CONTAINER_ID)

    expect(expansion.expandedContainers.value.has(CONTAINER_ID)).toBe(true)
    expect(loadContainer).toHaveBeenCalledWith(CONTAINER_ID)
  })

  it('collapses an expanded container without reloading it', () => {
    const { expansion, loadContainer } = mountExpansion()
    expansion.toggleContainer(CONTAINER_ID)

    expansion.toggleContainer(CONTAINER_ID)

    expect(expansion.expandedContainers.value.has(CONTAINER_ID)).toBe(false)
    expect(loadContainer).toHaveBeenCalledTimes(1)
  })

  it('reports a failed container load', async () => {
    const { expansion, loadContainer, reportLoadFailure } = mountExpansion()
    const failure = new Error('boom')
    loadContainer.mockRejectedValueOnce(failure)

    expansion.toggleContainer(CONTAINER_ID)
    await flushPromises()

    expect(reportLoadFailure).toHaveBeenCalledWith(failure)
  })

  it('loads a location when it is reopened and not when it is collapsed', async () => {
    const { expansion, loadLocation } = mountExpansion()

    expansion.toggleLocation('Jita IV')
    expect(expansion.collapsedLocations.value.has('Jita IV')).toBe(true)
    expect(loadLocation).not.toHaveBeenCalled()

    expansion.toggleLocation('Jita IV')
    await flushPromises()

    expect(loadLocation.mock.calls).toEqual([[JITA_ID], [AMARR_ID]])
  })

  it('loads only the locations that are not collapsed', async () => {
    const { expansion, loadLocation } = mountExpansion()
    expansion.toggleLocation('Amarr VIII')

    await expansion.loadExpandedLocations()

    expect(loadLocation.mock.calls).toEqual([[JITA_ID]])
  })

  it('merges extra containers into the expanded ones', () => {
    const { expansion } = mountExpansion()
    expansion.toggleContainer(CONTAINER_ID)

    expansion.expandContainers([CONTAINER_ID + 1])

    expect([...expansion.expandedContainers.value]).toEqual([CONTAINER_ID, CONTAINER_ID + 1])
  })

  it('reopens a collapsed location', () => {
    const { expansion } = mountExpansion()
    expansion.toggleLocation('Jita IV')

    expansion.reopenLocation('Jita IV')

    expect(expansion.collapsedLocations.value.size).toBe(0)
  })

  it('keeps every location open for a small inventory', () => {
    const { expansion } = mountExpansion({
      itemCount: COLLAPSE_LOCATIONS_ROW_THRESHOLD, typeCount: 1, systemCount: 1, locationCount: 1, lastSyncedAt: null, locations: [locationRow()],
    })

    expansion.applyDefaultOpenState()

    expect(expansion.collapsedLocations.value.size).toBe(0)
  })

  it('collapses the locations of a large inventory except those already shown', () => {
    const rows = Array.from({ length: AUTO_EXPAND_MAX_LOCATIONS + 1 }, (_, index) => locationRow({ locationId: index, locationName: `Station ${index}` }))
    const { expansion } = mountExpansion({
      itemCount: COLLAPSE_LOCATIONS_ROW_THRESHOLD + 1, typeCount: 1, systemCount: 1, locationCount: rows.length, lastSyncedAt: null, locations: rows,
    })

    expansion.applyDefaultOpenState(new Set(['Station 0']))

    expect(expansion.collapsedLocations.value.size).toBe(AUTO_EXPAND_MAX_LOCATIONS)
    expect(expansion.collapsedLocations.value.has('Station 0')).toBe(false)
  })

  it('forgets every expanded container and collapsed location on reset', () => {
    const { expansion } = mountExpansion()
    expansion.toggleContainer(CONTAINER_ID)
    expansion.toggleLocation('Jita IV')

    expansion.resetExpansion()

    expect([expansion.expandedContainers.value.size, expansion.collapsedLocations.value.size]).toEqual([0, 0])
  })
})
