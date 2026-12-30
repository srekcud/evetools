import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { blueprintsEndpoint } from '@/services/keptEndpoints'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import type { BlueprintLibraryEntry } from '@/stores/industry/types'
import { BLUEPRINT_PAGE_SIZE, servedLibraryOf } from '../blueprintLibraryFixture'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function ownedBlueprint(index: number): BlueprintLibraryEntry {
  return {
    typeId: 1_000 + index, name: `Blueprint ${index}`, kind: 'bpo', me: 10, te: 20, runs: null,
    scope: 'personal', ownerName: 'Pilot', locationId: 60_003_760, divisionNumber: null, divisionName: null, count: 1,
    usedByRunningJob: index % 2 === 0, productTypeId: 5_000 + index, productName: `Product ${index}`,
  }
}

function serve(entries: BlueprintLibraryEntry[]) {
  const library = servedLibraryOf('known', entries)
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => Promise.resolve(library.answer(endpoint)))
}

function readEndpoints(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint as string)
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('blueprintsEndpoint', () => {
  it('is the bare endpoint without any filter and writes each filter as a query parameter otherwise', () => {
    expect(blueprintsEndpoint()).toBe('/industry/blueprints')
    expect(blueprintsEndpoint({ page: 1, scope: null, kinds: [], search: '' })).toBe('/industry/blueprints')
    expect(blueprintsEndpoint({
      page: 3, scope: 'corporation', kinds: ['bpo', 'bpr'], search: 'a b&c', productTypeIds: [7, 8], usedByRunningJob: true,
    })).toBe('/industry/blueprints?page=3&scope=corporation&kind[]=bpo&kind[]=bpr&q=a%20b%26c&productTypeId[]=7&productTypeId[]=8&usedByRunningJob=1')
  })
})

describe('blueprints store reads across pages', () => {
  it('reads every page of the blueprints held by a running job', async () => {
    serve(Array.from({ length: BLUEPRINT_PAGE_SIZE * 2 + 40 }, (_, index) => ({ ...ownedBlueprint(index), usedByRunningJob: true })))
    const store = useBlueprintsStore()

    await store.fetchInUse()

    expect(readEndpoints()).toEqual([
      '/industry/blueprints?usedByRunningJob=1',
      '/industry/blueprints?page=2&usedByRunningJob=1',
      '/industry/blueprints?page=3&usedByRunningJob=1',
    ])
    expect(store.inUse?.blueprints).toHaveLength(BLUEPRINT_PAGE_SIZE * 2 + 40)
  })

  it('keeps the error and no blueprint when a page of the running job read fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Server exploded'))
    const store = useBlueprintsStore()

    await store.fetchInUse()

    expect(store.inUse).toBeNull()
    expect(store.error).toBe('Server exploded')
    expect(store.loading).toBe(false)
  })

  it('reads the owned blueprints of the requested products in chunks of one hundred product ids', async () => {
    serve(Array.from({ length: 250 }, (_, index) => ownedBlueprint(index)))
    const store = useBlueprintsStore()

    const owned = await store.fetchOwnedFor(Array.from({ length: 250 }, (_, index) => 5_000 + index))

    expect(readEndpoints()).toHaveLength(3)
    expect(readEndpoints()[0]).toContain('productTypeId[]=5000&productTypeId[]=5001')
    expect(owned).toHaveLength(250)
  })

  it('reads nothing when no product is requested', async () => {
    const store = useBlueprintsStore()

    expect(await store.fetchOwnedFor([])).toEqual([])
    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('lets a failed owned read reach the caller', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('ESI down'))

    await expect(useBlueprintsStore().fetchOwnedFor([5_000])).rejects.toThrow('ESI down')
  })
})
