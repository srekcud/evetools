import { isWithinSoundThreshold, threatAlertKey } from '@/intel/threatAlert'
import type { NearestThreat } from '@/intel/threats'
import { K7_MDS, ZERO_P_F3K } from './chatLogFixtures'
import { MINUTE_MS, reportOf } from './intelFixtures'

function threatAt(jumps: number | null): NearestThreat {
  return { report: reportOf(K7_MDS, MINUTE_MS), jumps }
}

describe('isWithinSoundThreshold', () => {
  it.each([
    { label: 'below the threshold', jumps: 2, expected: true },
    { label: 'exactly on the threshold', jumps: 3, expected: true },
    { label: 'one jump beyond the threshold', jumps: 4, expected: false },
    { label: 'at an unknown distance', jumps: null, expected: false },
  ])('is $expected for a threat $label', ({ jumps, expected }) => {
    expect(isWithinSoundThreshold(threatAt(jumps), 3)).toBe(expected)
  })

  it('is false without a threat', () => {
    expect(isWithinSoundThreshold(null, 3)).toBe(false)
  })
})

describe('threatAlertKey', () => {
  it('differs between two reports of the same system', () => {
    const first = { report: reportOf(K7_MDS, 5 * MINUTE_MS), jumps: 2 }
    const second = { report: reportOf(K7_MDS, MINUTE_MS), jumps: 2 }

    expect(threatAlertKey(first)).not.toBe(threatAlertKey(second))
  })

  it('differs between two systems reported at the same time', () => {
    const first = { report: reportOf(K7_MDS, MINUTE_MS), jumps: 2 }
    const second = { report: reportOf(ZERO_P_F3K, MINUTE_MS), jumps: 2 }

    expect(threatAlertKey(first)).not.toBe(threatAlertKey(second))
  })

  it('is stable for the same report', () => {
    expect(threatAlertKey(threatAt(2))).toBe(threatAlertKey(threatAt(5)))
  })
})
