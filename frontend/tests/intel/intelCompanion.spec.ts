import { bridgesInRange, characterThreatDistances, compactHeadline } from '@/intel/intelCompanion'
import type { IntelBridge, IntelRouteData, IntelRoutePath, OwnCharacter } from '@/types/intel'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from './chatLogFixtures'
import { NOW_MS, SECOND_MS, reportOf } from './intelFixtures'

function bridgeOf(structureId: number, jumpsFromOrigin: number | null, stale: boolean): IntelBridge {
  return {
    structureId,
    name: `Ansiblex ${structureId}`,
    source: { solarSystemId: 30001, solarSystemName: 'K7-MDS', regionName: null },
    destination: { solarSystemId: 30003, solarSystemName: 'MJ-5F9', regionName: null },
    lastSeenAt: null,
    stale,
    jumpsFromOrigin,
  }
}

function characterOf(eveCharacterId: number, solarSystemId: number | null): OwnCharacter {
  return { eveCharacterId, name: `Pilot ${eveCharacterId}`, isMain: false, solarSystemId, solarSystemName: null, online: null }
}

function pathOf(jumps: number): IntelRoutePath {
  return { jumps, viaAnsiblexGate: false, systems: [] }
}

describe('intel companion bridges in range', () => {
  it('keeps the bridges whose origin distance is not null and within the range, stale ones included and flagged, in their order', () => {
    const bridges = [
      bridgeOf(1_001, 3, true),
      bridgeOf(1_002, 4, false),
      bridgeOf(1_003, null, false),
      bridgeOf(1_004, 0, false),
      bridgeOf(1_005, 1, false),
    ]

    expect(bridgesInRange(bridges, 3).map(bridge => [bridge.structureId, bridge.stale])).toEqual([
      [1_001, true],
      [1_004, false],
      [1_005, false],
    ])
    expect(bridgesInRange(bridges, 2).map(bridge => bridge.structureId)).toEqual([1_004, 1_005])
    expect(bridgesInRange([], 8)).toEqual([])
  })
})

describe('intel companion character threat distances', () => {
  it('gives the shortest route jumps, zero in the threat system itself and null when the position or the route is unknown', () => {
    const farPilot = characterOf(2_119_100_001, 30003)
    const inThreatSystem = characterOf(2_119_100_002, 30001)
    const withoutLocation = characterOf(2_119_100_003, null)
    const withoutRoute = characterOf(2_119_100_004, 30002)
    const withoutShortest = characterOf(2_119_100_005, 30004)
    const routes = new Map<number, IntelRouteData>([
      [2_119_100_001, { id: 'route', shortest: pathOf(7), retained: pathOf(9) }],
      [2_119_100_005, { id: 'route', shortest: null, retained: null }],
    ])

    expect(characterThreatDistances([farPilot, inThreatSystem, withoutLocation, withoutRoute, withoutShortest], 30001, routes)).toEqual([
      { character: farPilot, jumps: 7 },
      { character: inThreatSystem, jumps: 0 },
      { character: withoutLocation, jumps: null },
      { character: withoutRoute, jumps: null },
      { character: withoutShortest, jumps: null },
    ])
    expect(characterThreatDistances([farPilot], null, routes)).toEqual([{ character: farPilot, jumps: null }])
    expect(characterThreatDistances([], 30001, routes)).toEqual([])
  })
})

describe('intel companion compact headline', () => {
  it('writes the jumps, the system, the hostile count and the age as minutes and seconds, a question mark for unknown jumps or count and nothing without a threat', () => {
    const inRange = { report: reportOf(K7_MDS, 65 * SECOND_MS, { hostileCount: 4 }), jumps: 2 }
    const inSameSystem = { report: reportOf(ZERO_P_F3K, 9 * SECOND_MS, { hostileCount: 11 }), jumps: 0 }

    expect(compactHeadline(inRange, NOW_MS)).toBe('2 · K7-MDS · 4 · 1:05')
    expect(compactHeadline(inSameSystem, NOW_MS)).toBe('0 · 0P-F3K · 11 · 0:09')

    const unknown = { report: reportOf(MJ_5F9, 125 * SECOND_MS, { hostileCount: null }), jumps: null }

    expect(compactHeadline(unknown, NOW_MS)).toBe('? · MJ-5F9 · ? · 2:05')
    expect(compactHeadline(null, NOW_MS)).toBeNull()
  })
})
