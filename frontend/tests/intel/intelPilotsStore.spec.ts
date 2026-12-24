import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useIntelPilotsStore } from '@/stores/intelPilots'
import { deferred } from '../deferred'
import { cardOf, pendingSummaryOf, summaryOf } from './pilotDangerFixtures'
import type { PilotSummary } from '@/intel/pilotDanger'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

function dangerResponse(pilots: PilotSummary[], retryAfterSeconds: number | null = null) {
  return { id: 'pilot-danger', retryAfterSeconds, pilots }
}

function requestedPaths(): string[] {
  return mockedApiRequest.mock.calls.map(call => call[0])
}

function idsOf(count: number, first: number): number[] {
  return Array.from({ length: count }, (_, index) => first + index)
}

beforeEach(() => {
  setActivePinia(createPinia())
  mockedApiRequest.mockReset()
})

describe('intel pilots store danger loading', () => {
  it('requests the danger of 45 pilots in three batches of 20, 20 and 5 and keeps every summary', async () => {
    mockedApiRequest.mockImplementation(async (path: string) => {
      const ids = path.split('ids=')[1].split(',').map(Number)
      return dangerResponse(ids.map(id => summaryOf(id, { score: id % 100 })))
    })
    const store = useIntelPilotsStore()

    await store.loadDangers(idsOf(45, 9000))

    expect(requestedPaths()).toEqual([
      `/intel/pilots/danger?ids=${idsOf(20, 9000).join(',')}`,
      `/intel/pilots/danger?ids=${idsOf(20, 9020).join(',')}`,
      `/intel/pilots/danger?ids=${idsOf(5, 9040).join(',')}`,
    ])
    expect(store.dangers.size).toBe(45)
    expect(store.dangers.get(9044)?.score).toBe(44)
    expect(store.errors.dangers).toBeNull()
  })

  it('asks again while pilots remain pending and settles once every summary is ready', async () => {
    mockedApiRequest
      .mockResolvedValueOnce(dangerResponse([summaryOf(9001, { score: 83 }), pendingSummaryOf(9002), pendingSummaryOf(9003)]))
      .mockResolvedValueOnce(dangerResponse([summaryOf(9002, { score: 41 }), pendingSummaryOf(9003)]))
      .mockResolvedValueOnce(dangerResponse([summaryOf(9003, { score: 17 })]))
    const store = useIntelPilotsStore()

    await store.loadDangers([9001, 9002, 9003])

    expect(mockedApiRequest).toHaveBeenCalledTimes(3)
    expect(requestedPaths()[0]).toBe('/intel/pilots/danger?ids=9001,9002,9003')
    expect([9001, 9002, 9003].map(id => store.dangers.get(id)?.state)).toEqual(['ready', 'ready', 'ready'])
    expect([9001, 9002, 9003].map(id => store.dangers.get(id)?.score)).toEqual([83, 41, 17])
  })

  it('stops without asking again when zKillboard asks to wait, leaving the unavailable pilots unavailable', async () => {
    mockedApiRequest.mockResolvedValue(dangerResponse([
      summaryOf(9001, { score: 83 }),
      summaryOf(9002, { state: 'unavailable', score: null, level: null, shipsDestroyed: null, shipsLost: null }),
    ], 42))
    const store = useIntelPilotsStore()

    await store.loadDangers([9001, 9002])

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
    expect(store.dangers.get(9001)?.state).toBe('ready')
    expect(store.dangers.get(9002)?.state).toBe('unavailable')
    expect(store.errors.dangers).toBeNull()
  })

  it('keeps the error and does not ask again when the request fails', async () => {
    mockedApiRequest.mockRejectedValue(new Error('danger unavailable'))
    const store = useIntelPilotsStore()

    await store.loadDangers([9001, 9002])

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
    expect(store.errors.dangers).toBe('danger unavailable')
    expect(store.dangers.size).toBe(0)
  })

  it('does not start a second loop for a set of ids already in flight', async () => {
    const reply = deferred<unknown>()
    mockedApiRequest.mockReturnValue(reply.promise)
    const store = useIntelPilotsStore()

    const first = store.loadDangers([9001, 9002])
    const second = store.loadDangers([9001, 9002])
    reply.resolve(dangerResponse([summaryOf(9001), summaryOf(9002)]))
    await Promise.all([first, second])

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
  })
})

describe('intel pilots store card loading', () => {
  it('keeps the loaded card and does not request it again for the same character', async () => {
    mockedApiRequest.mockResolvedValue({ id: 'pilot-card', ...cardOf(9001) })
    const store = useIntelPilotsStore()

    await store.loadCard(9001)
    await store.loadCard(9001)

    expect(requestedPaths()).toEqual(['/intel/pilots/card?characterId=9001'])
    expect(store.cards.get(9001)?.zkillboard.score).toBe(83)
    expect(store.errors.card).toBeNull()
  })
})
