import { createPinia, setActivePinia } from 'pinia'
import { effectScope, nextTick, type EffectScope } from 'vue'
import { useIntelRelay } from '@/composables/useIntelRelay'
import { apiRequest } from '@/services/api'
import { useIntelRelayStore } from '@/stores/intelRelay'
import { useIntelReportsStore } from '@/stores/intelReports'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from '../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../intel/intelFixtures'
import { sentBodyOf } from '../intel/intelRelayFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)
const BATCH_WINDOW_MS = 1000
const PRUNE_TICK_MS = 30_000
const MAX_BATCH_SIZE = 20
const OVERSIZED_BACKLOG = 25

let scope: EffectScope

async function afterBatchWindow(): Promise<void> {
  await vi.advanceTimersByTimeAsync(BATCH_WINDOW_MS)
}

function sentSystemIds(callIndex: number): number[] {
  return sentBodyOf(mockedApiRequest.mock.calls[callIndex]).reports.map(report => report.solarSystemId).sort((left, right) => left - right)
}

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(NOW_MS)
  localStorage.clear()
  setActivePinia(createPinia())
  mockedApiRequest.mockReset()
  mockedApiRequest.mockResolvedValue({ reports: [] })
  scope = effectScope()
  scope.run(() => useIntelRelay())
})

afterEach(() => {
  scope.stop()
  vi.useRealTimers()
})

describe('intel relay sharing', () => {
  it('posts the fresh local reports once as one grouped batch, never again, never a relayed one, and splits a backlog into batches of at most twenty', async () => {
    const relay = useIntelRelayStore()
    const reports = useIntelReportsStore()
    relay.settings.share = true
    await nextTick()

    reports.addReports([
      reportOf(K7_MDS, 2 * MINUTE_MS, { pilots: ['Dras Okoye'], ships: ['Loki'], hostileCount: 1 }),
      reportOf(MJ_5F9, MINUTE_MS, { status: 'clear', hostileCount: null }),
    ])
    reports.addReports([reportOf(ZERO_P_F3K, 3 * MINUTE_MS)], 'relay')
    await afterBatchWindow()

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
    expect(mockedApiRequest.mock.calls[0][0]).toBe('/intel/relay/reports')
    const sent = sentBodyOf(mockedApiRequest.mock.calls[0]).reports
    expect(sent.find(report => report.solarSystemId === K7_MDS.id)).toEqual({
      solarSystemId: K7_MDS.id,
      status: 'hostile',
      hostileCount: 1,
      pilots: ['Dras Okoye'],
      ships: ['Loki'],
      pilotShips: [],
      channel: 'aldarin.intel',
      at: NOW_MS - 2 * MINUTE_MS,
    })
    expect(sentSystemIds(0)).toEqual([K7_MDS.id, MJ_5F9.id])
    expect(relay.shareState).toBe('idle')

    await afterBatchWindow()
    await afterBatchWindow()
    expect(mockedApiRequest).toHaveBeenCalledTimes(1)

    reports.addReports(Array.from({ length: OVERSIZED_BACKLOG }, (_, index) => reportOf(K7_MDS, 10 * MINUTE_MS + index * 1000)))
    await afterBatchWindow()
    await afterBatchWindow()

    const batchSizes = mockedApiRequest.mock.calls.slice(1).map(call => sentBodyOf(call).reports.length)
    expect(batchSizes.every(size => size <= MAX_BATCH_SIZE)).toBe(true)
    expect(batchSizes.reduce((total, size) => total + size, 0)).toBe(OVERSIZED_BACKLOG)
    expect(batchSizes).toContain(MAX_BATCH_SIZE)
  })

  it('sends nothing while sharing is off, sends only the local reports within thirty minutes once it is switched on, and prunes expired relayed reports on a thirty second tick', async () => {
    const relay = useIntelRelayStore()
    const reports = useIntelReportsStore()
    reports.addReports([reportOf(K7_MDS, 31 * MINUTE_MS), reportOf(MJ_5F9, 29 * MINUTE_MS)])
    reports.addReports([reportOf(ZERO_P_F3K, 29 * MINUTE_MS)], 'relay')

    await afterBatchWindow()
    await afterBatchWindow()
    expect(mockedApiRequest).not.toHaveBeenCalled()

    relay.settings.share = true
    await nextTick()
    await afterBatchWindow()

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
    expect(sentSystemIds(0)).toEqual([MJ_5F9.id])

    reports.addReports([reportOf(K7_MDS, 45 * MINUTE_MS), reportOf(MJ_5F9, MINUTE_MS)])
    await afterBatchWindow()

    expect(mockedApiRequest).toHaveBeenCalledTimes(2)
    expect(sentBodyOf(mockedApiRequest.mock.calls[1]).reports.map(report => report.at)).toEqual([NOW_MS - MINUTE_MS])

    await vi.advanceTimersByTimeAsync(2 * MINUTE_MS + PRUNE_TICK_MS)

    expect(reports.reports.filter(report => report.source === 'relay')).toEqual([])
    expect(reports.reports.filter(report => report.source === 'local')).toHaveLength(4)
  })

  it('goes to the error state with the cause when the post fails and sends the unsent report again with the next batch', async () => {
    mockedApiRequest.mockRejectedValueOnce(new Error('relay refused'))
    const relay = useIntelRelayStore()
    const reports = useIntelReportsStore()
    relay.settings.share = true
    await nextTick()

    reports.addReports([reportOf(K7_MDS, 2 * MINUTE_MS)])
    await afterBatchWindow()

    expect(relay.shareState).toBe('error')
    expect(relay.sendError).toBe('relay refused')

    reports.addReports([reportOf(MJ_5F9, MINUTE_MS)])
    await afterBatchWindow()
    await afterBatchWindow()

    const lastCall = mockedApiRequest.mock.calls[mockedApiRequest.mock.calls.length - 1]
    expect(sentBodyOf(lastCall).reports.map(report => report.solarSystemId).sort((left, right) => left - right)).toEqual([K7_MDS.id, MJ_5F9.id])
    expect(relay.shareState).toBe('idle')
  })
})
