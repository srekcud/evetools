import { SHIP_TRACKING_WINDOW_MS, MAX_SHIP_LEGS, reportFleet, shipTrail, systemFleet, trackedShips } from '@/intel/shipSightings'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from './chatLogFixtures'
import { MINUTE_MS, NOW_MS, SECOND_MS, reportOf } from './intelFixtures'

const FOUR_M_HGL = { id: 30005, name: '4M-HGL' }

describe('report fleet', () => {
  it('counts the pilots attached to each ship with a floor of one, sorts by count then name, and is empty for a clear or a shipless report', () => {
    const attached = reportOf(K7_MDS, MINUTE_MS, {
      ships: ['Loki', 'Sabre'],
      pilotShips: [
        { pilot: 'Ines Valk', ships: ['Sabre'] },
        { pilot: 'Bram Oto', ships: ['Sabre'] },
        { pilot: 'Cara Denn', ships: ['Loki'] },
      ],
    })
    const unattached = reportOf(MJ_5F9, MINUTE_MS, { ships: ['Huginn', 'Heron'], pilotShips: [] })

    expect(reportFleet(attached)).toEqual([{ ship: 'Sabre', count: 2 }, { ship: 'Loki', count: 1 }])
    expect(reportFleet(unattached)).toEqual([{ ship: 'Heron', count: 1 }, { ship: 'Huginn', count: 1 }])
    expect(reportFleet(reportOf(K7_MDS, MINUTE_MS, { status: 'clear', ships: ['Sabre'] }))).toEqual([])
    expect(reportFleet(reportOf(K7_MDS, MINUTE_MS))).toEqual([])
  })
})

describe('system fleet', () => {
  it('keeps the largest count of a type instead of adding repeated groups, dated at the most recent report that cites it', () => {
    const twoSabres = reportOf(K7_MDS, 42 * SECOND_MS, {
      ships: ['Sabre'],
      pilotShips: [
        { pilot: 'Ines Valk', ships: ['Sabre'] },
        { pilot: 'Bram Oto', ships: ['Sabre'] },
      ],
    })
    const sabreAndLoki = reportOf(K7_MDS, 3 * MINUTE_MS, { ships: ['Sabre', 'Loki'] })
    const otherSystem = reportOf(MJ_5F9, 1 * MINUTE_MS, { ships: ['Heron'] })

    expect(systemFleet([twoSabres, sabreAndLoki, otherSystem], K7_MDS.id, NOW_MS)).toEqual([
      { ship: 'Sabre', count: 2, at: NOW_MS - 42 * SECOND_MS },
      { ship: 'Loki', count: 1, at: NOW_MS - 3 * MINUTE_MS },
    ])
  })

  it('is empty once a later clear retires the hostile report, and for a hostile report of 16 minutes', () => {
    const hostileThenCleared = reportOf(ZERO_P_F3K, 5 * MINUTE_MS, { ships: ['Huginn'] })
    const clearAfter = reportOf(ZERO_P_F3K, 1 * MINUTE_MS, { status: 'clear' })
    const stale = reportOf(MJ_5F9, 16 * MINUTE_MS, { ships: ['Heron'] })

    expect(systemFleet([hostileThenCleared, clearAfter, stale], ZERO_P_F3K.id, NOW_MS)).toEqual([])
    expect(systemFleet([hostileThenCleared, clearAfter, stale], MJ_5F9.id, NOW_MS)).toEqual([])
  })
})

describe('tracked ships', () => {
  it('follows a ship from one system to the next with the silent gap between the two legs, whatever the order of the reports', () => {
    const atFourM = reportOf(FOUR_M_HGL, 12 * MINUTE_MS + 30 * SECOND_MS, {
      ships: ['Sabre'],
      pilotShips: [{ pilot: 'Rico Hale', ships: ['Sabre'] }],
    })
    const atK7 = reportOf(K7_MDS, 42 * SECOND_MS, { ships: ['Sabre'] })

    expect(trackedShips([atK7, atFourM], NOW_MS)).toEqual([
      {
        ship: 'Sabre',
        count: 1,
        lastAt: NOW_MS - 42 * SECOND_MS,
        lastSystem: K7_MDS,
        legs: [
          { system: FOUR_M_HGL, firstAt: atFourM.at, lastAt: atFourM.at, count: 1, pilots: ['Rico Hale'], gapSeconds: null },
          { system: K7_MDS, firstAt: atK7.at, lastAt: atK7.at, count: 1, pilots: [], gapSeconds: 708 },
        ],
      },
    ])
  })

  it('merges consecutive sightings in one system into a single leg with the largest count and the pilots in order of appearance, and opens a new leg on a return', () => {
    const first = reportOf(K7_MDS, 9 * MINUTE_MS, { ships: ['Loki'], pilotShips: [{ pilot: 'Ines Valk', ships: ['Loki'] }] })
    const second = reportOf(K7_MDS, 5 * MINUTE_MS, {
      ships: ['Loki'],
      pilotShips: [
        { pilot: 'Ines Valk', ships: ['Loki'] },
        { pilot: 'Bram Oto', ships: ['Loki'] },
      ],
    })
    const third = reportOf(K7_MDS, 1 * MINUTE_MS, { ships: ['Loki'] })

    const [single] = trackedShips([first, second, third], NOW_MS)
    expect(single.legs).toEqual([
      { system: K7_MDS, firstAt: first.at, lastAt: third.at, count: 2, pilots: ['Ines Valk', 'Bram Oto'], gapSeconds: null },
    ])
    expect(single.count).toBe(2)

    const away = reportOf(MJ_5F9, 4 * MINUTE_MS, { ships: ['Loki'] })
    const back = reportOf(K7_MDS, 2 * MINUTE_MS, { ships: ['Loki'] })
    const [returning] = trackedShips([reportOf(K7_MDS, 7 * MINUTE_MS, { ships: ['Loki'] }), away, back], NOW_MS)

    expect(returning.legs.map(leg => leg.system)).toEqual([K7_MDS, MJ_5F9, K7_MDS])
    expect(shipTrail(returning)).toEqual([
      { order: 1, system: K7_MDS },
      { order: 2, system: MJ_5F9 },
      { order: 3, system: K7_MDS },
    ])
  })

  it('keeps only the ten most recent legs of a ship that moved twelve times', () => {
    const moves = Array.from({ length: 12 }, (_, index) =>
      reportOf(index % 2 === 0 ? K7_MDS : MJ_5F9, (115 - index * 10) * MINUTE_MS, { ships: ['Heron'] }))

    const [heron] = trackedShips(moves, NOW_MS)

    expect(MAX_SHIP_LEGS).toBe(10)
    expect(heron.legs).toHaveLength(10)
    expect(heron.legs[0].firstAt).toBe(NOW_MS - 95 * MINUTE_MS)
    expect(heron.legs[9].lastAt).toBe(NOW_MS - 5 * MINUTE_MS)
    expect(shipTrail(heron).map(step => step.order)).toEqual([1, 2, 3, 4, 5, 6, 7, 8, 9, 10])
  })

  it('treats two spellings as one ship shown as the most recent spelling', () => {
    const older = reportOf(K7_MDS, 10 * MINUTE_MS, { ships: ['Sabre'] })
    const newer = reportOf(K7_MDS, 2 * MINUTE_MS, { ships: ['sabre'] })
    const olderLower = reportOf(MJ_5F9, 8 * MINUTE_MS, { ships: ['huginn'] })
    const newerUpper = reportOf(MJ_5F9, 3 * MINUTE_MS, { ships: ['Huginn'] })

    const tracked = trackedShips([older, newer, olderLower, newerUpper], NOW_MS)

    expect(tracked.map(entry => entry.ship)).toEqual(['sabre', 'Huginn'])
    expect(tracked.map(entry => entry.legs.length)).toEqual([1, 1])
  })

  it('includes a sighting of 1 h 59, excludes one of 2 h 01, and ignores clear and shipless reports or no report at all', () => {
    const inWindow = reportOf(K7_MDS, 119 * MINUTE_MS, { ships: ['Loki'] })
    const outOfWindow = reportOf(MJ_5F9, 121 * MINUTE_MS, { ships: ['Sabre'] })
    const clearWithShip = reportOf(ZERO_P_F3K, 1 * MINUTE_MS, { status: 'clear', ships: ['Heron'] })
    const hostileWithoutShip = reportOf(ZERO_P_F3K, 3 * MINUTE_MS)

    const tracked = trackedShips([inWindow, outOfWindow, clearWithShip, hostileWithoutShip], NOW_MS)

    expect(SHIP_TRACKING_WINDOW_MS).toBe(120 * MINUTE_MS)
    expect(tracked.map(entry => [entry.ship, entry.lastSystem, entry.lastAt])).toEqual([['Loki', K7_MDS, NOW_MS - 119 * MINUTE_MS]])
    expect(trackedShips([], NOW_MS)).toEqual([])
  })
})
