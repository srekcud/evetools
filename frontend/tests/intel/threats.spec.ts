import { nearestThreat, systemsToAvoid } from '@/intel/threats'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from './chatLogFixtures'
import { HOUR_MS, MINUTE_MS, NOW_MS, reportOf } from './intelFixtures'

const AMARR_GATE = { id: 30004, name: 'AM-4GT' }

describe('nearest threat', () => {
  it('picks the nearest hostile report of less than 15 minutes, the most recent on a tie, and ignores clear and stale reports', () => {
    const farFresh = reportOf(K7_MDS, 3 * MINUTE_MS)
    const nearOlder = reportOf(MJ_5F9, 10 * MINUTE_MS)
    const nearStale = reportOf(ZERO_P_F3K, 15 * MINUTE_MS)
    const nearClear = reportOf(AMARR_GATE, 1 * MINUTE_MS, { status: 'clear' })
    const jumps = new Map([[30001, 5], [30003, 2], [30002, 0], [30004, 1]])

    expect(nearestThreat([farFresh, nearOlder, nearStale, nearClear], jumps, NOW_MS)).toEqual({ report: nearOlder, jumps: 2 })

    const tiedMoreRecent = reportOf(AMARR_GATE, 4 * MINUTE_MS)
    expect(nearestThreat([farFresh, nearOlder, tiedMoreRecent], new Map([[30001, 5], [30003, 2], [30004, 2]]), NOW_MS)).toEqual({
      report: tiedMoreRecent,
      jumps: 2,
    })
    expect(nearestThreat([nearStale, nearClear], jumps, NOW_MS)).toBeNull()
    expect(nearestThreat([], jumps, NOW_MS)).toBeNull()
  })

  it('ignores a system without known distance for the ranking and reports it with unknown jumps only when it is alone', () => {
    const known = reportOf(K7_MDS, 12 * MINUTE_MS)
    const unknownAndMoreRecent = reportOf(MJ_5F9, 1 * MINUTE_MS)

    expect(nearestThreat([unknownAndMoreRecent, known], new Map([[30001, 6]]), NOW_MS)).toEqual({ report: known, jumps: 6 })
    expect(nearestThreat([unknownAndMoreRecent], new Map([[30001, 6]]), NOW_MS)).toEqual({ report: unknownAndMoreRecent, jumps: null })
  })
})

describe('systems to avoid', () => {
  it('gathers the systems of hostile reports of less than 15 minutes with the manually avoided ones, without duplicates', () => {
    const reports = [
      reportOf(K7_MDS, 2 * MINUTE_MS),
      reportOf(K7_MDS, 9 * MINUTE_MS),
      reportOf(ZERO_P_F3K, 16 * MINUTE_MS),
      reportOf(MJ_5F9, 1 * MINUTE_MS, { status: 'clear' }),
      reportOf(AMARR_GATE, 1 * HOUR_MS),
    ]

    expect([...systemsToAvoid(reports, NOW_MS, [30002, 30001])].sort((left, right) => left - right)).toEqual([30001, 30002])
    expect(systemsToAvoid(reports, NOW_MS, [])).toEqual([30001])
    expect(systemsToAvoid([], NOW_MS, [])).toEqual([])
  })
})
