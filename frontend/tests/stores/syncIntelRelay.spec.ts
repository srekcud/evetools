import { apiRequest } from '@/services/api'
import { useIntelReportsStore } from '@/stores/intelReports'
import { connectedSyncStore, installMercure, receiveRawMercureMessage, receiveSyncEvent } from '../startupRefreshHarness'
import { MJ_5F9 } from '../intel/chatLogFixtures'
import { MINUTE_MS } from '../intel/intelFixtures'
import { relayedPayloadOf } from '../intel/intelRelayFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const RELAY_MESSAGE_TIMESTAMP = '2026-12-24T12:00:00+00:00'

beforeEach(() => {
  installMercure()
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('mercure intel relay message', () => {
  it('hands the reports of an intelRelay message to the intel relay store without touching the sync status', async () => {
    const syncStore = await connectedSyncStore()
    await receiveSyncEvent('character-assets', 'completed', 100)
    const syncStatusBefore = JSON.stringify(syncStore.syncStatus)

    await receiveRawMercureMessage({
      intelRelay: true,
      reports: [relayedPayloadOf(MJ_5F9.id, MJ_5F9.name, 3 * MINUTE_MS)],
      timestamp: RELAY_MESSAGE_TIMESTAMP,
    })

    const { reports } = useIntelReportsStore()
    expect(reports.map(report => [report.system.name, report.source])).toEqual([[MJ_5F9.name, 'relay']])
    expect(JSON.stringify(syncStore.syncStatus)).toBe(syncStatusBefore)
    expect(Object.keys(syncStore.syncStatus)).toEqual(['character-assets'])
  })
})
