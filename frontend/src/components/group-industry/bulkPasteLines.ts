export const MAXIMUM_MATERIAL_EFFICIENCY = 10
export const MAXIMUM_TIME_EFFICIENCY = 20
export const MINIMUM_RUNS = 1
export const MAXIMUM_RUNS = 100000
export const MINIMUM_BLUEPRINT_COPIES = 1
export const MAXIMUM_BLUEPRINT_COPIES = 100

const BULK_LINE_PATTERN = /^(.+?)(\s+)(\d+)(\s+)(\d+)(\s+)(x?\d+)(?:(\s+)(\*\d+|\[\s*\d+\s*\]|\(\s*\d+\s*\)))?$/i
const NON_DIGIT_PATTERN = /\D/g
const COPIES_STAR = '*'
const LEADING_RUNS_PREFIX = /^x/i
const LINE_BREAK_PATTERN = /\r?\n/

export type BulkLineRequest = {
  typeName: string
  meLevel: number
  teLevel: number
  runs: number
  copies: number
}

export type BulkLineRejection = 'format' | 'materialEfficiency' | 'timeEfficiency' | 'runs' | 'copies' | 'copiesSyntax'

export type BulkFaultyField = 'materialEfficiency' | 'timeEfficiency' | 'runs' | 'copies' | 'copiesSyntax'

export type BulkRejectedLine =
  | { rejection: Exclude<BulkLineRejection, 'copiesSyntax'>; faultyField?: BulkFaultyField }
  | { rejection: 'copiesSyntax'; faultyField: 'copiesSyntax'; faultyToken: string; correctedLine: string }

export type ParsedBulkLine = { request: BulkLineRequest } | BulkRejectedLine

export type BulkLineFieldName = 'item' | BulkFaultyField

export type BulkLineSegment = { field: BulkLineFieldName | null; text: string }

export function splitBulkLines(text: string): string[] {
  return text
    .split(LINE_BREAK_PATTERN)
    .map(line => line.trim())
    .filter(line => line !== '')
}

export function copiesStarOf(copiesToken: string): string {
  return `${COPIES_STAR}${copiesToken.replace(NON_DIGIT_PATTERN, '')}`
}

export function splitBulkLineFields(line: string): BulkLineSegment[] | null {
  const match = line.match(BULK_LINE_PATTERN)
  if (match === null) return null

  const [, item, itemGap, materialEfficiency, materialEfficiencyGap, timeEfficiency, timeEfficiencyGap, runs, copiesGap, copiesToken] = match
  const segments: BulkLineSegment[] = [
    { field: 'item', text: item },
    { field: null, text: itemGap },
    { field: 'materialEfficiency', text: materialEfficiency },
    { field: null, text: materialEfficiencyGap },
    { field: 'timeEfficiency', text: timeEfficiency },
    { field: null, text: timeEfficiencyGap },
    { field: 'runs', text: runs },
  ]
  if (copiesToken !== undefined) {
    segments.push(
      { field: null, text: copiesGap },
      { field: copiesToken.startsWith(COPIES_STAR) ? 'copies' : 'copiesSyntax', text: copiesToken },
    )
  }
  return segments
}

export function parseBulkLine(line: string): ParsedBulkLine {
  const match = line.match(BULK_LINE_PATTERN)
  if (match === null) return { rejection: 'format' }

  const [, item, , materialEfficiency, , timeEfficiency, , runsToken, , copiesToken] = match
  const isMisspelledCopies = copiesToken !== undefined && !copiesToken.startsWith(COPIES_STAR)
  const request: BulkLineRequest = {
    typeName: item.trim(),
    meLevel: parseInt(materialEfficiency, 10),
    teLevel: parseInt(timeEfficiency, 10),
    runs: parseInt(runsToken.replace(LEADING_RUNS_PREFIX, ''), 10),
    copies: copiesToken === undefined || isMisspelledCopies
      ? MINIMUM_BLUEPRINT_COPIES
      : parseInt(copiesToken.slice(COPIES_STAR.length), 10),
  }

  if (request.meLevel > MAXIMUM_MATERIAL_EFFICIENCY) return { rejection: 'materialEfficiency', faultyField: 'materialEfficiency' }
  if (request.teLevel > MAXIMUM_TIME_EFFICIENCY) return { rejection: 'timeEfficiency', faultyField: 'timeEfficiency' }
  if (request.runs < MINIMUM_RUNS || request.runs > MAXIMUM_RUNS) return { rejection: 'runs', faultyField: 'runs' }
  if (isMisspelledCopies) {
    const correctedLine = [item, materialEfficiency, timeEfficiency, runsToken, copiesStarOf(copiesToken)].join(' ')
    return { rejection: 'copiesSyntax', faultyField: 'copiesSyntax', faultyToken: copiesToken, correctedLine }
  }
  if (request.copies < MINIMUM_BLUEPRINT_COPIES || request.copies > MAXIMUM_BLUEPRINT_COPIES) return { rejection: 'copies', faultyField: 'copies' }

  return { request }
}
