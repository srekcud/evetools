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

function dangerSystem(solarSystemId: number, state: 'ready' | 'pending' | 'unknown') {
  return { solarSystemId, state, hints: state === 'ready' ? [] : null, killCount: state === 'ready' ? 0 : null, lastKillAt: null, readAt: null }
}

describe('intel map store route danger', () => {
  it('asks again for the pending systems until every system is settled', async () => {
    mockedApiRequest
      .mockResolvedValueOnce({ retryAfterSeconds: null, systems: [dangerSystem(40002, 'ready'), dangerSystem(40003, 'pending')] })
      .mockResolvedValueOnce({ retryAfterSeconds: null, systems: [dangerSystem(40003, 'ready')] })
    const store = useIntelMapStore()

    await store.loadRouteDanger([40002, 40003])

    expect(mockedApiRequest).toHaveBeenNthCalledWith(1, '/intel/route-danger?ids=40002,40003')
    expect(mockedApiRequest).toHaveBeenNthCalledWith(2, '/intel/route-danger?ids=40003')
    expect(store.routeDanger.map(system => [system.solarSystemId, system.state])).toEqual([[40002, 'ready'], [40003, 'ready']])
  })

  it('stops asking while zKillboard is paused and keeps the unknown systems', async () => {
    mockedApiRequest.mockResolvedValue({ retryAfterSeconds: 45, systems: [dangerSystem(40002, 'unknown'), dangerSystem(40003, 'pending')] })
    const store = useIntelMapStore()

    await store.loadRouteDanger([40002, 40003])

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
    expect(store.routeDanger.map(system => system.state)).toEqual(['unknown', 'pending'])
  })

  it('keeps the error and no system when the request fails, and clears with the route', async () => {
    mockedApiRequest.mockRejectedValueOnce(new Error('boom'))
    const store = useIntelMapStore()

    await store.loadRouteDanger([40002])

    expect(store.errors.routeDanger).toBe('boom')
    expect(store.routeDanger).toEqual([])

    mockedApiRequest.mockResolvedValueOnce({ retryAfterSeconds: null, systems: [dangerSystem(40002, 'ready')] })
    await store.loadRouteDanger([40002])
    store.clearRoute()

    expect(store.routeDanger).toEqual([])
    expect(store.errors.routeDanger).toBeNull()
  })
})
