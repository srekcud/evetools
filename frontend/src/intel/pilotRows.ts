import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { SolarSystemRef } from '@/intel/intelReportParser'
import type { components } from '@/types/api.generated'

export type PilotPeriod = 'hour' | 'day' | 'week'

export type ResolvedPilot = components['schemas']['IntelPilotResolution']['pilots'][number]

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
  unassignedShips: string[]
  history: ChannelReport[]
}

const MILLISECONDS_PER_SECOND = 1000
const HOUR_MS = 60 * 60 * 1000

export const PILOT_PERIOD_MS: Readonly<Record<PilotPeriod, number>> = {
  hour: HOUR_MS,
  day: 24 * HOUR_MS,
  week: 7 * 24 * HOUR_MS,
}

function reportsInPeriod(reports: ChannelReport[], period: PilotPeriod, nowMs: number): ChannelReport[] {
  return reports.filter(report => nowMs - report.at <= PILOT_PERIOD_MS[period]).sort((left, right) => right.at - left.at)
}

function matchesQuery(row: PilotRow, query: string): boolean {
  const needle = query.trim().toLowerCase()
  if (needle === '') {
    return true
  }
  return [row.name, row.corporationName, row.allianceName].some(value => value !== null && value.toLowerCase().includes(needle))
}

function sortedDistinct(ships: string[]): string[] {
  return [...new Set(ships)].sort((left, right) => left.localeCompare(right))
}

export function ownShipsIn(report: ChannelReport, pilotName: string): string[] {
  return report.pilotShips.find(pair => pair.pilot === pilotName)?.ships ?? []
}

export function unassignedShipsIn(report: ChannelReport): string[] {
  const assigned = new Set(report.pilotShips.flatMap(pair => pair.ships.map(ship => ship.toLowerCase())))
  return report.ships.filter(ship => !assigned.has(ship.toLowerCase()))
}

export function buildPilotRows(
  reports: ChannelReport[],
  resolvedPilots: ResolvedPilot[],
  filters: PilotRowFilters,
  nowMs: number,
): PilotRow[] {
  const historyByPilot = new Map<string, ChannelReport[]>()
  for (const report of reportsInPeriod(reports, filters.period, nowMs)) {
    for (const name of new Set(report.pilots)) {
      historyByPilot.set(name, [...(historyByPilot.get(name) ?? []), report])
    }
  }

  const rows: PilotRow[] = []
  for (const [name, history] of historyByPilot) {
    const resolved = resolvedPilots.find(pilot => pilot.name === name) ?? null
    const lastSeen = history[0]
    const ownShips = sortedDistinct(history.flatMap(report => ownShipsIn(report, name)))
    const ownShipKeys = new Set(ownShips.map(ship => ship.toLowerCase()))
    rows.push({
      name,
      unresolved: resolved === null,
      characterId: resolved === null ? null : resolved.characterId,
      corporationName: resolved === null ? null : resolved.corporationName,
      allianceName: resolved === null ? null : resolved.allianceName,
      lastSeenSystem: lastSeen.system,
      lastSeenAgeSeconds: Math.floor((nowMs - lastSeen.at) / MILLISECONDS_PER_SECOND),
      jumps: filters.jumpsBySolarSystemId.get(lastSeen.system.id) ?? null,
      ships: ownShips,
      unassignedShips: sortedDistinct(history.flatMap(report => unassignedShipsIn(report))).filter(ship => !ownShipKeys.has(ship.toLowerCase())),
      history,
    })
  }

  return rows.filter(row => matchesQuery(row, filters.query)).sort((left, right) => left.lastSeenAgeSeconds - right.lastSeenAgeSeconds)
}

export function unnamedHostileCount(reports: ChannelReport[], period: PilotPeriod, nowMs: number): number {
  return reportsInPeriod(reports, period, nowMs).filter(report => report.status === 'hostile' && report.pilots.length === 0).length
}
