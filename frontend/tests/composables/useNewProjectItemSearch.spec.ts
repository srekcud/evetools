import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useNewProjectItemSearch } from '@/composables/useNewProjectItemSearch'
import type { ProjectItem } from '@/components/group-industry/new-project/newProjectItem'
import { apiRequest } from '@/services/api'
import { libraryOf } from '../blueprintLibraryFixture'
import type { BlueprintLibraryEntry } from '@/stores/industry/types'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const FEROX = { typeId: 16227, typeName: 'Ferox', isT2: false }
const OWNED_FEROX_BLUEPRINT = {
  typeId: 16228,
  name: 'Ferox Blueprint',
  kind: 'bpo',
  me: 8,
  te: 16,
  runs: null,
  scope: 'personal',
  ownerName: 'Pilot',
  locationId: 1,
  divisionNumber: null,
  divisionName: null,
  count: 1,
  usedByRunningJob: false,
  productTypeId: FEROX.typeId,
  productName: 'Ferox',
}

function mockEndpoints(blueprints: unknown[]) {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint.startsWith('/industry/search')) return { results: [FEROX] }
    if (endpoint.startsWith('/industry/blueprints?')) return libraryOf(blueprints as BlueprintLibraryEntry[])
    throw new Error(`unexpected ${endpoint}`)
  })
}

function mountSearch() {
  const items = ref<ProjectItem[]>([])
  const { result } = mountComposable(() => useNewProjectItemSearch(items))
  return { items, search: result }
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.useFakeTimers()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('useNewProjectItemSearch', () => {
  it('searches the catalog once the debounce delay has elapsed and opens the dropdown', async () => {
    mockEndpoints([])
    const { search } = mountSearch()

    search.searchQuery.value = 'Fer'
    search.onSearchInput()
    expect(apiRequest).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(300)

    expect(apiRequest).toHaveBeenCalledWith('/industry/search?q=Fer')
    expect(search.showDropdown.value).toBe(true)
  })

  it('does not search a query shorter than two characters', async () => {
    mockEndpoints([])
    const { search } = mountSearch()

    search.searchQuery.value = 'F'
    search.onSearchInput()
    await vi.advanceTimersByTimeAsync(300)

    expect(apiRequest).not.toHaveBeenCalled()
    expect(search.showDropdown.value).toBe(false)
  })

  it('pre-fills the levels from the owned blueprint and adds the line with its source', async () => {
    mockEndpoints([OWNED_FEROX_BLUEPRINT])
    const { items, search } = mountSearch()

    search.selectSearchResult(FEROX)
    await flushPromises()
    search.addSelectedItem()

    expect(apiRequest).toHaveBeenCalledWith(`/industry/blueprints?productTypeId[]=${FEROX.typeId}`)
    expect(items.value).toEqual([
      { typeId: FEROX.typeId, typeName: 'Ferox', meLevel: 8, teLevel: 16, runs: 100, blueprintSource: 'owned' },
    ])
    expect(search.selectedItem.value).toBeNull()
    expect(search.searchQuery.value).toBe('')
  })

  it('assumes the default levels when no blueprint is owned', async () => {
    mockEndpoints([])
    const { items, search } = mountSearch()

    search.selectSearchResult(FEROX)
    await flushPromises()
    search.addSelectedItem()

    expect(items.value).toEqual([
      { typeId: FEROX.typeId, typeName: 'Ferox', meLevel: 2, teLevel: 4, runs: 100, blueprintSource: 'assumed' },
    ])
  })

  it('keeps the levels typed by the user instead of the owned blueprint ones', async () => {
    mockEndpoints([OWNED_FEROX_BLUEPRINT])
    const { items, search } = mountSearch()

    search.selectSearchResult(FEROX)
    search.itemMe.value = 5
    search.onItemLevelInput()
    await flushPromises()
    search.addSelectedItem()

    expect(items.value[0]).toMatchObject({ meLevel: 5, blueprintSource: undefined })
  })

  it('resets the entry fields', () => {
    mockEndpoints([])
    const { search } = mountSearch()
    search.itemMe.value = 9
    search.itemRuns.value = 3

    search.reset()

    expect([search.itemMe.value, search.itemTe.value, search.itemRuns.value]).toEqual([2, 4, 100])
  })
})
