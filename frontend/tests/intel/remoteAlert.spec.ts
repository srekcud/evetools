import { beforeEach, describe, expect, it, vi } from 'vitest'
import { sendRemoteAlert, toRemoteAlertPayload } from '@/intel/remoteAlert'
import { apiRequest } from '@/services/api'
import { K7_MDS } from './chatLogFixtures'
import { MINUTE_MS, reportOf } from './intelFixtures'

vi.mock('@/services/api', () => ({ apiRequest: vi.fn() }))

describe('remote alert', () => {
  beforeEach(() => {
    vi.mocked(apiRequest).mockReset()
  })

  it('sends the system, the hostile count and the channel of the report and nothing else', () => {
    const report = reportOf(K7_MDS, MINUTE_MS, { pilots: ['Dras Okoye'], ships: ['Loki'], hostileCount: 4 })

    expect(toRemoteAlertPayload(report)).toEqual({ solarSystemId: K7_MDS.id, hostileCount: 4, channel: 'aldarin.intel' })
  })

  it('posts the payload to the alerts endpoint', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ sent: true })

    await sendRemoteAlert(reportOf(K7_MDS, MINUTE_MS, { hostileCount: null }))

    expect(apiRequest).toHaveBeenCalledWith('/intel/alerts', {
      method: 'POST',
      body: JSON.stringify({ solarSystemId: K7_MDS.id, hostileCount: null, channel: 'aldarin.intel' }),
    })
  })

  it('logs and does not throw when the server refuses, a missed remote alert must not stop the local ones', async () => {
    const logged = vi.spyOn(console, 'error').mockImplementation(() => undefined)
    vi.mocked(apiRequest).mockRejectedValue(new Error('422'))

    await expect(sendRemoteAlert(reportOf(K7_MDS, MINUTE_MS))).resolves.toBeUndefined()

    expect(logged).toHaveBeenCalledTimes(1)
    logged.mockRestore()
  })
})
