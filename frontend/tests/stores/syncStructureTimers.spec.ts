import { apiRequest } from '@/services/api'
import { connectedSyncStore, installMercure, receiveRawMercureMessage, receiveSyncEvent } from '../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const MESSAGE_TIMESTAMP = '2027-01-02T12:00:00+00:00'

beforeEach(() => {
  installMercure()
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('mercure structure timers message', () => {
  it('raises the structure timers signal on every message without touching the sync status', async () => {
    const syncStore = await connectedSyncStore()
    await receiveSyncEvent('character-assets', 'completed', 100)
    const syncStatusBefore = JSON.stringify(syncStore.syncStatus)
    expect(syncStore.structureTimersSignal).toBe(0)

    await receiveRawMercureMessage({ structureTimers: true, timestamp: MESSAGE_TIMESTAMP })
    await receiveRawMercureMessage({ structureTimers: true, timestamp: MESSAGE_TIMESTAMP })

    expect(syncStore.structureTimersSignal).toBe(2)
    expect(JSON.stringify(syncStore.syncStatus)).toBe(syncStatusBefore)
    expect(Object.keys(syncStore.syncStatus)).toEqual(['character-assets'])
  })
})
