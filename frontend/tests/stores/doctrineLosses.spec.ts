import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useDoctrineLossesStore } from '@/stores/industry/doctrineLosses'
import { LOSSES, LOSSES_PATH, RESTOCK } from '../doctrineLossesFixtures'
import { present } from '../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('doctrine losses store', () => {
  it('reads the losses of the requested period', async () => {
    vi.mocked(apiRequest).mockResolvedValue(LOSSES)
    const store = useDoctrineLossesStore()

    await store.fetchLosses(14)

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(`${LOSSES_PATH}?days=14`)
    expect({ losses: store.losses, loading: store.loading, error: store.error }).toEqual({ losses: LOSSES, loading: false, error: null })
  })

  it('exposes the API error and drops the previous reading instead of showing it as current', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(LOSSES)
    const store = useDoctrineLossesStore()
    await store.fetchLosses(7)
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('ESI unavailable'))

    await store.fetchLosses(30)

    expect({ losses: store.losses, error: store.error }).toEqual({ losses: null, error: 'ESI unavailable' })
  })

  it('posts the period to the restock endpoint and keeps the raised targets', async () => {
    vi.mocked(apiRequest).mockResolvedValue(RESTOCK)
    const store = useDoctrineLossesStore()

    await store.restock(7)

    const [endpoint, options] = present(vi.mocked(apiRequest).mock.calls[0])
    expect(endpoint).toBe(`${LOSSES_PATH}/restock`)
    expect(present(options).method).toBe('POST')
    expect(JSON.parse(String(present(options).body))).toEqual({ days: 7 })
    expect({ restocked: store.restocked, restockError: store.restockError, restocking: store.restocking }).toEqual({ restocked: RESTOCK, restockError: null, restocking: false })
  })

  it('exposes the restock error and no raised target when the server refuses', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('No loss of a doctrine hull in the period.'))
    const store = useDoctrineLossesStore()

    await store.restock(7)

    expect({ restocked: store.restocked, restockError: store.restockError }).toEqual({ restocked: null, restockError: 'No loss of a doctrine hull in the period.' })
  })

  it('forgets the raised targets when the losses are read again', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(RESTOCK).mockResolvedValueOnce(LOSSES)
    const store = useDoctrineLossesStore()
    await store.restock(7)

    await store.fetchLosses(7)

    expect(store.restocked).toBeNull()
  })

  it('keeps the answer of the latest read when an older read finishes last', async () => {
    let finishFirst: (value: unknown) => void = () => {}
    vi.mocked(apiRequest)
      .mockImplementationOnce(() => new Promise(resolve => { finishFirst = resolve }))
      .mockResolvedValueOnce({ ...LOSSES, days: 30 })
    const store = useDoctrineLossesStore()

    const first = store.fetchLosses(7)
    await store.fetchLosses(30)
    finishFirst(LOSSES)
    await first

    expect(store.losses?.days).toBe(30)
    expect(store.loading).toBe(false)
  })
})
