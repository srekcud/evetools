import { layoutSystems } from '@/intel/mapLayout'

const BOX = { width: 400, height: 200, padding: 20 }

function system(solarSystemId: number, x: number | null, z: number | null) {
  return { solarSystemId, solarSystemName: `S${solarSystemId}`, x, z }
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
})
