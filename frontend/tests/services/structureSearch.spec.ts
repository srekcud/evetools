import { createPinia, setActivePinia } from 'pinia'
import { searchStructureResults } from '@/services/structureSearch'

const KEEPSTAR = { id: 1049588174021, name: 'Perimeter - Keepstar', typeId: 35834, solarSystemId: 30000144 }

function stubSearchAnswer(body: unknown, status = 200) {
  const fetchSpy = vi.fn().mockResolvedValue(new Response(JSON.stringify(body), { status }))
  vi.stubGlobal('fetch', fetchSpy)
  return fetchSpy
}

describe('searchStructureResults', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('returns the structures of a successful search', async () => {
    const fetchSpy = stubSearchAnswer({ results: [KEEPSTAR], searchFailed: false })

    const results = await searchStructureResults('Perimeter Keep')

    expect(results).toEqual([KEEPSTAR])
    expect(fetchSpy.mock.calls[0]?.[0]).toBe('/api/shopping-list/search-structures?q=Perimeter%20Keep')
  })

  it('returns an empty list for a search that matched nothing', async () => {
    stubSearchAnswer({ results: [], searchFailed: false })

    await expect(searchStructureResults('nowhere')).resolves.toEqual([])
  })

  it('throws when the answer says the ESI search failed, so the field shows the failure and not no result', async () => {
    stubSearchAnswer({ results: [], searchFailed: true })

    await expect(searchStructureResults('Perimeter')).rejects.toThrow()
  })

  it('throws on an HTTP error status', async () => {
    stubSearchAnswer({}, 503)

    await expect(searchStructureResults('Perimeter')).rejects.toThrow()
  })
})
