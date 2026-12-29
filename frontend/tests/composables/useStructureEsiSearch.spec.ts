import { flushPromises } from '@vue/test-utils'
import type { StructureSearchResult } from '@/stores/industry'
import { useStructureEsiSearch } from '@/composables/useStructureEsiSearch'
import { apiRequest } from '@/services/api'
import { mountComposable } from './mountComposable'

vi.mock('@/services/api', async importOriginal => ({
  ...(await importOriginal<typeof import('@/services/api')>()),
  apiRequest: vi.fn(),
}))

const SEARCH_DEBOUNCE_MS = 500

const KADOR_FORTRESS: StructureSearchResult = {
  locationId: 1035000000001,
  locationName: 'Kador Fortress',
  solarSystemId: 30000144,
  solarSystemName: 'Perimeter',
  structureType: 'sotiyo',
  typeId: 35827,
  isCorporationOwned: true,
}

function mountSearch() {
  const selected: StructureSearchResult[] = []
  const { result } = mountComposable(() => useStructureEsiSearch(picked => selected.push(picked)))
  return { search: result, selected }
}

describe('useStructureEsiSearch', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    vi.mocked(apiRequest).mockReset()
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('does not search a query shorter than three characters', async () => {
    const { search } = mountSearch()
    search.esiSearchQuery.value = 'Ka'

    search.onEsiSearchInput()
    await vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS)

    expect({ calls: vi.mocked(apiRequest).mock.calls.length, results: search.esiSearchResults.value, open: search.showEsiSearchDropdown.value })
      .toEqual({ calls: 0, results: [], open: false })
  })

  it('searches once after the debounce and opens the results', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ structures: [KADOR_FORTRESS], incomplete: true })
    const { search } = mountSearch()
    search.esiSearchQuery.value = 'Kad'

    search.onEsiSearchInput()
    search.onEsiSearchInput()
    const beforeDebounce = vi.mocked(apiRequest).mock.calls.length
    await vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS)
    await flushPromises()

    expect({
      beforeDebounce,
      calls: vi.mocked(apiRequest).mock.calls,
      results: search.esiSearchResults.value,
      open: search.showEsiSearchDropdown.value,
      incomplete: search.esiSearchIncomplete.value,
      searching: search.isSearchingEsi.value,
    }).toEqual({
      beforeDebounce: 0,
      calls: [['/industry/search-structure?q=Kad']],
      results: [KADOR_FORTRESS],
      open: true,
      incomplete: true,
      searching: false,
    })
  })

  it('shows the error of a failed search and keeps the dropdown closed', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined)
    vi.mocked(apiRequest).mockRejectedValue(new Error('ESI down'))
    const { search } = mountSearch()
    search.esiSearchQuery.value = 'Kad'

    search.onEsiSearchInput()
    await vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS)
    await flushPromises()

    expect({ error: search.esiSearchError.value, open: search.showEsiSearchDropdown.value }).toEqual({ error: 'ESI down', open: false })
  })

  it('hands the chosen result over and clears the search', () => {
    const { search, selected } = mountSearch()
    search.esiSearchQuery.value = 'Kad'
    search.esiSearchResults.value = [KADOR_FORTRESS]
    search.showEsiSearchDropdown.value = true

    search.selectEsiSearchResult(KADOR_FORTRESS)

    expect({ selected, query: search.esiSearchQuery.value, results: search.esiSearchResults.value, open: search.showEsiSearchDropdown.value })
      .toEqual({ selected: [KADOR_FORTRESS], query: '', results: [], open: false })
  })
})
