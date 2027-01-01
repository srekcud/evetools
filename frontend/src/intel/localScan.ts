import { readyDanger, type PilotStandingState, type PilotSummary, type ReadyDanger } from '@/intel/pilotDanger'
import type { ResolvedPilot } from '@/intel/pilotRows'

export const MAX_LOCAL_PILOTS = 100

export type LocalScanPilot = {
  name: string
  characterId: number
  danger: PilotSummary | null
}

export type LocalScanCorporation = {
  corporationId: number
  corporationName: string
  pilotCount: number
  maxScore: number | null
  maxDanger: ReadyDanger | null
  unknownCount: number
  pendingCount: number
  standing: PilotStandingState
  pilots: LocalScanPilot[]
}

export type LocalScanAlliance = {
  allianceId: number | null
  allianceName: string | null
  pilotCount: number
  maxScore: number | null
  maxDanger: ReadyDanger | null
  unknownCount: number
  pendingCount: number
  standing: PilotStandingState
  corporations: LocalScanCorporation[]
}

export type LocalScan = {
  alliances: LocalScanAlliance[]
  unresolvedNames: string[]
  pilotCount: number
  unknownCount: number
  pendingCount: number
}

type PilotReading = 'rated' | 'unknown' | 'pending'

const STANDING_SEVERITY: Readonly<Record<PilotStandingState, number>> = {
  red: 3,
  neutral: 2,
  blue: 1,
  unknown: 0,
}

function nameKey(name: string): string {
  return name.trim().toLowerCase()
}

export function splitLocalList(text: string): { names: string[]; ignoredCount: number } {
  const seen = new Set<string>()
  const names: string[] = []
  for (const line of text.split(/\r?\n/)) {
    const name = line.trim()
    if (name === '' || seen.has(nameKey(name))) continue
    seen.add(nameKey(name))
    names.push(name)
  }
  return { names: names.slice(0, MAX_LOCAL_PILOTS), ignoredCount: Math.max(0, names.length - MAX_LOCAL_PILOTS) }
}

function readingOf(danger: PilotSummary | null): PilotReading {
  if (danger === null || danger.state === 'pending') return 'pending'
  return readyDanger(danger) === null ? 'unknown' : 'rated'
}

function highest(dangers: readonly (ReadyDanger | null)[]): ReadyDanger | null {
  return dangers.reduce<ReadyDanger | null>((top, danger) => (danger !== null && (top === null || danger.score > top.score) ? danger : top), null)
}

function mostSevere(standings: readonly PilotStandingState[]): PilotStandingState {
  return standings.reduce<PilotStandingState>((severest, standing) => (STANDING_SEVERITY[standing] > STANDING_SEVERITY[severest] ? standing : severest), 'unknown')
}

function readyDangerOf(pilot: LocalScanPilot): ReadyDanger | null {
  return pilot.danger === null ? null : readyDanger(pilot.danger)
}

function corporationOf(resolved: ResolvedPilot, pilots: LocalScanPilot[]): LocalScanCorporation {
  const maxDanger = highest(pilots.map(readyDangerOf))
  return {
    corporationId: resolved.corporationId,
    corporationName: resolved.corporationName,
    pilotCount: pilots.length,
    maxScore: maxDanger === null ? null : maxDanger.score,
    maxDanger,
    unknownCount: pilots.filter(pilot => readingOf(pilot.danger) === 'unknown').length,
    pendingCount: pilots.filter(pilot => readingOf(pilot.danger) === 'pending').length,
    standing: mostSevere(pilots.flatMap(pilot => (pilot.danger === null ? [] : [pilot.danger.standing.state]))),
    pilots,
  }
}

function allianceOf(resolved: ResolvedPilot, corporations: LocalScanCorporation[]): LocalScanAlliance {
  const maxDanger = highest(corporations.map(corporation => corporation.maxDanger))
  return {
    allianceId: resolved.allianceId,
    allianceName: resolved.allianceName,
    pilotCount: corporations.reduce((total, corporation) => total + corporation.pilotCount, 0),
    maxScore: maxDanger === null ? null : maxDanger.score,
    maxDanger,
    unknownCount: corporations.reduce((total, corporation) => total + corporation.unknownCount, 0),
    pendingCount: corporations.reduce((total, corporation) => total + corporation.pendingCount, 0),
    standing: mostSevere(corporations.map(corporation => corporation.standing)),
    corporations: [...corporations].sort(compareGroups),
  }
}

type Rankable = { maxScore: number | null; pilotCount: number }

function compareGroups(left: Rankable, right: Rankable): number {
  if (left.maxScore !== null && right.maxScore !== null && left.maxScore !== right.maxScore) return right.maxScore - left.maxScore
  if (left.maxScore !== null && right.maxScore === null) return -1
  if (left.maxScore === null && right.maxScore !== null) return 1
  return right.pilotCount - left.pilotCount
}

function compareAlliances(left: LocalScanAlliance, right: LocalScanAlliance): number {
  if (left.allianceId === null && right.allianceId !== null) return 1
  if (left.allianceId !== null && right.allianceId === null) return -1
  return compareGroups(left, right)
}

export function aggregateLocal(
  names: readonly string[],
  resolvedPilots: readonly ResolvedPilot[],
  dangers: ReadonlyMap<number, PilotSummary>,
): LocalScan {
  const resolvedByName = new Map(resolvedPilots.map(pilot => [nameKey(pilot.name), pilot]))
  const unresolvedNames: string[] = []
  const pilotsByCorporation = new Map<number, { resolved: ResolvedPilot; pilots: LocalScanPilot[] }>()

  for (const name of names) {
    const resolved = resolvedByName.get(nameKey(name))
    if (resolved === undefined) {
      unresolvedNames.push(name)
      continue
    }
    const entry = pilotsByCorporation.get(resolved.corporationId) ?? { resolved, pilots: [] }
    entry.pilots.push({ name: resolved.name, characterId: resolved.characterId, danger: dangers.get(resolved.characterId) ?? null })
    pilotsByCorporation.set(resolved.corporationId, entry)
  }

  const corporationsByAlliance = new Map<number | null, { resolved: ResolvedPilot; corporations: LocalScanCorporation[] }>()
  for (const { resolved, pilots } of pilotsByCorporation.values()) {
    const entry = corporationsByAlliance.get(resolved.allianceId) ?? { resolved, corporations: [] }
    entry.corporations.push(corporationOf(resolved, pilots))
    corporationsByAlliance.set(resolved.allianceId, entry)
  }

  const alliances = [...corporationsByAlliance.values()]
    .map(({ resolved, corporations }) => allianceOf(resolved, corporations))
    .sort(compareAlliances)

  const unknownInGroups = alliances.reduce((total, alliance) => total + alliance.unknownCount, 0)
  return {
    alliances,
    unresolvedNames,
    pilotCount: names.length,
    unknownCount: unknownInGroups + unresolvedNames.length,
    pendingCount: alliances.reduce((total, alliance) => total + alliance.pendingCount, 0),
  }
}
