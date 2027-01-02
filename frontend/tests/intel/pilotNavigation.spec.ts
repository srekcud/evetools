import { nextPilotId, pilotPosition } from '@/intel/pilotNavigation'

describe('pilot navigation', () => {
  const ids = [9003, 9001, 9002]

  it('numbers the selected pilot from one in the order of the list', () => {
    expect(pilotPosition(ids, 9003)).toEqual({ index: 1, total: 3 })
    expect(pilotPosition(ids, 9002)).toEqual({ index: 3, total: 3 })
  })

  it('has no position without a selection or for a pilot outside the list', () => {
    expect(pilotPosition(ids, null)).toBeNull()
    expect(pilotPosition(ids, 1234)).toBeNull()
  })

  it('moves to the next pilot and wraps from the last one to the first', () => {
    expect(nextPilotId(ids, 9003)).toBe(9001)
    expect(nextPilotId(ids, 9002)).toBe(9003)
  })

  it('stays on the only pilot of the list', () => {
    expect(nextPilotId([9001], 9001)).toBe(9001)
  })

  it('has no next pilot without a selection or for a pilot outside the list', () => {
    expect(nextPilotId(ids, null)).toBeNull()
    expect(nextPilotId(ids, 1234)).toBeNull()
  })
})
