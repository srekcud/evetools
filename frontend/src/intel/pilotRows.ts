import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { SolarSystemRef } from '@/intel/intelReportParser'

export type PilotPeriod = 'hour' | 'day' | 'week'

export type ResolvedPilot = {
  name: string
  characterId: number
  corporationId: number
  corporationName: string
  allianceId: number | null
  allianceName: string | null
}

export type PilotRowFilters = {
  period: PilotPeriod
  query: string
  jumpsBySolarSystemId: ReadonlyMap<number, number>
}

export type PilotRow = {
  name: string
  unresolved: boolean
  characterId: number | null
  corporationName: string | null
  allianceName: string | null
  lastSeenSystem: SolarSystemRef
  lastSeenAgeSeconds: number
  jumps: number | null
  ships: string[]
  history: ChannelReport[]
}

export function buildPilotRows(
  _reports: ChannelReport[],
  _resolvedPilots: ResolvedPilot[],
  _filters: PilotRowFilters,
  _nowMs: number,
): PilotRow[] {
  return []
}

export function unnamedHostileCount(_reports: ChannelReport[], _period: PilotPeriod, _nowMs: number): number {
  return 0
}
