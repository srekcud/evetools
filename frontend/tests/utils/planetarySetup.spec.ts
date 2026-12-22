import type { ChainPlanetRow } from '@/utils/planetaryChain'
import type { ExtractionPlanetRow, FactoryPlanetRow, FactoryTier, PlanetLayout } from '@/utils/planetaryPlanets'
import { planetSetupOf, setupPositions, type PlanetSetup, type SetupLink, type SetupNode } from '@/utils/planetarySetup'

const EXTRACTION_AQUEOUS_LIQUIDS = 91_001
const EXTRACTION_BASE_METALS = 91_002
const FIRST_RING_FACTORIES = 8
const SECOND_RING_FACTORIES = 16
const COORDINATE_DIGITS = 6

function layout(launchpads: number, factories: number): PlanetLayout {
  return { launchpads, factories, dailyVolume: 1_300, capacity: 10_000, days: 4 }
}

function factoryRow(tier: FactoryTier, factoriesNeeded: number, planetLayout: PlanetLayout | null, status: FactoryPlanetRow['status'] = 'ok'): FactoryPlanetRow {
  return { role: 'factory', tier, planetTypes: ['Barren', 'Temperate'], factoriesNeeded, layout: planetLayout, status, planets: planetLayout === null ? null : 2 }
}

function chainRow(tiers: FactoryTier[], launchpads: number, perPlanet: ChainPlanetRow['factoriesByTier'], status: ChainPlanetRow['status'] = 'ok'): ChainPlanetRow {
  return {
    role: 'chain',
    tiers,
    planetTypes: ['Barren'],
    factoriesByTier: { P2: 24, P3: 9 },
    layout: status === 'ok' ? { launchpads, factoriesPerPlanet: perPlanet, dailyVolume: 900, capacity: 10_000, days: 4 } : null,
    status,
    planets: status === 'ok' ? 3 : null,
  }
}

function extractionRow(typeId: number, p1Factories: number, planets: number | null, yieldPerHour: number | null): ExtractionPlanetRow {
  return { role: 'extraction', typeId, planetTypes: ['Barren'], perHour: 540, yieldPerHour, yieldSource: yieldPerHour === null ? null : 'account', p1Factories, planets }
}

function sortedLinks(links: SetupLink[]): SetupLink[] {
  return [...links].sort((a, b) => a.from - b.from || a.to - b.to)
}

function factoryLinksTo(links: SetupLink[], launchpad: number, launchpads: number): number {
  return links.filter(link => link.to === launchpad && link.from >= launchpads).length
}

function bareSetup(launchpads: number, factories: number, withExtractor: boolean): PlanetSetup {
  const nodes: SetupNode[] = [
    ...Array.from({ length: launchpads }, (_, index): SetupNode => ({ id: index, kind: 'launchpad', tier: null })),
    ...Array.from({ length: factories }, (_, index): SetupNode => ({ id: launchpads + index, kind: 'factory', tier: 'P2' })),
    ...(withExtractor ? [{ id: launchpads + factories, kind: 'extractor', tier: null } satisfies SetupNode] : []),
  ]
  return { nodes, links: [] }
}

function distance(from: { x: number, y: number }, to: { x: number, y: number }): number {
  return Math.hypot(from.x - to.x, from.y - to.y)
}

function key(position: { x: number, y: number }): string {
  return `${position.x.toFixed(COORDINATE_DIGITS)},${position.y.toFixed(COORDINATE_DIGITS)}`
}

describe('planetSetupOf factory rows', () => {
  it('draws one launchpad and the 13 factories of a full planet, each factory linked to the launchpad', () => {
    const setup = planetSetupOf(factoryRow('P2', 26, layout(1, 13)))

    expect(setup).not.toBeNull()
    expect(setup?.nodes).toHaveLength(14)
    expect(setup?.nodes[0]).toEqual({ id: 0, kind: 'launchpad', tier: null })
    expect(setup?.nodes.slice(1)).toEqual(Array.from({ length: 13 }, (_, index) => ({ id: index + 1, kind: 'factory', tier: 'P2' })))
    expect(sortedLinks(setup?.links ?? [])).toEqual(Array.from({ length: 13 }, (_, index) => ({ from: index + 1, to: 0 })))
  })

  it('draws only the 5 factories still needed on the partial planet', () => {
    const setup = planetSetupOf(factoryRow('P2', 5, layout(1, 13)))

    expect(setup?.nodes.map(node => node.kind)).toEqual(['launchpad', 'factory', 'factory', 'factory', 'factory', 'factory'])
    expect(setup?.links).toHaveLength(5)
  })

  it('splits 9 factories 5 and 4 over 2 launchpads and chains the launchpads together', () => {
    const setup = planetSetupOf(factoryRow('P3', 20, layout(2, 9)))

    expect(setup?.nodes.map(node => node.kind)).toEqual(['launchpad', 'launchpad', ...Array.from({ length: 9 }, () => 'factory')])
    expect(setup?.nodes.slice(2).every(node => node.tier === 'P3')).toBe(true)
    expect(setup?.links).toHaveLength(10)
    expect(setup?.links).toContainEqual({ from: 0, to: 1 })
    expect(factoryLinksTo(setup?.links ?? [], 0, 2)).toBe(5)
    expect(factoryLinksTo(setup?.links ?? [], 1, 2)).toBe(4)
    expect(sortedLinks((setup?.links ?? []).filter(link => link.from > 1))).toEqual(Array.from({ length: 9 }, (_, index) => ({ from: index + 2, to: index % 2 })))
  })

  it('returns no setup for a tier that does not fit or whose volume is unknown', () => {
    expect(planetSetupOf(factoryRow('P2', 4, layout(1, 13)))).not.toBeNull()
    expect(planetSetupOf(factoryRow('P4', 6, layout(5, 5), 'doesNotFit'))).toBeNull()
    expect(planetSetupOf(factoryRow('P3', 3, null, 'unknownVolume'))).toBeNull()
    expect(planetSetupOf(chainRow(['P2', 'P3'], 1, {}, 'doesNotFit'))).toBeNull()
    expect(planetSetupOf(chainRow(['P2', 'P3'], 1, {}, 'unknownVolume'))).toBeNull()
  })

  it('refuses a row that is ok without a layout instead of drawing a default planet', () => {
    expect(() => planetSetupOf(factoryRow('P2', 4, null))).toThrow()
  })
})

describe('planetSetupOf chain rows', () => {
  it('draws 8 P2 factories then 3 P3 factories whatever the order of the row tiers', () => {
    const setup = planetSetupOf(chainRow(['P3', 'P2'], 1, { P2: 8, P3: 3 }))

    expect(setup?.nodes.map(node => node.tier)).toEqual([null, ...Array.from({ length: 8 }, () => 'P2'), ...Array.from({ length: 3 }, () => 'P3')])
    expect(setup?.nodes.map(node => node.kind)).toEqual(['launchpad', ...Array.from({ length: 11 }, () => 'factory')])
    expect(sortedLinks(setup?.links ?? [])).toEqual(Array.from({ length: 11 }, (_, index) => ({ from: index + 1, to: 0 })))
  })
})

describe('planetSetupOf extraction rows', () => {
  it('draws a launchpad, an extractor and the 3 P1 factories one of 4 planets carries when 10 are needed', () => {
    const setup = planetSetupOf(extractionRow(EXTRACTION_AQUEOUS_LIQUIDS, 10, 4, 18_000))

    expect(setup?.nodes).toEqual([
      { id: 0, kind: 'launchpad', tier: null },
      { id: 1, kind: 'factory', tier: 'P1' },
      { id: 2, kind: 'factory', tier: 'P1' },
      { id: 3, kind: 'factory', tier: 'P1' },
      { id: 4, kind: 'extractor', tier: null },
    ])
    expect(sortedLinks(setup?.links ?? [])).toEqual([{ from: 1, to: 0 }, { from: 2, to: 0 }, { from: 3, to: 0 }, { from: 4, to: 0 }])
  })

  it('draws all 7 P1 factories when the planet count is unknown and still draws without a known yield', () => {
    const setup = planetSetupOf(extractionRow(EXTRACTION_BASE_METALS, 7, null, null))

    expect(setup?.nodes.filter(node => node.kind === 'factory')).toHaveLength(7)
    expect(setup?.nodes.filter(node => node.kind === 'extractor')).toHaveLength(1)
    expect(setup?.nodes.filter(node => node.kind === 'launchpad')).toHaveLength(1)
    expect(setup?.links).toHaveLength(8)
  })
})

describe('planetSetupOf extraction rows beyond what a planet holds', () => {
  it('draws 198 P1 factories, the most a 200 pin planet takes next to its launchpad and extractor, and refuses 199', () => {
    expect(planetSetupOf(extractionRow(EXTRACTION_AQUEOUS_LIQUIDS, 198, 1, 18_000))?.nodes).toHaveLength(200)
    expect(planetSetupOf(extractionRow(EXTRACTION_AQUEOUS_LIQUIDS, 199, 1, 18_000))).toBeNull()
  })

  it('draws nothing instead of building millions of nodes when a huge target needs millions of P1 factories and the planet count is unknown', () => {
    expect(planetSetupOf(extractionRow(EXTRACTION_BASE_METALS, 5_000_000, null, null))).toBeNull()
  })
})

describe('setupPositions', () => {
  it('gives every node its own position, launchpads in a line at the center, 8 factories on the first ring and the extractor above everything', () => {
    const setup = bareSetup(2, FIRST_RING_FACTORIES, true)
    const positions = setupPositions(setup)

    expect(Object.keys(positions).map(Number).sort((a, b) => a - b)).toEqual(setup.nodes.map(node => node.id))
    expect(new Set(setup.nodes.map(node => key(positions[node.id]))).size).toBe(11)
    expect(positions[0].y).toBeCloseTo(positions[1].y, COORDINATE_DIGITS)
    expect(positions[0].x).not.toBeCloseTo(positions[1].x, COORDINATE_DIGITS)
    const center = { x: (positions[0].x + positions[1].x) / 2, y: (positions[0].y + positions[1].y) / 2 }
    const radii = setup.nodes.filter(node => node.kind === 'factory').map(node => distance(positions[node.id], center))
    radii.forEach(radius => expect(radius).toBeCloseTo(radii[0], COORDINATE_DIGITS))
    expect(radii[0]).toBeGreaterThan(0)
    const others = setup.nodes.filter(node => node.kind !== 'extractor').map(node => positions[node.id].y)
    expect(positions[10].y).toBeLessThan(Math.min(...others))
  })

  it('puts 45 factories on three distinct rings of 8, 16 and 21 without two nodes at the same place', () => {
    const setup = bareSetup(1, 45, false)
    const positions = setupPositions(setup)

    expect(new Set(setup.nodes.map(node => key(positions[node.id]))).size).toBe(46)
    const countByRadius = new Map<string, number>()
    setup.nodes.filter(node => node.kind === 'factory').forEach(node => {
      const radius = distance(positions[node.id], positions[0]).toFixed(COORDINATE_DIGITS)
      const count = countByRadius.get(radius)
      countByRadius.set(radius, count === undefined ? 1 : count + 1)
    })
    const rings = [...countByRadius.entries()].sort((a, b) => Number(a[0]) - Number(b[0]))
    expect(rings.map(([, count]) => count)).toEqual([FIRST_RING_FACTORIES, SECOND_RING_FACTORIES, 21])
  })
})
