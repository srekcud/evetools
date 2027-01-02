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
