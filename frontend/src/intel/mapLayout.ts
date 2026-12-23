export type MapSystemInput = { solarSystemId: number; x: number | null; z: number | null }

export type MapLayoutBox = { width: number; height: number; padding: number }

export type PlacedSystem<T extends MapSystemInput> = T & { svgX: number; svgY: number }

export type MapLayout<T extends MapSystemInput> = { placed: PlacedSystem<T>[]; unplaced: T[] }

type Coordinates = { x: number; z: number }

function hasCoordinates<T extends MapSystemInput>(system: T): system is T & Coordinates {
  return system.x !== null && system.z !== null
}

function scaleFor(rangeX: number, rangeZ: number, innerWidth: number, innerHeight: number): number {
  const candidates: number[] = []
  if (rangeX > 0) {
    candidates.push(innerWidth / rangeX)
  }
  if (rangeZ > 0) {
    candidates.push(innerHeight / rangeZ)
  }
  return candidates.length === 0 ? 0 : Math.min(...candidates)
}

export function layoutSystems<T extends MapSystemInput>(systems: T[], box: MapLayoutBox): MapLayout<T> {
  const withCoordinates = systems.filter(hasCoordinates)
  const unplaced = systems.filter(system => !hasCoordinates(system))
  if (withCoordinates.length === 0) {
    return { placed: [], unplaced }
  }

  const xs = withCoordinates.map(system => system.x)
  const zs = withCoordinates.map(system => system.z)
  const minX = Math.min(...xs)
  const minZ = Math.min(...zs)
  const rangeX = Math.max(...xs) - minX
  const rangeZ = Math.max(...zs) - minZ
  const innerWidth = box.width - 2 * box.padding
  const innerHeight = box.height - 2 * box.padding
  const scale = scaleFor(rangeX, rangeZ, innerWidth, innerHeight)
  const offsetX = box.padding + (innerWidth - rangeX * scale) / 2
  const offsetBottom = box.height - box.padding - (innerHeight - rangeZ * scale) / 2

  const placed = withCoordinates.map(system => ({
    ...system,
    svgX: offsetX + (system.x - minX) * scale,
    svgY: offsetBottom - (system.z - minZ) * scale,
  }))

  return { placed, unplaced }
}
