export type SolarSystemRef = { id: number; name: string }

export type SystemLookup = { find: (token: string) => SolarSystemRef | null }

export type ShipLookup = { isShip: (word: string) => boolean }

export type IntelReportStatus = 'hostile' | 'clear'

export type IntelReport = {
  system: SolarSystemRef
  status: IntelReportStatus
  hostileCount: number | null
  pilots: string[]
  ships: string[]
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
    } else if (ships !== undefined && ships.isShip(word.value)) {
      foundShips.push(word.value)
      closeRun()
    } else if (
      NOISE_WORDS.has(lowerCased) ||
      PURE_NUMBER_PATTERN.test(word.value) ||
      !PILOT_START_PATTERN.test(word.value) ||
      systems.find(word.value) !== null
    ) {
      closeRun()
    } else {
      pilotRuns[pilotRuns.length - 1].push(word.value)
      if (word.endsSegment) closeRun()
    }
  }

  const pilots = pilotRuns.filter(run => run.length > 0).flatMap(run => chunkRun(run, hasExplicitSeparator)).filter(name => name.length <= MAX_PILOT_NAME_LENGTH)
  const hasCountEvidence = isolatedCount !== null || pilots.length > 0 || extraCount > 0
  const baseCount: number = isolatedCount ?? pilots.length

  return {
    system: systemWord.system,
    status,
    hostileCount: hasCountEvidence ? baseCount + extraCount : null,
    pilots,
    ships: distinctShips(foundShips),
    text: trimmedText,
  }
}
