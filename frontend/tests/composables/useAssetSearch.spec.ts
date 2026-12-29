import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { matchedThroughSearch, matchesLocationRow, useAssetSearch } from '@/composables/useAssetSearch'
import type { AssetSearchState } from '@/composables/useAssetBrowse'
import { ASSET_SEARCH_DEBOUNCE_MS } from '@/constants/assetsConstants'
import type { Asset } from '@/types'
import { assetRow, JITA_ID, locationRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const CONTAINER_ID = 100
const HIT_ID = 101
const OTHER_ID = 102

function searchState(overrides: Partial<AssetSearchState> = {}): AssetSearchState {
  return {
    query: 'trit',
    truncated: false,
    locationIds: new Set(),
    rootLocationIds: new Set([JITA_ID]),
    hitItemIds: new Set([HIT_ID]),
    pathItemIds: new Set(),
    pathsByLocation: new Map([[JITA_ID, [[CONTAINER_ID]]]]),
    ...overrides,
  }
}

function mountSearch(state: AssetSearchState | null, query = 'trit', isTypeView = false) {
  const searchQuery = ref(query)
  const childRows = ref(new Map<number, Asset[]>([[CONTAINER_ID, [assetRow({ itemId: HIT_ID }), assetRow({ itemId: OTHER_ID })]]]))
  const sources = {
    searchQuery,
    isTypeView: ref(isTypeView),
    serverSearch: ref(state),
    summaryLocations: ref([locationRow()]),
    locationOfItem: ref(new Map([[CONTAINER_ID, JITA_ID]])),
    childRows,
    runSearch: vi.fn().mockResolvedValue(undefined),
    loadLocation: vi.fn().mockResolvedValue(undefined),
    loadContainer: vi.fn().mockResolvedValue(undefined),
    reopenLocation: vi.fn(),
    expandContainers: vi.fn(),
    reportLoadFailure: vi.fn(),
  }
  return { search: mountComposable(() => useAssetSearch(sources)).result, sources, searchQuery }
}

describe('useAssetSearch', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('matches a location row on its name or its solar system without accents or case', () => {
    expect(matchesLocationRow(locationRow({ locationName: 'Perimeter', solarSystemName: 'Jita' }), 'jit')).toBe(true)
    expect(matchesLocationRow(locationRow({ locationName: 'Perimeter', solarSystemName: null }), 'jit')).toBe(false)
  })

  it('keeps the rows that are a hit or on the path to a hit', () => {
    const rows = [assetRow({ itemId: HIT_ID }), assetRow({ itemId: OTHER_ID })]

    expect(matchedThroughSearch(rows, searchState()).map(row => row.itemId)).toEqual([HIT_ID])
  })

  it('has no active search below the minimum query length', () => {
    expect(mountSearch(searchState(), 't').search.activeSearch.value).toBeNull()
  })

  it('flags a truncated server search', () => {
    expect(mountSearch(searchState({ truncated: true })).search.searchIsTruncated.value).toBe(true)
  })

  it('shows only the matching contents of a container that is not a hit itself', () => {
    const { search } = mountSearch(searchState())

    expect(search.visibleContainerContents.value.get(CONTAINER_ID)?.map(row => row.itemId)).toEqual([HIT_ID])
  })

  it('shows the whole content of a container whose location matched', () => {
    const { search } = mountSearch(searchState({ locationIds: new Set([JITA_ID]) }))

    expect(search.visibleContainerContents.value.get(CONTAINER_ID)).toHaveLength(2)
  })

  it('shows every row in the type view', () => {
    const { search } = mountSearch(searchState(), 'trit', true)

    expect(search.visibleContainerContents.value.get(CONTAINER_ID)).toHaveLength(2)
  })

  it('debounces the server search and then reveals the matching containers', async () => {
    const { sources, searchQuery } = mountSearch(searchState(), '')

    searchQuery.value = 'trit'
    await flushPromises()
    expect(sources.runSearch).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(ASSET_SEARCH_DEBOUNCE_MS)

    expect(sources.runSearch).toHaveBeenCalledWith('trit')
    expect(sources.reopenLocation).toHaveBeenCalledWith('Jita IV')
    expect(sources.loadContainer).toHaveBeenCalledWith(CONTAINER_ID)
    expect(sources.expandContainers).toHaveBeenCalledWith(new Set([CONTAINER_ID]))
  })

  it('searches at once when the query is too short to be sent to the server', async () => {
    const { sources, searchQuery } = mountSearch(null, 'trit')

    searchQuery.value = ''
    await flushPromises()

    expect(sources.runSearch).toHaveBeenCalledWith('')
  })

  it('reports a failed server search', async () => {
    const { search, sources } = mountSearch(searchState())
    const failure = new Error('boom')
    sources.runSearch.mockRejectedValueOnce(failure)

    await search.searchOnServer('trit')

    expect(sources.reportLoadFailure).toHaveBeenCalledWith(failure)
  })

  it('cancels a pending search', async () => {
    const { search, sources, searchQuery } = mountSearch(searchState(), '')
    searchQuery.value = 'trit'
    await flushPromises()

    search.stopSearchTimeout()
    await vi.advanceTimersByTimeAsync(ASSET_SEARCH_DEBOUNCE_MS)

    expect(sources.runSearch).not.toHaveBeenCalled()
  })
})
