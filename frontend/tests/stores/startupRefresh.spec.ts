import { nextTick } from 'vue'
import { apiRequest } from '@/services/api'
import { useStartupRefreshStore, type StartupRefreshRow } from '@/stores/startupRefresh'
import { useSyncStore } from '@/stores/sync'
import { answerStartupRefresh, connectedSyncStore, installMercure, receiveSyncEvent, STARTUP_REFRESH_ENDPOINT, sync } from '../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ASSETS_LAST_READ = '2026-12-19T14:02:00+00:00'
const JOBS_LAST_READ = '2026-12-20T09:15:00+00:00'
const BLUEPRINTS_LAST_READ = '2026-12-18T22:40:00+00:00'
const WALLET_LAST_READ = '2026-12-21T06:05:00+00:00'
const CORPORATION_LAST_READ = '2026-12-17T11:30:00+00:00'
const STARTUP_TIMEOUT_MS = 120_000

function row(store: ReturnType<typeof useStartupRefreshStore>, syncType: string) {
  const found = store.rows.find(candidate => candidate.syncType === syncType)
  expect(found, `row ${syncType}`).toBeDefined()
  return found as StartupRefreshRow
}

beforeEach(() => {
  installMercure()
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('startup refresh store', () => {
  it('shows no screen when the policy does not apply', async () => {
    await connectedSyncStore()
    answerStartupRefresh([], false)
    const store = useStartupRefreshStore()

    await store.start()

    expect(apiRequest).toHaveBeenCalledWith(STARTUP_REFRESH_ENDPOINT, { method: 'POST' })
    expect(store.phase).toBe('done')
    expect(store.rows).toEqual([])
  })

  it('moves a started line from waiting to running to completed once its two expected terminal events arrived since the call, then closes', async () => {
    await connectedSyncStore()
    await receiveSyncEvent('character-assets', 'completed', 100)
    answerStartupRefresh([sync('character-assets', 'started', 2, ASSETS_LAST_READ)])
    const store = useStartupRefreshStore()

    await store.start()
    const afterTheCall = { ...row(store, 'character-assets') }
    await receiveSyncEvent('character-assets', 'in_progress', 40)
    const whileReading = { ...row(store, 'character-assets') }
    await receiveSyncEvent('character-assets', 'completed', 100)
    const afterFirstTerminalEvent = { phase: store.phase, state: row(store, 'character-assets').state }
    await receiveSyncEvent('character-assets', 'completed', 100)

    expect(afterTheCall.state).toBe('waiting')
    expect(whileReading).toMatchObject({ state: 'running', progress: 40 })
    expect(afterFirstTerminalEvent).toEqual({ phase: 'running', state: 'running' })
    expect(row(store, 'character-assets').state).toBe('completed')
    expect(store.phase).toBe('done')
  })

  it('marks a failed line with its last read date, or no date at all, without stopping the other lines', async () => {
    await connectedSyncStore()
    answerStartupRefresh([
      sync('industry-jobs', 'started', 1, JOBS_LAST_READ),
      sync('planetary', 'started', 1, null),
      sync('blueprints', 'started', 1, BLUEPRINTS_LAST_READ),
    ])
    const store = useStartupRefreshStore()
    await store.start()

    await receiveSyncEvent('industry-jobs', 'error')
    await receiveSyncEvent('planetary', 'error')
    await receiveSyncEvent('blueprints', 'in_progress', 15)

    expect(row(store, 'industry-jobs')).toMatchObject({ state: 'failed', lastReadAt: JOBS_LAST_READ })
    expect(row(store, 'planetary').state).toBe('failed')
    expect(row(store, 'planetary').lastReadAt).toBeNull()
    expect(row(store, 'blueprints')).toMatchObject({ state: 'running', progress: 15 })
    expect(store.phase).toBe('running')
  })

  it('shows an up to date line and an unavailable line with their last read date, never an unavailable line as up to date', async () => {
    await connectedSyncStore()
    answerStartupRefresh([
      sync('wallet-transactions', 'up_to_date', 0, WALLET_LAST_READ),
      sync('corporation-assets', 'unavailable', 0, CORPORATION_LAST_READ),
      sync('mining', 'unavailable', 0, null),
      sync('blueprints', 'started', 1, BLUEPRINTS_LAST_READ),
    ])
    const store = useStartupRefreshStore()

    await store.start()

    expect(row(store, 'wallet-transactions')).toMatchObject({ state: 'upToDate', lastReadAt: WALLET_LAST_READ })
    expect(row(store, 'corporation-assets')).toMatchObject({ state: 'unavailable', lastReadAt: CORPORATION_LAST_READ })
    expect(row(store, 'mining').state).toBe('unavailable')
    expect(row(store, 'mining').lastReadAt).toBeNull()
    expect(row(store, 'blueprints').state).toBe('waiting')
    expect(store.phase).toBe('running')
  })

  it('closes whenever the player skips, even with lines still waiting', async () => {
    await connectedSyncStore()
    answerStartupRefresh([sync('industry-jobs', 'started', 1, JOBS_LAST_READ), sync('planetary', 'started', 3, null)])
    const store = useStartupRefreshStore()
    await store.start()

    store.skip()

    expect(store.phase).toBe('done')
  })

  it('turns the lines still waiting after 120 seconds into no answer, keeps the finished ones, and closes', async () => {
    await connectedSyncStore()
    answerStartupRefresh([
      sync('character-assets', 'started', 1, ASSETS_LAST_READ),
      sync('industry-jobs', 'started', 1, JOBS_LAST_READ),
      sync('planetary', 'started', 2, null),
    ])
    const store = useStartupRefreshStore()
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    await store.start()
    await receiveSyncEvent('character-assets', 'completed', 100)
    await receiveSyncEvent('planetary', 'completed', 100)

    await vi.advanceTimersByTimeAsync(STARTUP_TIMEOUT_MS - 1)
    const justBeforeTheDelay = store.phase
    await vi.advanceTimersByTimeAsync(1)
    await nextTick()

    expect(justBeforeTheDelay).toBe('running')
    expect(row(store, 'character-assets').state).toBe('completed')
    expect(row(store, 'industry-jobs')).toMatchObject({ state: 'timedOut', lastReadAt: JOBS_LAST_READ })
    expect(row(store, 'planetary').state).toBe('timedOut')
    expect(row(store, 'planetary').lastReadAt).toBeNull()
    expect(store.phase).toBe('done')
  })

  it('puts the started lines straight to no answer when the Mercure connection cannot be opened', async () => {
    const syncStore = useSyncStore()
    vi.spyOn(syncStore, 'connect').mockResolvedValue(false)
    answerStartupRefresh([sync('blueprints', 'started', 1, BLUEPRINTS_LAST_READ), sync('wallet-transactions', 'up_to_date', 0, WALLET_LAST_READ)])
    const store = useStartupRefreshStore()

    await store.start()

    expect(row(store, 'blueprints')).toMatchObject({ state: 'timedOut', lastReadAt: BLUEPRINTS_LAST_READ })
    expect(row(store, 'wallet-transactions').state).toBe('upToDate')
  })

  it('opens the Mercure connection before the call and does nothing on a second start', async () => {
    const syncStore = await connectedSyncStore()
    const order: string[] = []
    vi.spyOn(syncStore, 'connect').mockImplementation(async () => { order.push('connect'); return true })
    vi.mocked(apiRequest).mockImplementation(async () => { order.push('post'); return { applies: false, syncs: [] } })
    const store = useStartupRefreshStore()

    await store.start()
    await store.start()

    expect(order).toEqual(['connect', 'post'])
  })

  it('closes the screen without throwing when the call fails', async () => {
    await connectedSyncStore()
    vi.mocked(apiRequest).mockRejectedValue(new Error('Server error'))
    const store = useStartupRefreshStore()

    await expect(store.start()).resolves.toBeUndefined()

    expect(store.phase).toBe('done')
    expect(store.rows).toEqual([])
  })
})
