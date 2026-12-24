import type { ChannelReport } from '@/intel/chatLogWatcher'
import { isFreshHostile } from '@/intel/threats'

export type RouteReason = { solarSystemId: number; hostileCount: number | null; ageSeconds: number }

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
