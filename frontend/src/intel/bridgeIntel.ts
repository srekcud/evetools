import type { ChannelReport } from '@/intel/chatLogWatcher'
import { reportAgeSeconds } from '@/intel/reportAge'
import { THREAT_MAX_AGE_MS } from '@/intel/threats'
import type { IntelBridge } from '@/types/intel'

export type BridgeIntel =
  | { kind: 'hostile'; solarSystemName: string; hostileCount: number | null; minutes: number }
  | { kind: 'calm' }
  | { kind: 'none' }

const SECONDS_PER_MINUTE = 60

export function bridgeIntelOf(bridge: IntelBridge, latestReportBySystem: ReadonlyMap<number, ChannelReport>, nowMs: number): BridgeIntel {
  const ends = [bridge.source, bridge.destination]
  const recentReports = ends.flatMap(end => {
    const report = latestReportBySystem.get(end.solarSystemId)
    return report !== undefined && nowMs - report.at < THREAT_MAX_AGE_MS ? [{ end, report }] : []
  })
  const hostile = recentReports.find(({ report }) => report.status === 'hostile')
  if (hostile !== undefined) {
    return {
      kind: 'hostile',
      solarSystemName: hostile.end.solarSystemName,
      hostileCount: hostile.report.hostileCount,
      minutes: Math.floor(reportAgeSeconds(hostile.report.at, nowMs) / SECONDS_PER_MINUTE),
    }
  }
  return recentReports.length > 0 ? { kind: 'calm' } : { kind: 'none' }
}
