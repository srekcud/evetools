import { shipAliasLabel } from '@/intel/shipAliases'

export type SolarSystemRef = { id: number; name: string }

export type SystemLookup = { find: (token: string) => SolarSystemRef | null }

export type ShipLookup = { isShip: (phrase: string) => boolean; maxWords: number }

export type IntelReportStatus = 'hostile' | 'clear'

export type PilotShips = { pilot: string; ships: string[] }

export type IntelReport = {
  system: SolarSystemRef
  status: IntelReportStatus
  hostileCount: number | null
  pilots: string[]
  ships: string[]
  pilotShips: PilotShips[]
  text: string
}

const CLEAR_KEYWORDS: ReadonlySet<string> = new Set(['clr', 'clear', 'clr.', 'nv'])
const NOISE_WORDS: ReadonlySet<string> = new Set([
  'bubble',
  'gate',
  'on',
  'at',
  'the',
  'in',
  'and',
  'status',
  'red',
  'blue',
  'gang',
  'fleet',
  'spike',
  'camp',
  'dscan',
])
const EXTRA_COUNT_PATTERN = /^\+(\d+)$/
const ISOLATED_COUNT_PATTERN = /^\d{1,2}$/
const PURE_NUMBER_PATTERN = /^\d+$/
const PILOT_START_PATTERN = /^[\p{Lu}\d]/u
const SEGMENT_SEPARATOR_PATTERN = /[,;]+$/
const LEADING_SEPARATOR_PATTERN = /^[,;]+/
const SURROUNDING_PUNCTUATION_PATTERN = /^[,;:]+|[,;:]+$/g
const MAX_PILOT_NAME_LENGTH = 100
const MIN_ISOLATED_COUNT = 1
const PILOT_NAME_WORD_COUNT = 2

type Word = { value: string; endsSegment: boolean }

type TimelineEntry = { pilotRun: number } | { ship: string }

function tokenize(text: string): Word[] {
  const words: Word[] = []
  for (const rawWord of text.split(/\s+/)) {
    if (LEADING_SEPARATOR_PATTERN.test(rawWord) && words.length > 0) words[words.length - 1].endsSegment = true
    const value = rawWord.replace(LEADING_SEPARATOR_PATTERN, '').replace(SEGMENT_SEPARATOR_PATTERN, '')
    const endsSegment = SEGMENT_SEPARATOR_PATTERN.test(rawWord)
    if (value !== '') words.push({ value, endsSegment })
    else if (endsSegment && words.length > 0) words[words.length - 1].endsSegment = true
  }
  return words
}

function chunkRun(run: string[], hasExplicitSeparator: boolean): string[] {
  if (hasExplicitSeparator) return [run.join(' ')]
  const names: string[] = []
  for (let index = 0; index < run.length; index += PILOT_NAME_WORD_COUNT) {
    names.push(run.slice(index, index + PILOT_NAME_WORD_COUNT).join(' '))
  }
  return names
}

function distinctShips(ships: string[]): string[] {
  const seen = new Set<string>()
  return ships.filter(ship => {
    const key = ship.toLowerCase()
    if (seen.has(key)) return false
    seen.add(key)
    return true
  })
}

function sameName(left: string, right: string): boolean {
  return left.toLowerCase() === right.toLowerCase()
}

function pairShipsWithPilots(timeline: TimelineEntry[], namesByRun: string[][]): PilotShips[] {
  const pairs: PilotShips[] = []
  let current: PilotShips | null = null
  for (const entry of timeline) {
    if ('pilotRun' in entry) {
      const names = namesByRun[entry.pilotRun]
      if (names.length !== 1 || (current !== null && current.ships.length === 0)) return []
      const pilot = names[0]
      current = pairs.find(pair => sameName(pair.pilot, pilot)) ?? { pilot, ships: [] }
      if (!pairs.includes(current)) pairs.push(current)
    } else {
      if (current === null) return []
      if (!current.ships.some(ship => sameName(ship, entry.ship))) current.ships.push(entry.ship)
    }
  }
  return current !== null && current.ships.length === 0 ? [] : pairs
}

function shipWordCountAt(words: Word[], start: number, systemIndex: number, ships: ShipLookup): number {
  const longestPossible = Math.min(ships.maxWords, words.length - start)
  for (let wordCount = longestPossible; wordCount >= 1; wordCount--) {
    const span = words.slice(start, start + wordCount)
    const crossesSystem = systemIndex >= start && systemIndex < start + wordCount
    const crossesSegment = span.slice(0, -1).some(word => word.endsSegment)
    if (crossesSystem || crossesSegment) continue
    if (ships.isShip(span.map(word => word.value).join(' '))) return wordCount
  }
  return 0
}

function findSystemWord(words: Word[], systems: SystemLookup): { index: number; system: SolarSystemRef } | null {
  for (let index = 0; index < words.length; index++) {
    const system = systems.find(words[index].value.replace(SURROUNDING_PUNCTUATION_PATTERN, ''))
    if (system !== null) return { index, system }
  }
  return null
}

export function parseIntelText(text: string, systems: SystemLookup, ships?: ShipLookup): IntelReport | null {
  const trimmedText = text.trim()
  const words = tokenize(trimmedText)
  const systemWord = findSystemWord(words, systems)
  if (systemWord === null) return null

  const hasExplicitSeparator = words.some(word => word.endsSegment)
  const foundShips: string[] = []
  const pilotRuns: string[][] = [[]]
  const timeline: TimelineEntry[] = []
  let status: IntelReportStatus = 'hostile'
  let isolatedCount: number | null = null
  let extraCount = 0

  const closeRun = (): void => {
    if (pilotRuns[pilotRuns.length - 1].length > 0) pilotRuns.push([])
  }

  for (let index = 0; index < words.length; index++) {
    const word = words[index]
    const lowerCased = word.value.toLowerCase()
    const extra = EXTRA_COUNT_PATTERN.exec(word.value)
    const shipWordCount = ships === undefined ? 0 : shipWordCountAt(words, index, systemWord.index, ships)
    const aliasLabel = shipWordCount === 0 ? shipAliasLabel(word.value) : null
    if (index === systemWord.index) {
      closeRun()
    } else if (CLEAR_KEYWORDS.has(lowerCased)) {
      status = 'clear'
      closeRun()
    } else if (extra !== null) {
      extraCount += Number(extra[1])
      closeRun()
    } else if (ISOLATED_COUNT_PATTERN.test(word.value) && Number(word.value) >= MIN_ISOLATED_COUNT) {
      isolatedCount = Number(word.value)
      closeRun()
    } else if (shipWordCount > 0) {
      const shipName = words.slice(index, index + shipWordCount).map(shipWord => shipWord.value).join(' ')
      foundShips.push(shipName)
      timeline.push({ ship: shipName })
      index += shipWordCount - 1
      closeRun()
    } else if (aliasLabel !== null) {
      foundShips.push(aliasLabel)
      closeRun()
    } else if (
      NOISE_WORDS.has(lowerCased) ||
      PURE_NUMBER_PATTERN.test(word.value) ||
      !PILOT_START_PATTERN.test(word.value) ||
      systems.find(word.value) !== null
    ) {
      closeRun()
    } else {
      const currentRun = pilotRuns[pilotRuns.length - 1]
      if (currentRun.length === 0) timeline.push({ pilotRun: pilotRuns.length - 1 })
      currentRun.push(word.value)
      if (word.endsSegment) closeRun()
    }
  }

  const namesByRun = pilotRuns.map(run => (run.length === 0 ? [] : chunkRun(run, hasExplicitSeparator)).filter(name => name.length <= MAX_PILOT_NAME_LENGTH))
  const pilots = namesByRun.flat()
  const hasCountEvidence = isolatedCount !== null || pilots.length > 0 || extraCount > 0
  const baseCount: number = isolatedCount ?? pilots.length

  return {
    system: systemWord.system,
    status,
    hostileCount: hasCountEvidence ? baseCount + extraCount : null,
    pilots,
    ships: distinctShips(foundShips),
    pilotShips: pairShipsWithPilots(timeline, namesByRun),
    text: trimmedText,
  }
}
