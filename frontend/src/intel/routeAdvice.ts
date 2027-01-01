import type { ChannelReport } from '@/intel/chatLogWatcher'
import { isFreshHostile } from '@/intel/threats'
import type { IntelRouteDangerSystem, IntelSystemStat } from '@/types/intel'

export type RouteReason = { solarSystemId: number; hostileCount: number | null; ageSeconds: number }

export type RouteTraffic = Pick<IntelSystemStat, 'solarSystemId' | 'shipKills' | 'podKills' | 'jumps'>

export const ROUTE_DANGER_MAX_SYSTEMS = 20

export type RouteCamp = {
  solarSystemId: number
  hints: NonNullable<IntelRouteDangerSystem['hints']>
  killCount: number
  lastKillAgeMinutes: number
  readAgeMinutes: number
}

export type RouteCamps = { camps: RouteCamp[]; unknownCount: number; uncheckedCount: number }

const MILLISECONDS_PER_SECOND = 1000
const MILLISECONDS_PER_MINUTE = 60 * MILLISECONDS_PER_SECOND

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

export function routeDangerSystemIds(pathSystemIds: readonly number[]): number[] {
  return pathSystemIds.slice(1, -1).slice(0, ROUTE_DANGER_MAX_SYSTEMS)
}

function ageInMinutes(isoDate: string, nowMs: number): number {
  return Math.max(0, Math.floor((nowMs - Date.parse(isoDate)) / MILLISECONDS_PER_MINUTE))
}

export function routeCamps(pathSystemIds: readonly number[], danger: readonly IntelRouteDangerSystem[], nowMs: number): RouteCamps {
  const checkedIds = routeDangerSystemIds(pathSystemIds)
  const camps: RouteCamp[] = []
  let unknownCount = 0
  for (const solarSystemId of checkedIds) {
    const entry = danger.find(candidate => candidate.solarSystemId === solarSystemId)
    if (entry === undefined || entry.state !== 'ready' || entry.hints === null || entry.killCount === null || entry.readAt === null) {
      unknownCount++
      continue
    }
    if (entry.hints.length === 0 || entry.lastKillAt === null) continue
    camps.push({
      solarSystemId,
      hints: entry.hints,
      killCount: entry.killCount,
      lastKillAgeMinutes: ageInMinutes(entry.lastKillAt, nowMs),
      readAgeMinutes: ageInMinutes(entry.readAt, nowMs),
    })
  }
  return { camps, unknownCount, uncheckedCount: Math.max(0, pathSystemIds.length - 2 - checkedIds.length) }
}
