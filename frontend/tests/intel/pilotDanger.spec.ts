import { compareByDanger, dangerLevelClass, idsToLoad, type PilotSummary } from '@/intel/pilotDanger'
import { pendingSummaryOf, summaryOf, unknownSummaryOf } from './pilotDangerFixtures'

describe('pilot danger ordering', () => {
  it('sorts the highest scores first, the ready pilots before the other states, then by character id', () => {
    const pilots: PilotSummary[] = [
      pendingSummaryOf(9005),
      summaryOf(9003, { score: 41, level: 'medium' }),
      unknownSummaryOf(9001),
      summaryOf(9004, { score: 83, level: 'high' }),
      summaryOf(9002, { score: 41, level: 'medium' }),
      summaryOf(9006, { state: 'unavailable', score: null, level: null }),
    ]

    expect([...pilots].sort(compareByDanger).map(pilot => pilot.characterId)).toEqual([9004, 9002, 9003, 9001, 9005, 9006])
  })

  it('gives the three levels distinct classes and the same neutral class to every pilot without a note', () => {
    const high = dangerLevelClass(summaryOf(9001, { level: 'high' }))
    const medium = dangerLevelClass(summaryOf(9002, { level: 'medium' }))
    const low = dangerLevelClass(summaryOf(9003, { level: 'low' }))
    const neutral = dangerLevelClass(unknownSummaryOf(9004))

    expect(new Set([high, medium, low, neutral]).size).toBe(4)
    expect(dangerLevelClass(pendingSummaryOf(9005))).toBe(neutral)
    expect(dangerLevelClass(summaryOf(9006, { state: 'unavailable', score: null, level: null }))).toBe(neutral)
  })
})

describe('pilot danger ids to load', () => {
  it('keeps the ids without a ready or unknown entry, without duplicates, in their order', () => {
    const dangers = new Map<number, PilotSummary>([
      [9001, summaryOf(9001)],
      [9002, unknownSummaryOf(9002)],
      [9003, pendingSummaryOf(9003)],
      [9004, summaryOf(9004, { state: 'unavailable', score: null, level: null })],
    ])

    expect(idsToLoad([9005, 9003, 9001, 9004, 9002, 9005, 9003], dangers)).toEqual([9005, 9003, 9004])
  })
})
