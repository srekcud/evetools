import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { STATS_BATCH_SIZE, useIntelMapStore } from '@/stores/intelMap'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

beforeEach(() => {
  setActivePinia(createPinia())
  mockedApiRequest.mockReset()
})

describe('intel map store route stats', () => {
  it('loads the last-hour figures of the route systems without touching the map stats', async () => {
    mockedApiRequest.mockResolvedValue({ systems: [{ solarSystemId: 40002, shipKills: 3, podKills: 0, npcKills: 0, jumps: 41 }] })
    const store = useIntelMapStore()

    await store.loadRouteStats([40001, 40002, 40003])

    expect(mockedApiRequest).toHaveBeenCalledWith('/intel/system-stats?ids=40001,40002,40003')
    expect(store.routeStats).toEqual([{ solarSystemId: 40002, shipKills: 3, podKills: 0, npcKills: 0, jumps: 41 }])
    expect(store.stats).toEqual([])
    expect(store.errors.routeStats).toBeNull()
  })

  it('splits a long route into batches of the endpoint limit', async () => {
    mockedApiRequest.mockResolvedValue({ systems: [] })
    const store = useIntelMapStore()

    await store.loadRouteStats(Array.from({ length: STATS_BATCH_SIZE + 1 }, (_, index) => 40000 + index))

    expect(mockedApiRequest).toHaveBeenCalledTimes(2)
  })

  it('keeps the error and no figure when the ESI stats fail, so the route shows unknown and not zero', async () => {
    mockedApiRequest.mockRejectedValue(new Error('The EVE API could not provide the system statistics'))
    const store = useIntelMapStore()

    await store.loadRouteStats([40001, 40002])

    expect(store.errors.routeStats).toBe('The EVE API could not provide the system statistics')
    expect(store.routeStats).toEqual([])
  })

  it('clears the route figures when the route is cleared', async () => {
    mockedApiRequest.mockResolvedValue({ systems: [{ solarSystemId: 40002, shipKills: 3, podKills: 0, npcKills: 0, jumps: 41 }] })
    const store = useIntelMapStore()
    await store.loadRouteStats([40002])

    store.clearRoute()

    expect(store.routeStats).toEqual([])
  })
})
