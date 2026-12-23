export type MapSystemInput = { solarSystemId: number; x: number | null; z: number | null }

export type MapLayoutBox = { width: number; height: number; padding: number }

export type PlacedSystem<T extends MapSystemInput> = T & { svgX: number; svgY: number }

export type MapLayout<T extends MapSystemInput> = { placed: PlacedSystem<T>[]; unplaced: T[] }

export function layoutSystems<T extends MapSystemInput>(_systems: T[], _box: MapLayoutBox): MapLayout<T> {
  return { placed: [], unplaced: [] }
}
