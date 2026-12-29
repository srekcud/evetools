import { createPinia, setActivePinia } from 'pinia'
import { useMarketStore } from '@/stores/market'

const TRITANIUM_TYPE_ID = 34
const HISTORY_DAYS = 30
const STALE_ENTRY = { date: '2026-02-10', average: 5.5, highest: 6, lowest: 5, orderCount: 100, volume: 5000 }

function stubFetch(body: unknown) {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(body), { status: 200 })))
}

function freshStore() {
  setActivePinia(createPinia())
  return useMarketStore()
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('market store history refresh failure', () => {
  it('exposes the failed refresh and the date of the latest point next to a stale series', async () => {
    stubFetch({ entries: [STALE_ENTRY], source: 'jita', refreshFailed: true, latestDate: '2026-02-10' })
    const store = freshStore()

    await store.fetchHistory(TRITANIUM_TYPE_ID, HISTORY_DAYS)

    expect(store.history).toEqual([STALE_ENTRY])
    expect(store.historyRefreshFailed).toBe(true)
    expect(store.historyLatestDate).toBe('2026-02-10')
  })

  it('exposes the failed refresh with no date when the series is empty', async () => {
    stubFetch({ entries: [], source: 'jita', refreshFailed: true, latestDate: null })
    const store = freshStore()

    await store.fetchHistory(TRITANIUM_TYPE_ID, HISTORY_DAYS)

    expect(store.history).toEqual([])
    expect(store.historyRefreshFailed).toBe(true)
    expect(store.historyLatestDate).toBeNull()
  })

  it('clears the failure flag when the next read of the history succeeds', async () => {
    const store = freshStore()
    stubFetch({ entries: [STALE_ENTRY], source: 'jita', refreshFailed: true, latestDate: '2026-02-10' })
    await store.fetchHistory(TRITANIUM_TYPE_ID, HISTORY_DAYS)

    stubFetch({ entries: [STALE_ENTRY], source: 'jita', refreshFailed: false, latestDate: '2026-02-10' })
    await store.fetchHistory(TRITANIUM_TYPE_ID, HISTORY_DAYS)

    expect(store.historyRefreshFailed).toBe(false)
  })

  it('clears the failure flag when the detail is cleared', async () => {
    stubFetch({ entries: [], source: 'jita', refreshFailed: true, latestDate: null })
    const store = freshStore()
    await store.fetchHistory(TRITANIUM_TYPE_ID, HISTORY_DAYS)

    store.clearDetail()

    expect(store.historyRefreshFailed).toBe(false)
    expect(store.historyLatestDate).toBeNull()
  })
})
