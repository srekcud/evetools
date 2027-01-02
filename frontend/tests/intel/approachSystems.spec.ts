import { approachSystemNames } from '@/intel/jumpDistances'
import type { IntelMapData } from '@/types/intel'

function systemOf(solarSystemId: number, solarSystemName: string, jumps: number): IntelMapData['systems'][number] {
  return { solarSystemId, solarSystemName, jumps, regionId: 1, regionName: 'Aldarin', security: 0.5, x: null, x2d: null, y2d: null, z: null }
}

function linkOf(fromSolarSystemId: number, toSolarSystemId: number, viaAnsiblex = false): IntelMapData['links'][number] {
  return { fromSolarSystemId, toSolarSystemId, viaAnsiblex }
}

function mapOf(systems: IntelMapData['systems'], links: IntelMapData['links']): IntelMapData {
  return { id: 'map', systems, links }
}

const LINE = mapOf(
  [systemOf(1, 'Q2F-9X', 0), systemOf(2, '4M-HGL', 1), systemOf(3, 'K7-MDS', 2)],
  [linkOf(1, 2), linkOf(3, 2)],
)

describe('approach systems', () => {
  it('names, for each system, the neighbour one jump closer to the origin', () => {
    const distances = new Map([[1, 0], [2, 1], [3, 2]])

    expect(approachSystemNames(LINE, distances)).toEqual(new Map([[2, 'Q2F-9X'], [3, '4M-HGL']]))
  })

  it('does not name an approach for the origin itself', () => {
    expect(approachSystemNames(LINE, new Map([[1, 0], [2, 1], [3, 2]])).has(1)).toBe(false)
  })

  it('keeps the first neighbour in link order when two are equally close', () => {
    const diamond = mapOf(
      [systemOf(1, 'Q2F-9X', 0), systemOf(2, 'AAA-1', 1), systemOf(3, 'BBB-2', 1), systemOf(4, 'K7-MDS', 2)],
      [linkOf(1, 2), linkOf(1, 3), linkOf(4, 3), linkOf(4, 2)],
    )

    expect(approachSystemNames(diamond, new Map([[1, 0], [2, 1], [3, 1], [4, 2]])).get(4)).toBe('BBB-2')
  })

  it('follows an Ansiblex link when the distances count bridges, and names nothing for a system the distances do not reach', () => {
    const bridged = mapOf(
      [systemOf(1, 'Q2F-9X', 0), systemOf(2, 'K7-MDS', 1)],
      [linkOf(1, 2, true)],
    )

    expect(approachSystemNames(bridged, new Map([[1, 0], [2, 1]])).get(2)).toBe('Q2F-9X')
    expect(approachSystemNames(bridged, new Map([[1, 0]])).has(2)).toBe(false)
  })

  it('leaves out a system whose distance is unknown or whose neighbours are not closer', () => {
    expect(approachSystemNames(LINE, new Map([[1, 0], [3, 2]])).size).toBe(0)
  })
})
