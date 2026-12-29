import { readStructureSearchResults } from '@/services/structureSearch'

const KEEPSTAR = { id: 1049588174021, name: 'Perimeter - Keepstar', typeId: 35834, solarSystemId: 30000144 }

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status })
}

describe('readStructureSearchResults', () => {
  it('returns the structures of a successful search', async () => {
    const results = await readStructureSearchResults(jsonResponse({ results: [KEEPSTAR], searchFailed: false }))

    expect(results).toEqual([KEEPSTAR])
  })

  it('returns an empty list for a search that matched nothing', async () => {
    const results = await readStructureSearchResults(jsonResponse({ results: [], searchFailed: false }))

    expect(results).toEqual([])
  })

  it('throws when the answer says the ESI search failed, so the field shows the failure and not no result', async () => {
    await expect(readStructureSearchResults(jsonResponse({ results: [], searchFailed: true }))).rejects.toThrow()
  })

  it('throws on an HTTP error status', async () => {
    await expect(readStructureSearchResults(jsonResponse({}, 503))).rejects.toThrow()
  })
})
