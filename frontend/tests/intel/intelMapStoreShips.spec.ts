import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useIntelMapStore } from '@/stores/intelMap'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

beforeEach(() => {
  setActivePinia(createPinia())
  mockedApiRequest.mockReset()
})

describe('intel map store solar system index', () => {
  it('loads the solar systems and the published ship names together, once', async () => {
    mockedApiRequest.mockImplementation(async (path: string) => {
      if (path === '/intel/solar-systems') return { systems: [{ solarSystemId: 31685001, solarSystemName: 'K7-MDS' }] }
      if (path === '/intel/ships') return { ships: ['Loki', 'Sabre'] }
      throw new Error(`unexpected request ${path}`)
    })
    const store = useIntelMapStore()

    expect(await store.loadSolarSystems()).toBe(true)
    expect(await store.loadSolarSystems()).toBe(true)

    expect(store.solarSystems).toEqual([{ id: 31685001, name: 'K7-MDS' }])
    expect(store.ships).toEqual(['Loki', 'Sabre'])
    expect(mockedApiRequest).toHaveBeenCalledTimes(2)
  })

  it('stays unloaded and keeps the error when the ship names cannot be fetched', async () => {
    mockedApiRequest.mockImplementation(async (path: string) => {
      if (path === '/intel/solar-systems') return { systems: [] }
      throw new Error('ships unavailable')
    })
    const store = useIntelMapStore()

    expect(await store.loadSolarSystems()).toBe(false)
    expect(store.ships).toEqual([])
  })
})
