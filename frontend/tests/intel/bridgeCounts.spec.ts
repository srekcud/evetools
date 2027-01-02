import { bridgeCountsFromOrigin } from '@/intel/jumpDistances'
import type { IntelMapData } from '@/types/intel'

function systemOf(solarSystemId: number, jumps: number): IntelMapData['systems'][number] {
  return { solarSystemId, solarSystemName: `S${solarSystemId}`, jumps, regionId: 1, regionName: 'Aldarin', security: 0.5, x: null, x2d: null, y2d: null, z: null }
}

function linkOf(fromSolarSystemId: number, toSolarSystemId: number, viaAnsiblex = false): IntelMapData['links'][number] {
  return { fromSolarSystemId, toSolarSystemId, viaAnsiblex }
}

function mapOf(systemIds: number[], links: IntelMapData['links']): IntelMapData {
  return { id: 'map', systems: systemIds.map(id => systemOf(id, 0)), links }
}

describe('bridge counts from the origin', () => {
  it('counts no bridge on a path made of gates only', () => {
    expect(bridgeCountsFromOrigin(mapOf([1, 2, 3], [linkOf(1, 2), linkOf(2, 3)]), 1).size).toBe(0)
  })

  it('counts one bridge for a system reached through an Ansiblex link', () => {
    const counts = bridgeCountsFromOrigin(mapOf([1, 2, 3], [linkOf(1, 2, true), linkOf(2, 3)]), 1)

    expect(counts.get(2)).toBe(1)
    expect(counts.get(3)).toBe(1)
  })

  it('counts the bridges of the path whichever way the link is stored', () => {
    expect(bridgeCountsFromOrigin(mapOf([1, 2], [linkOf(2, 1, true)]), 1).get(2)).toBe(1)
  })

  it('counts two bridges when the path crosses two Ansiblex links', () => {
    const counts = bridgeCountsFromOrigin(mapOf([1, 2, 3], [linkOf(1, 2, true), linkOf(2, 3, true)]), 1)

    expect(counts.get(3)).toBe(2)
  })

  it('keeps the shortest path and counts no bridge when a gate path is as short', () => {
    const counts = bridgeCountsFromOrigin(mapOf([1, 2, 3], [linkOf(1, 2, true), linkOf(1, 3), linkOf(3, 2)]), 1)

    expect(counts.get(2)).toBe(1)
    expect(counts.has(3)).toBe(false)
  })

  it('prefers the path with fewer bridges among the shortest ones', () => {
    const counts = bridgeCountsFromOrigin(mapOf([1, 2, 3, 4], [linkOf(1, 2, true), linkOf(2, 4), linkOf(1, 3), linkOf(3, 4)]), 1)

    expect(counts.has(4)).toBe(false)
  })

  it('leaves out the systems the map does not reach', () => {
    expect(bridgeCountsFromOrigin(mapOf([1, 2, 9], [linkOf(1, 2, true)]), 1).has(9)).toBe(false)
  })

  it('never lists the origin', () => {
    expect(bridgeCountsFromOrigin(mapOf([1, 2], [linkOf(1, 2, true)]), 1).has(1)).toBe(false)
  })
})
