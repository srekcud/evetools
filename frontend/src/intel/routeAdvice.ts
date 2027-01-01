import type { ChannelReport } from '@/intel/chatLogWatcher'
import { isFreshHostile } from '@/intel/threats'
import type { IntelSystemStat } from '@/types/intel'

export type RouteReason = { solarSystemId: number; hostileCount: number | null; ageSeconds: number }

export type RouteTraffic = Pick<IntelSystemStat, 'solarSystemId' | 'shipKills' | 'podKills' | 'jumps'>

const MILLISECONDS_PER_SECOND = 1000

export function routeReasons(shortestSystemIds: readonly number[], reports: ChannelReport[], nowMs: number): RouteReason[] {
  const intermediateIds = shortestSystemIds.slice(1, -1)
  const freshHostiles = reports.filter(report => isFreshHostile(report, nowMs)).sort((left, right) => right.at - left.at)
  const reasons: RouteReason[] = []
  for (const solarSystemId of intermediateIds) {
    const latest = freshHostiles.find(report => report.system.id === solarSystemId)
    if (latest !== undefined) {
      reasons.push({
        solarSystemId,
        hostileCount: latest.hostileCount,
        ageSeconds: Math.floor((nowMs - latest.at) / MILLISECONDS_PER_SECOND),
      })
    }
  }
  return reasons
}

export function routeTraffic(pathSystemIds: readonly number[], stats: readonly IntelSystemStat[]): RouteTraffic[] {
  const traffic: RouteTraffic[] = []
  for (const solarSystemId of pathSystemIds.slice(1, -1)) {
    const stat = stats.find(candidate => candidate.solarSystemId === solarSystemId)
    if (stat !== undefined && stat.shipKills + stat.podKills > 0) {
      traffic.push({ solarSystemId, shipKills: stat.shipKills, podKills: stat.podKills, jumps: stat.jumps })
    }
  }
  return traffic
}
