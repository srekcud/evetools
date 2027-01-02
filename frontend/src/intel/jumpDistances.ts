import type { IntelMapData } from '@/types/intel'

export function distancesFromOrigin(map: IntelMapData, originSolarSystemId: number, countBridges: boolean): Map<number, number> {
  if (countBridges) {
    return new Map(map.systems.map(system => [system.solarSystemId, system.jumps]))
  }

  const neighbours = new Map<number, number[]>()
  for (const link of map.links) {
    if (link.viaAnsiblex) continue
    neighbours.set(link.fromSolarSystemId, [...(neighbours.get(link.fromSolarSystemId) ?? []), link.toSolarSystemId])
    neighbours.set(link.toSolarSystemId, [...(neighbours.get(link.toSolarSystemId) ?? []), link.fromSolarSystemId])
  }

  const distances = new Map<number, number>([[originSolarSystemId, 0]])
  const queue = [originSolarSystemId]
  for (let index = 0; index < queue.length; index++) {
    const current = queue[index]
    const currentDistance = distances.get(current)
    if (currentDistance === undefined) continue
    for (const next of neighbours.get(current) ?? []) {
      if (!distances.has(next)) {
        distances.set(next, currentDistance + 1)
        queue.push(next)
      }
    }
  }
  return distances
}

export function approachSystemNames(map: IntelMapData, distances: ReadonlyMap<number, number>): Map<number, string> {
  const namesBySolarSystemId = new Map(map.systems.map(system => [system.solarSystemId, system.solarSystemName]))
  const approaches = new Map<number, string>()
  const consider = (solarSystemId: number, neighbourSolarSystemId: number): void => {
    const distance = distances.get(solarSystemId)
    const neighbourDistance = distances.get(neighbourSolarSystemId)
    const neighbourName = namesBySolarSystemId.get(neighbourSolarSystemId)
    if (distance === undefined || neighbourDistance === undefined || neighbourName === undefined) return
    if (neighbourDistance === distance - 1 && !approaches.has(solarSystemId)) {
      approaches.set(solarSystemId, neighbourName)
    }
  }
  for (const link of map.links) {
    consider(link.fromSolarSystemId, link.toSolarSystemId)
    consider(link.toSolarSystemId, link.fromSolarSystemId)
  }
  return approaches
}

export function bridgeCountsFromOrigin(map: IntelMapData, originSolarSystemId: number): Map<number, number> {
  const neighbours = new Map<number, { solarSystemId: number; viaAnsiblex: boolean }[]>()
  for (const link of map.links) {
    neighbours.set(link.fromSolarSystemId, [...(neighbours.get(link.fromSolarSystemId) ?? []), { solarSystemId: link.toSolarSystemId, viaAnsiblex: link.viaAnsiblex }])
    neighbours.set(link.toSolarSystemId, [...(neighbours.get(link.toSolarSystemId) ?? []), { solarSystemId: link.fromSolarSystemId, viaAnsiblex: link.viaAnsiblex }])
  }

  const distances = new Map<number, number>([[originSolarSystemId, 0]])
  const bridges = new Map<number, number>([[originSolarSystemId, 0]])
  const queue = [originSolarSystemId]
  for (let index = 0; index < queue.length; index++) {
    const current = queue[index]
    const currentDistance = distances.get(current)
    const currentBridges = bridges.get(current)
    if (currentDistance === undefined || currentBridges === undefined) continue
    for (const next of neighbours.get(current) ?? []) {
      const nextBridges = currentBridges + (next.viaAnsiblex ? 1 : 0)
      const knownDistance = distances.get(next.solarSystemId)
      if (knownDistance === undefined) {
        distances.set(next.solarSystemId, currentDistance + 1)
        bridges.set(next.solarSystemId, nextBridges)
        queue.push(next.solarSystemId)
      } else if (knownDistance === currentDistance + 1 && nextBridges < (bridges.get(next.solarSystemId) ?? nextBridges)) {
        bridges.set(next.solarSystemId, nextBridges)
      }
    }
  }
  return new Map([...bridges].filter(([, count]) => count > 0))
}
