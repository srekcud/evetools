import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useIntelRelayStore } from '@/stores/intelRelay'
import { useIntelReportsStore } from '@/stores/intelReports'
import { MJ_5F9, K7_MDS } from '../intel/chatLogFixtures'
import { MINUTE_MS } from '../intel/intelFixtures'
import { RELAY_ENDPOINT, relayedPayloadOf } from '../intel/intelRelayFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  mockedApiRequest.mockReset()
})

describe('intel relay store', () => {
  it('adds the received reports as relayed ones with the system name of the server and no text nor reporter, and ignores them while receiving is off', () => {
    const relay = useIntelRelayStore()
    const reportsStore = useIntelReportsStore()
    expect(relay.settings).toEqual({ share: false, receive: true })
    expect(relay.shareState).toBe('idle')
    expect(relay.sendError).toBeNull()

    relay.receive([relayedPayloadOf(MJ_5F9.id, MJ_5F9.name, 2 * MINUTE_MS)])

    const [received] = reportsStore.reports
    expect(reportsStore.reports).toHaveLength(1)
    expect([received.system, received.source, received.text, received.reporter, received.channel]).toEqual([
      { id: MJ_5F9.id, name: MJ_5F9.name },
      'relay',
      '',
      '',
      'delve.intel',
    ])

    relay.settings.receive = false
    relay.receive([relayedPayloadOf(K7_MDS.id, K7_MDS.name, MINUTE_MS)])
    relay.settings.receive = true

    expect(reportsStore.reports.map(report => report.system.id)).toEqual([MJ_5F9.id])
  })

  it('loads the buffer of the corporation as relayed reports, keeps the cause of a failed read in loadError and reads nothing while receiving is off', async () => {
    mockedApiRequest.mockResolvedValueOnce({
      reports: [relayedPayloadOf(K7_MDS.id, K7_MDS.name, 4 * MINUTE_MS), relayedPayloadOf(MJ_5F9.id, MJ_5F9.name, 8 * MINUTE_MS)],
      lifetimeSeconds: 1800,
    })
    const relay = useIntelRelayStore()

    await relay.loadRecent()

    expect(mockedApiRequest).toHaveBeenCalledTimes(1)
    expect(mockedApiRequest.mock.calls[0][0]).toBe(RELAY_ENDPOINT)
    expect(useIntelReportsStore().reports.map(report => [report.system.id, report.source])).toEqual([
      [K7_MDS.id, 'relay'],
      [MJ_5F9.id, 'relay'],
    ])
    expect(relay.loadError).toBeNull()

    mockedApiRequest.mockRejectedValueOnce(new Error('relay unavailable'))
    await relay.loadRecent()

    expect(relay.loadError).toBe('relay unavailable')

    relay.settings.receive = false
    await relay.loadRecent()

    expect(mockedApiRequest).toHaveBeenCalledTimes(2)
  })
})
