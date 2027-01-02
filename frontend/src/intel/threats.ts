import type { ChannelReport } from '@/intel/chatLogWatcher'

export const THREAT_MAX_AGE_MS = 15 * 60 * 1000

export type NearestThreat = { report: ChannelReport; jumps: number | null; characterName?: string | null; viaSystemName?: string }

export type CharacterThreatOrigin = { name: string; jumpsBySolarSystemId: ReadonlyMap<number, number>; approachNamesBySolarSystemId?: ReadonlyMap<number, string> }

export function isFreshHostile(report: ChannelReport, nowMs: number): boolean {
  return report.status === 'hostile' && nowMs - report.at < THREAT_MAX_AGE_MS
}

function isFreshClear(report: ChannelReport, nowMs: number): boolean {
  return report.status === 'clear' && nowMs - report.at < THREAT_MAX_AGE_MS
}

function latestClearAtBySystem(reports: ChannelReport[], nowMs: number): Map<number, number> {
  const latest = new Map<number, number>()
  for (const report of reports) {
    if (isFreshClear(report, nowMs) && report.at > (latest.get(report.system.id) ?? Number.NEGATIVE_INFINITY)) {
      latest.set(report.system.id, report.at)
    }
  }
  return latest
}

export function activeHostiles(reports: ChannelReport[], nowMs: number): ChannelReport[] {
  const clearAt = latestClearAtBySystem(reports, nowMs)
  return reports.filter(report => isFreshHostile(report, nowMs) && report.at >= (clearAt.get(report.system.id) ?? Number.NEGATIVE_INFINITY))
}

export function latestClearedThreat(reports: ChannelReport[], nowMs: number): ChannelReport | null {
  const clearAt = latestClearAtBySystem(reports, nowMs)
  const clearedIds = new Set(
    reports.filter(report => isFreshHostile(report, nowMs) && report.at < (clearAt.get(report.system.id) ?? Number.NEGATIVE_INFINITY)).map(report => report.system.id),
  )
  const clears = reports.filter(report => isFreshClear(report, nowMs) && clearedIds.has(report.system.id) && report.at === clearAt.get(report.system.id))
  return clears.length === 0 ? null : clears.reduce((latest, report) => (report.at > latest.at ? report : latest))
}

function mostRecentFirst(left: ChannelReport, right: ChannelReport): number {
  return right.at - left.at
}

export function nearestThreat(
  reports: ChannelReport[],
  jumpsBySolarSystemId: ReadonlyMap<number, number>,
  nowMs: number,
): NearestThreat | null {
  const candidates = activeHostiles(reports, nowMs).sort(mostRecentFirst)
  const located: { report: ChannelReport; jumps: number }[] = []
  for (const report of candidates) {
    const jumps = jumpsBySolarSystemId.get(report.system.id)
    if (jumps !== undefined) {
      located.push({ report, jumps })
    }
  }
  if (located.length > 0) {
    return located.reduce((nearest, entry) => (entry.jumps < nearest.jumps ? entry : nearest))
  }
  return candidates.length > 0 ? { report: candidates[0], jumps: null } : null
}

export function nearestThreatFromCharacters(
  reports: ChannelReport[],
  origins: readonly CharacterThreatOrigin[],
  nowMs: number,
): NearestThreat | null {
  let nearest: (NearestThreat & { jumps: number }) | null = null
  for (const origin of origins) {
    const threat = nearestThreat(reports, origin.jumpsBySolarSystemId, nowMs)
    if (threat !== null && threat.jumps !== null && (nearest === null || threat.jumps < nearest.jumps)) {
      nearest = { report: threat.report, jumps: threat.jumps, characterName: origins.length > 1 ? origin.name : null, viaSystemName: origin.approachNamesBySolarSystemId?.get(threat.report.system.id) }
    }
  }
  if (nearest !== null) return nearest
  const unlocated = nearestThreat(reports, new Map(), nowMs)
  return unlocated === null ? null : { ...unlocated, characterName: null }
}

export function systemsToAvoid(reports: ChannelReport[], nowMs: number, manuallyAvoidedIds: readonly number[]): number[] {
  const ids = new Set<number>(manuallyAvoidedIds)
  for (const report of activeHostiles(reports, nowMs)) {
    ids.add(report.system.id)
  }
  return [...ids]
}
