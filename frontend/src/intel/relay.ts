import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { IntelReportStatus, PilotShips } from '@/intel/intelReportParser'

export const RELAYED_REPORT_LIFETIME_MS = 30 * 60 * 1000

export type RelayPayload = {
  solarSystemId: number
  status: IntelReportStatus
  hostileCount: number | null
  pilots: string[]
  ships: string[]
  pilotShips: PilotShips[]
  channel: string
  at: number
}

export type RelayedPayload = Omit<RelayPayload, 'pilotShips'> & { pilotShips?: PilotShips[]; solarSystemName: string }

export function reportKey(report: ChannelReport): string {
  return [report.system.id, report.at, report.channel, report.status, report.hostileCount, [...report.pilots].sort().join(',')].join('|')
}

export function toRelayPayload(report: ChannelReport): RelayPayload {
  return {
    solarSystemId: report.system.id,
    status: report.status,
    hostileCount: report.hostileCount,
    pilots: report.pilots,
    ships: report.ships,
    pilotShips: report.pilotShips,
    channel: report.channel,
    at: report.at,
  }
}

export function fromRelayPayload(payload: RelayedPayload): ChannelReport {
  return {
    system: { id: payload.solarSystemId, name: payload.solarSystemName },
    status: payload.status,
    hostileCount: payload.hostileCount,
    pilots: payload.pilots,
    ships: payload.ships,
    pilotShips: payload.pilotShips ?? [],
    text: '',
    channel: payload.channel,
    reporter: '',
    at: payload.at,
    source: 'relay',
  }
}

export function isExpired(report: Pick<ChannelReport, 'at'>, nowMs: number): boolean {
  return nowMs - report.at > RELAYED_REPORT_LIFETIME_MS
}
