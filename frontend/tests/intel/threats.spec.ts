import { latestClearedThreat, nearestThreat, nearestThreatFromCharacters, systemsToAvoid } from '@/intel/threats'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from './chatLogFixtures'
import { HOUR_MS, MINUTE_MS, NOW_MS, SECOND_MS, reportOf } from './intelFixtures'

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

describe('clear reports', () => {
  it('removes the earlier hostile reports of a system from the threat and moves to the next one, or to none', () => {
    const hostileK7 = reportOf(K7_MDS, 5 * MINUTE_MS)
    const clearK7 = reportOf(K7_MDS, 1 * MINUTE_MS, { status: 'clear' })
    const hostileMj = reportOf(MJ_5F9, 8 * MINUTE_MS)
    const jumps = new Map([[30001, 1], [30003, 4]])

    expect(nearestThreat([hostileK7, clearK7, hostileMj], jumps, NOW_MS)).toEqual({ report: hostileMj, jumps: 4 })
    expect(nearestThreat([hostileK7, clearK7], jumps, NOW_MS)).toBeNull()
  })

  it('keeps a hostile report posted after the clear of its system', () => {
    const clearK7 = reportOf(K7_MDS, 6 * MINUTE_MS, { status: 'clear' })
    const hostileAfterClear = reportOf(K7_MDS, 2 * MINUTE_MS)

    expect(nearestThreat([clearK7, hostileAfterClear], new Map([[30001, 1]]), NOW_MS)).toEqual({ report: hostileAfterClear, jumps: 1 })
    expect(systemsToAvoid([clearK7, hostileAfterClear], NOW_MS, [])).toEqual([30001])
  })

  it('only clears the system it names', () => {
    const clearOther = reportOf(MJ_5F9, 1 * MINUTE_MS, { status: 'clear' })
    const hostileK7 = reportOf(K7_MDS, 4 * MINUTE_MS)

    expect(nearestThreat([hostileK7, clearOther], new Map([[30001, 2]]), NOW_MS)).toEqual({ report: hostileK7, jumps: 2 })
  })

  it('does not avoid a cleared system but keeps the manually avoided ones', () => {
    const reports = [reportOf(K7_MDS, 5 * MINUTE_MS), reportOf(K7_MDS, 1 * MINUTE_MS, { status: 'clear' }), reportOf(MJ_5F9, 3 * MINUTE_MS)]

    expect(systemsToAvoid(reports, NOW_MS, [30001])).toEqual([30001, 30003].sort((left, right) => left - right))
    expect(systemsToAvoid(reports.slice(0, 2), NOW_MS, [])).toEqual([])
  })
})

describe('latest cleared threat', () => {
  it('names the most recent clear report that removed a fresh hostile report', () => {
    const olderClear = reportOf(K7_MDS, 3 * MINUTE_MS, { status: 'clear' })
    const newerClear = reportOf(MJ_5F9, 30 * SECOND_MS, { status: 'clear' })
    const reports = [reportOf(K7_MDS, 6 * MINUTE_MS), olderClear, reportOf(MJ_5F9, 4 * MINUTE_MS), newerClear]

    expect(latestClearedThreat(reports, NOW_MS)).toBe(newerClear)
  })

  it('is null when the clear report follows no fresh hostile report, or when a hostile report came after it', () => {
    const lonelyClear = reportOf(K7_MDS, 1 * MINUTE_MS, { status: 'clear' })
    const staleHostile = reportOf(K7_MDS, 20 * MINUTE_MS)
    const clearThenHostile = [reportOf(MJ_5F9, 5 * MINUTE_MS, { status: 'clear' }), reportOf(MJ_5F9, 2 * MINUTE_MS)]

    expect(latestClearedThreat([lonelyClear], NOW_MS)).toBeNull()
    expect(latestClearedThreat([staleHostile, lonelyClear], NOW_MS)).toBeNull()
    expect(latestClearedThreat(clearThenHostile, NOW_MS)).toBeNull()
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

describe('nearest threat from the own characters', () => {
  const hostileK7 = reportOf(K7_MDS, 2 * MINUTE_MS)
  const hostileMj = reportOf(MJ_5F9, 1 * MINUTE_MS)

  it('counts the jumps from the own character nearest to the threat and names it', () => {
    const selected = { name: 'Kael Morrow', jumpsBySolarSystemId: new Map([[30001, 4], [30003, 6]]) }
    const alt = { name: 'Kael Morrow II', jumpsBySolarSystemId: new Map([[30001, 1], [30003, 7]]) }

    expect(nearestThreatFromCharacters([hostileK7], [selected, alt], NOW_MS)).toEqual({ report: hostileK7, jumps: 1, characterName: 'Kael Morrow II' })
    expect(nearestThreatFromCharacters([hostileK7, hostileMj], [selected, alt], NOW_MS)).toEqual({ report: hostileK7, jumps: 1, characterName: 'Kael Morrow II' })
  })

  it('keeps the first character on a tie and does not name the character when only one is located', () => {
    const first = { name: 'Kael Morrow', jumpsBySolarSystemId: new Map([[30001, 2]]) }
    const second = { name: 'Kael Morrow II', jumpsBySolarSystemId: new Map([[30001, 2]]) }

    expect(nearestThreatFromCharacters([hostileK7], [first, second], NOW_MS)).toEqual({ report: hostileK7, jumps: 2, characterName: 'Kael Morrow' })
    expect(nearestThreatFromCharacters([hostileK7], [first], NOW_MS)).toEqual({ report: hostileK7, jumps: 2, characterName: null })
  })

  it('carries the approach system of the origin that reaches the threat, and none when that origin does not know it', () => {
    const near = { name: 'Kael Morrow', jumpsBySolarSystemId: new Map([[30001, 2]]), approachNamesBySolarSystemId: new Map([[30001, '4M-HGL']]) }
    const far = { name: 'Kael Morrow II', jumpsBySolarSystemId: new Map([[30001, 6]]), approachNamesBySolarSystemId: new Map([[30001, 'AM-4GT']]) }
    const withoutApproach = { name: 'Kael Morrow III', jumpsBySolarSystemId: new Map([[30001, 1]]), approachNamesBySolarSystemId: new Map<number, string>() }

    expect(nearestThreatFromCharacters([hostileK7], [far, near], NOW_MS)).toEqual({ report: hostileK7, jumps: 2, characterName: 'Kael Morrow', viaSystemName: '4M-HGL' })
    expect(nearestThreatFromCharacters([hostileK7], [near, withoutApproach], NOW_MS)?.viaSystemName).toBeUndefined()
  })

  it('ignores a character that does not reach the threat and reports unknown jumps without a name when none does', () => {
    const blind = { name: 'Kael Morrow', jumpsBySolarSystemId: new Map<number, number>() }
    const sighted = { name: 'Kael Morrow II', jumpsBySolarSystemId: new Map([[30001, 5]]) }

    expect(nearestThreatFromCharacters([hostileK7], [blind, sighted], NOW_MS)).toEqual({ report: hostileK7, jumps: 5, characterName: 'Kael Morrow II' })
    expect(nearestThreatFromCharacters([hostileK7], [blind, { ...blind, name: 'Kael Morrow II' }], NOW_MS)).toEqual({ report: hostileK7, jumps: null, characterName: null })
    expect(nearestThreatFromCharacters([hostileK7], [], NOW_MS)).toEqual({ report: hostileK7, jumps: null, characterName: null })
    expect(nearestThreatFromCharacters([], [sighted], NOW_MS)).toBeNull()
  })
})
