import type { ChannelReport } from '@/intel/chatLogWatcher'

export const THREAT_MAX_AGE_MS = 15 * 60 * 1000

export type NearestThreat = { report: ChannelReport; jumps: number | null }

export function isFreshHostile(report: ChannelReport, nowMs: number): boolean {
  return report.status === 'hostile' && nowMs - report.at < THREAT_MAX_AGE_MS
}

function mostRecentFirst(left: ChannelReport, right: ChannelReport): number {
  return right.at - left.at
}

export function nearestThreat(
  reports: ChannelReport[],
  jumpsBySolarSystemId: ReadonlyMap<number, number>,
  nowMs: number,
): NearestThreat | null {
  const candidates = reports.filter(report => isFreshHostile(report, nowMs)).sort(mostRecentFirst)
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

export function systemsToAvoid(reports: ChannelReport[], nowMs: number, manuallyAvoidedIds: readonly number[]): number[] {
  const ids = new Set<number>(manuallyAvoidedIds)
  for (const report of reports) {
    if (isFreshHostile(report, nowMs)) {
      ids.add(report.system.id)
    }
  }
  return [...ids]
}
