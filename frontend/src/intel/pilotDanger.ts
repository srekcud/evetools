import type { PilotProfile } from '@/intel/pilotProfile'

export type PilotDangerState = 'ready' | 'unknown' | 'pending' | 'unavailable'
export type PilotDangerLevel = 'high' | 'medium' | 'low'
export type PilotStandingState = 'red' | 'neutral' | 'blue' | 'unknown'
export type PilotStandingSource = 'character' | 'corporation' | 'alliance'
export type PilotStandingReason = 'no_main_character' | 'scope_missing' | 'forbidden' | 'unavailable' | 'no_standing'
export type PilotHint = 'interdictor' | 'gate_camp'
export type PilotHotdropHint = 'cyno' | 'covert_cyno' | 'black_ops' | 'capital'

export type PilotStanding = {
  state: PilotStandingState
  value: number | null
  source: PilotStandingSource | null
  reason: PilotStandingReason | null
}

export type PilotSummary = {
  characterId: number
  state: PilotDangerState
  score: number | null
  level: PilotDangerLevel | null
  shipsDestroyed: number | null
  shipsLost: number | null
  standing: PilotStanding
}

export type DangerReading = Pick<PilotSummary, 'state' | 'score' | 'level'>

export type PilotCardShip = {
  shipTypeId: number
  shipName: string
  groupName: string
  kills: number
}

export type PilotHotdrop = {
  state: 'ready' | 'unknown' | 'unavailable'
  retryAfterSeconds: number | null
  hints: PilotHotdropHint[]
  unknownHints: PilotHotdropHint[]
}

export type PilotCombatSystem = {
  solarSystemId: number
  solarSystemName: string | null
  kills: number
}

export type PilotCombatShip = {
  shipTypeId: number
  shipName: string | null
  kills: number
}

export type PilotCombat = {
  state: 'ready' | 'unknown' | 'unavailable'
  retryAfterSeconds: number | null
  killCount: number | null
  soloPercentage: number | null
  averageGangSize: number | null
  hourlyKills: number[]
  systems: PilotCombatSystem[]
  ships: PilotCombatShip[]
}

export type PilotCard = {
  characterId: number
  name: string
  corporation: { id: number; name: string }
  alliance: { id: number; name: string } | null
  standing: PilotStanding
  profile: PilotProfile
  zkillboard: {
    state: 'ready' | 'unknown' | 'unavailable'
    retryAfterSeconds: number | null
    score: number | null
    level: PilotDangerLevel | null
    shipsDestroyed: number | null
    shipsLost: number | null
    recentKills: number
    topShips: PilotCardShip[]
    hints: PilotHint[]
    hotdrop: PilotHotdrop
    combat: PilotCombat
    url: string
  }
}

export type ReadyDanger = { score: number; level: PilotDangerLevel }

const LEVEL_TEXT_CLASS = {
  high: 'text-red-400',
  medium: 'text-amber-400',
  low: 'text-slate-400',
} as const satisfies Record<PilotDangerLevel, string>

const LEVEL_BAR_CLASS = {
  high: 'bg-red-400',
  medium: 'bg-amber-400',
  low: 'bg-slate-400',
} as const satisfies Record<PilotDangerLevel, string>

const NO_NOTE_TEXT_CLASS = 'text-slate-500'
const NO_NOTE_BAR_CLASS = 'bg-slate-500'

export const STANDING_PILL_CLASS = {
  red: 'bg-red-400/10 text-red-400',
  neutral: 'bg-slate-400/10 text-slate-400',
  blue: 'bg-blue-400/10 text-blue-400',
  unknown: 'bg-slate-500/15 text-slate-500',
} as const satisfies Record<PilotStandingState, string>

export function readyDanger(reading: DangerReading): ReadyDanger | null {
  if (reading.state !== 'ready' || reading.score === null || reading.level === null) return null
  return { score: reading.score, level: reading.level }
}

export function dangerLevelClass(reading: DangerReading): string {
  const ready = readyDanger(reading)
  return ready === null ? NO_NOTE_TEXT_CLASS : LEVEL_TEXT_CLASS[ready.level]
}

export function dangerBarClass(reading: DangerReading): string {
  const ready = readyDanger(reading)
  return ready === null ? NO_NOTE_BAR_CLASS : LEVEL_BAR_CLASS[ready.level]
}

export function compareByDanger(left: PilotSummary, right: PilotSummary): number {
  const leftReady = readyDanger(left)
  const rightReady = readyDanger(right)
  if (leftReady !== null && rightReady !== null && leftReady.score !== rightReady.score) return rightReady.score - leftReady.score
  if (leftReady !== null && rightReady === null) return -1
  if (leftReady === null && rightReady !== null) return 1
  return left.characterId - right.characterId
}

export function idsToLoad(characterIds: readonly number[], dangers: ReadonlyMap<number, PilotSummary>): number[] {
  const wanted = characterIds.filter(characterId => {
    const summary = dangers.get(characterId)
    return summary === undefined || (summary.state !== 'ready' && summary.state !== 'unknown')
  })
  return [...new Set(wanted)]
}

type WithCharacterId = { characterId: number | null }

function readyScoreOf(row: WithCharacterId, dangers: ReadonlyMap<number, PilotSummary>): number | null {
  if (row.characterId === null) return null
  const summary = dangers.get(row.characterId)
  return summary === undefined ? null : (readyDanger(summary)?.score ?? null)
}

export function hasReadyDanger(rows: readonly WithCharacterId[], dangers: ReadonlyMap<number, PilotSummary>): boolean {
  return rows.some(row => readyScoreOf(row, dangers) !== null)
}

export function rowsByDanger<Row extends WithCharacterId>(rows: readonly Row[], dangers: ReadonlyMap<number, PilotSummary>): Row[] {
  if (!hasReadyDanger(rows, dangers)) return [...rows]
  return [...rows].sort((left, right) => {
    const leftScore = readyScoreOf(left, dangers)
    const rightScore = readyScoreOf(right, dangers)
    if (leftScore !== null && rightScore !== null) return rightScore - leftScore
    if (leftScore !== null) return -1
    return rightScore === null ? 0 : 1
  })
}

export function highestDanger(characterIds: readonly number[], dangers: ReadonlyMap<number, PilotSummary>): PilotSummary | null {
  const ready = characterIds.flatMap(characterId => {
    const summary = dangers.get(characterId)
    return summary !== undefined && readyDanger(summary) !== null ? [summary] : []
  })
  return ready.length === 0 ? null : [...ready].sort(compareByDanger)[0]
}
