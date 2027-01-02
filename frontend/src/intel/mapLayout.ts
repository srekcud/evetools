export type MapSystemInput = {
  solarSystemId: number
  x: number | null
  z: number | null
  x2d: number | null
  y2d: number | null
}

export type MapLayoutBox = { width: number; height: number; padding: number }

export type PlacedSystem<T extends MapSystemInput> = T & { svgX: number; svgY: number }

export type MapLayout<T extends MapSystemInput> = { placed: PlacedSystem<T>[]; unplaced: T[] }

type Point = { horizontal: number; vertical: number }

type Projection<T extends MapSystemInput> = (system: T) => Point | null

function schematicPoint(system: MapSystemInput): Point | null {
  return system.x2d === null || system.y2d === null ? null : { horizontal: system.x2d, vertical: system.y2d }
}

function realPoint(system: MapSystemInput): Point | null {
  return system.x === null || system.z === null ? null : { horizontal: system.x, vertical: system.z }
}

function projectionFor<T extends MapSystemInput>(systems: T[]): Projection<T> {
  const everySystemWithARealPositionHasASchematicOne = systems.every(
    system => realPoint(system) === null || schematicPoint(system) !== null,
  )
  const someSchematicPosition = systems.some(system => schematicPoint(system) !== null)
  return everySystemWithARealPositionHasASchematicOne && someSchematicPosition ? schematicPoint : realPoint
}

function scaleFor(rangeHorizontal: number, rangeVertical: number, innerWidth: number, innerHeight: number): number {
  const candidates: number[] = []
  if (rangeHorizontal > 0) {
    candidates.push(innerWidth / rangeHorizontal)
  }
  if (rangeVertical > 0) {
    candidates.push(innerHeight / rangeVertical)
  }
  return candidates.length === 0 ? 0 : Math.min(...candidates)
}

export function layoutSystems<T extends MapSystemInput>(systems: T[], box: MapLayoutBox): MapLayout<T> {
  const project = projectionFor(systems)
  const located = systems.flatMap(system => {
    const point = project(system)
    return point === null ? [] : [{ system, point }]
  })
  const unplaced = systems.filter(system => project(system) === null)
  if (located.length === 0) {
    return { placed: [], unplaced }
  }

  const horizontals = located.map(entry => entry.point.horizontal)
  const verticals = located.map(entry => entry.point.vertical)
  const minHorizontal = Math.min(...horizontals)
  const minVertical = Math.min(...verticals)
  const rangeHorizontal = Math.max(...horizontals) - minHorizontal
  const rangeVertical = Math.max(...verticals) - minVertical
  const innerWidth = box.width - 2 * box.padding
  const innerHeight = box.height - 2 * box.padding
  const scale = scaleFor(rangeHorizontal, rangeVertical, innerWidth, innerHeight)
  const offsetX = box.padding + (innerWidth - rangeHorizontal * scale) / 2
  const offsetBottom = box.height - box.padding - (innerHeight - rangeVertical * scale) / 2

  const placed = located.map(({ system, point }) => ({
    ...system,
    svgX: offsetX + (point.horizontal - minHorizontal) * scale,
    svgY: offsetBottom - (point.vertical - minVertical) * scale,
  }))

  return { placed, unplaced }
}
