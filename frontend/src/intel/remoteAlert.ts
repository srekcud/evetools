import type { ChannelReport } from '@/intel/chatLogWatcher'
import { apiRequest } from '@/services/api'

export const REMOTE_ALERT_ENDPOINT = '/intel/alerts'

export type RemoteAlertPayload = {
  solarSystemId: number
  hostileCount: number | null
  channel: string
}

export function toRemoteAlertPayload(report: ChannelReport): RemoteAlertPayload {
  return {
    solarSystemId: report.system.id,
    hostileCount: report.hostileCount,
    channel: report.channel,
  }
}

export async function sendRemoteAlert(report: ChannelReport): Promise<void> {
  try {
    await apiRequest(REMOTE_ALERT_ENDPOINT, { method: 'POST', body: JSON.stringify(toRemoteAlertPayload(report)) })
  } catch (error) {
    console.error('Remote intel alert failed:', error)
  }
}
