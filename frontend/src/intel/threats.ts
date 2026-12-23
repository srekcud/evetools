import type { ChannelReport } from '@/intel/chatLogWatcher'

export const THREAT_MAX_AGE_MS = 15 * 60 * 1000

export type NearestThreat = { report: ChannelReport; jumps: number | null }

export function nearestThreat(
  _reports: ChannelReport[],
  _jumpsBySolarSystemId: ReadonlyMap<number, number>,
  _nowMs: number,
): NearestThreat | null {
  return null
}

export function systemsToAvoid(_reports: ChannelReport[], _nowMs: number, _manuallyAvoidedIds: readonly number[]): number[] {
  return []
}
