import type { ResolvedPilot } from '@/intel/pilotRows'
import { reportDanger, reportPilotIds } from '@/intel/reportDanger'
import { K7_MDS } from './chatLogFixtures'
import { MINUTE_MS, reportOf } from './intelFixtures'
import { pendingSummaryOf, summaryOf, unknownSummaryOf } from './pilotDangerFixtures'

const PILOTS: ResolvedPilot[] = [
  { name: 'Aria Voss', characterId: 9001, corporationId: 2001, corporationName: 'Hollow Order', allianceId: null, allianceName: null },
  { name: 'Brek Tarn', characterId: 9002, corporationId: 2001, corporationName: 'Hollow Order', allianceId: null, allianceName: null },
]

function report(names: string[], status: 'hostile' | 'clear' = 'hostile') {
  return reportOf(K7_MDS, MINUTE_MS, { pilots: names, status })
}

describe('report danger', () => {
  it('shows nothing for a clear report', () => {
    expect(reportDanger(report(['Aria Voss'], 'clear'), PILOTS, new Map([[9001, summaryOf(9001)]]))).toBeNull()
  })

  it('takes the danger of the most dangerous named pilot and points at that pilot', () => {
    const dangers = new Map([[9001, summaryOf(9001, { score: 20, level: 'low' })], [9002, summaryOf(9002, { score: 90, level: 'high' })]])

    const result = reportDanger(report(['Aria Voss', 'Brek Tarn']), PILOTS, dangers)

    expect(result?.characterId).toBe(9002)
    expect(result?.danger?.score).toBe(90)
  })

  it('ignores the pilots of other reports', () => {
    const dangers = new Map([[9001, summaryOf(9001, { score: 20 })], [9002, summaryOf(9002, { score: 90 })]])

    expect(reportDanger(report(['Aria Voss']), PILOTS, dangers)?.characterId).toBe(9001)
  })

  it('shows a pending reading while a named pilot has no danger yet', () => {
    const result = reportDanger(report(['Aria Voss']), PILOTS, new Map())

    expect(result?.danger?.state).toBe('pending')
    expect(result?.characterId).toBeNull()
  })

  it('shows a pending reading while a danger is being loaded', () => {
    expect(reportDanger(report(['Aria Voss']), PILOTS, new Map([[9001, pendingSummaryOf(9001)]]))?.danger?.state).toBe('pending')
  })

  it('is unknown when every named pilot has an unknown danger', () => {
    const result = reportDanger(report(['Aria Voss']), PILOTS, new Map([[9001, unknownSummaryOf(9001)]]))

    expect(result).toEqual({ danger: null, characterId: null })
  })

  it('keeps the unavailable reading so the retry delay can be shown', () => {
    const unavailable = summaryOf(9001, { state: 'unavailable', score: null, level: null })

    expect(reportDanger(report(['Aria Voss']), PILOTS, new Map([[9001, unavailable]]))?.danger?.state).toBe('unavailable')
  })

  it('is unknown, not clickable, for a report without named pilots', () => {
    expect(reportDanger(report([]), PILOTS, new Map())).toEqual({ danger: null, characterId: null })
  })

  it('lists the character ids of the resolved pilots of a report', () => {
    expect(reportPilotIds(report(['Brek Tarn', 'Nobody']), PILOTS)).toEqual([9002])
  })
})
