import { layoutSystems } from '@/intel/mapLayout'

const BOX = { width: 400, height: 200, padding: 20 }

function system(solarSystemId: number, x: number | null, z: number | null, x2d: number | null = null, y2d: number | null = null) {
  return { solarSystemId, solarSystemName: `S${solarSystemId}`, x, z, x2d, y2d }
}

describe('map layout', () => {
  it('projects the coordinates into the padded box with the north up, and keeps the proportions when one side limits the scale', () => {
    const { placed, unplaced } = layoutSystems(
      [system(1, -450, -200), system(2, 450, -200), system(3, -450, 200), system(4, 0, 0)],
      BOX,
    )

    expect(unplaced).toEqual([])
    expect(placed.map(entry => [entry.solarSystemId, Math.round(entry.svgX), Math.round(entry.svgY)])).toEqual([
      [1, 20, 180],
      [2, 380, 180],
      [3, 20, 20],
      [4, 200, 100],
    ])

    const narrow = layoutSystems([system(5, 0, 0), system(6, 100, 400)], BOX).placed
    expect(narrow[1].svgX - narrow[0].svgX).toBeCloseTo(40, 6)
    expect(narrow[0].svgY - narrow[1].svgY).toBeCloseTo(160, 6)
  })

  it('leaves a system without x or z unplaced, places a system at the origin, and keeps a lone system finite', () => {
    const missingX = system(7, null, 10)
    const missingZ = system(8, 10, null)

    const { placed, unplaced } = layoutSystems([missingX, system(9, 0, 0), system(10, 900, 400), missingZ], BOX)

    expect(unplaced).toEqual([missingX, missingZ])
    expect(placed.map(entry => entry.solarSystemId)).toEqual([9, 10])
    expect(placed[0].svgX).toBeCloseTo(20, 6)
    expect(placed[0].svgY).toBeCloseTo(180, 6)

    const lone = layoutSystems([system(11, 12345, -678)], BOX).placed
    expect(lone).toHaveLength(1)
    expect([Number.isFinite(lone[0].svgX), Number.isFinite(lone[0].svgY)]).toEqual([true, true])
  })

  it('lays the systems out from the schematic 2D positions when every system has one, ignoring the real x and z', () => {
    const { placed, unplaced } = layoutSystems(
      [system(1, 0, 0, -450, -200), system(2, 1, 1, 450, -200), system(3, 2, 2, -450, 200), system(4, 3, 3, 0, 0)],
      BOX,
    )

    expect(unplaced).toEqual([])
    expect(placed.map(entry => [entry.solarSystemId, Math.round(entry.svgX), Math.round(entry.svgY)])).toEqual([
      [1, 20, 180],
      [2, 380, 180],
      [3, 20, 20],
      [4, 200, 100],
    ])
  })

  it('spreads systems that the real coordinates pile up when the 2D positions are regular', () => {
    const crowded = [system(1, 0, 0, 0, 0), system(2, 1, 1, 100, 0), system(3, 2, 2, 0, 100), system(4, 1000, 1000, 100, 100)]

    const closest = (layout: { svgX: number; svgY: number }[]) =>
      Math.min(...layout.flatMap((first, index) => layout.slice(index + 1).map(second => Math.hypot(first.svgX - second.svgX, first.svgY - second.svgY))))

    const realOnly = layoutSystems(crowded.map(entry => ({ ...entry, x2d: null, y2d: null })), BOX).placed
    const schematic = layoutSystems(crowded, BOX).placed

    expect(closest(realOnly)).toBeLessThan(1)
    expect(closest(schematic)).toBeGreaterThan(50)
  })

  it('falls back to the real x and z for the whole map when one system has no 2D position, never mixing the two spaces', () => {
    const withoutFlat = system(6, 900, 400, null, null)

    const { placed, unplaced } = layoutSystems([system(5, 0, 0, 7, 7), withoutFlat], BOX)

    expect(unplaced).toEqual([])
    expect(placed.map(entry => [entry.solarSystemId, Math.round(entry.svgX), Math.round(entry.svgY)])).toEqual([
      [5, 20, 180],
      [6, 380, 20],
    ])
  })

  it('leaves a system without any coordinates unplaced while the others use their 2D positions', () => {
    const nowhere = system(9, null, null, null, null)

    const { placed, unplaced } = layoutSystems([system(7, 0, 0, 0, 0), system(8, 5, 5, 10, 10), nowhere], BOX)

    expect(unplaced).toEqual([nowhere])
    expect(placed.map(entry => entry.solarSystemId)).toEqual([7, 8])
    expect(placed[1].svgX).toBeCloseTo(280, 6)
  })
})
