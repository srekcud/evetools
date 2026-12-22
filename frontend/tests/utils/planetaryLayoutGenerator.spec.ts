import type { ChainPlanetRow } from '@/utils/planetaryChain'
import {
  MIN_BUILDING_SPACING_RADIANS,
  REFERENCE_DIAMETER,
  generateColonyLayout,
  type GameTemplate,
  type GameTemplateRoute,
} from '@/utils/planetaryLayoutGenerator'
import type { FactoryPlanetRow, FactoryTier, PlannerPlanetType } from '@/utils/planetaryPlanets'
import { DEFAULT_SETTINGS, buildPlan, type BuildChoice, type PlannedProduction, type PlannerCatalog, type TreeNode } from '@/utils/planetaryPlanner'
import {
  BROADCAST_NODE,
  COOLANT,
  DISTINCT_INPUTS_CATALOG,
  LONG_TYPE_NAME,
  MECHANICAL_PARTS,
  PLANET_TYPES,
  REACTIVE_METALS,
  ROBOTICS,
  WATER,
  withRecipe,
  withTypeName,
} from '../planetaryPlannerFixtures'

const BARREN = PLANET_TYPES[0] as PlannerPlanetType
const LAVA = PLANET_TYPES[1] as PlannerPlanetType
const TEMPERATE = PLANET_TYPES[2] as PlannerPlanetType

const COOLANT_PER_FACTORY_PER_DAY = 96
const MECHANICAL_PARTS_PER_FACTORY_PER_DAY = 144
const ROBOTICS_PER_FACTORY_PER_DAY = 72
const BROADCAST_NODE_PER_FACTORY_PER_DAY = 24
const MAX_ROUTE_PINS = 7
const SPACING_TOLERANCE = 1e-9

const CHAIN_CATALOG: PlannerCatalog = withRecipe(DISTINCT_INPUTS_CATALOG, ROBOTICS, { inputs: [{ typeId: COOLANT, quantity: 12 }] })

function treesOf(productions: PlannedProduction[], catalog: PlannerCatalog = DISTINCT_INPUTS_CATALOG, choices: Record<number, BuildChoice> = {}): TreeNode[] {
  return buildPlan(productions, catalog, choices, DEFAULT_SETTINGS).trees
}

function coolantTrees(factories: number): TreeNode[] {
  return treesOf([{ typeId: COOLANT, targetPerDay: factories * COOLANT_PER_FACTORY_PER_DAY }])
}

function chainTrees(): TreeNode[] {
  return treesOf([{ typeId: ROBOTICS, targetPerDay: ROBOTICS_PER_FACTORY_PER_DAY }], CHAIN_CATALOG)
}

function factoryRow(tier: FactoryTier, launchpads: number, factories: number): FactoryPlanetRow {
  return {
    role: 'factory',
    tier,
    planetTypes: ['Barren', 'Temperate'],
    factoriesNeeded: factories,
    layout: { launchpads, factories, dailyVolume: 700, capacity: 10_000 * launchpads, days: 4 },
    status: 'ok',
    planets: 1,
  }
}

function chainRow(tiers: FactoryTier[], launchpads: number, factoriesPerPlanet: ChainPlanetRow['factoriesByTier']): ChainPlanetRow {
  return {
    role: 'chain',
    tiers,
    planetTypes: ['Barren'],
    factoriesByTier: factoriesPerPlanet,
    layout: { launchpads, factoriesPerPlanet, dailyVolume: 900, capacity: 10_000 * launchpads, days: 4 },
    status: 'ok',
    planets: 1,
  }
}

function pinsWithProduct(template: GameTemplate, productTypeId: number): number {
  return template.P.filter(pin => pin.S === productTypeId).length
}

function routeKey(route: GameTemplateRoute): string {
  return `${route.P.join('>')}|${route.T}|${route.Q}`
}

function routeKeys(template: GameTemplate): string[] {
  return template.R.map(routeKey).sort()
}

function expectedRouteKeys(routes: GameTemplateRoute[]): string[] {
  return routes.map(routeKey).sort()
}

function linkKeys(template: GameTemplate): string[] {
  return template.L.map(link => `${Math.min(link.S, link.D)}-${Math.max(link.S, link.D)}`).sort()
}

function expectedLinkKeys(pairs: Array<[number, number]>): string[] {
  return pairs.map(([first, second]) => `${Math.min(first, second)}-${Math.max(first, second)}`).sort()
}

function factoryRoutes(launchpadPin: number, factoryPin: number, quantities: { water: number, reactiveMetals: number, coolant: number }): GameTemplateRoute[] {
  return [
    { P: [launchpadPin, factoryPin], Q: quantities.water, T: WATER },
    { P: [launchpadPin, factoryPin], Q: quantities.reactiveMetals, T: REACTIVE_METALS },
    { P: [factoryPin, launchpadPin], Q: quantities.coolant, T: COOLANT },
  ]
}

const COOLANT_QUANTITIES = { water: 30, reactiveMetals: 70, coolant: 4 }

function g1Template(): GameTemplate {
  return generateColonyLayout({ row: factoryRow('P2', 1, 10), trees: coolantTrees(10), catalog: DISTINCT_INPUTS_CATALOG, planetType: BARREN })
}

function g2Template(): GameTemplate {
  return generateColonyLayout({ row: factoryRow('P2', 2, 9), trees: coolantTrees(9), catalog: DISTINCT_INPUTS_CATALOG, planetType: TEMPERATE })
}

function g3Template(): GameTemplate {
  return generateColonyLayout({ row: chainRow(['P2', 'P3'], 1, { P2: 2, P3: 1 }), trees: chainTrees(), catalog: CHAIN_CATALOG, planetType: LAVA })
}

function g3bTemplate(): GameTemplate {
  return generateColonyLayout({ row: chainRow(['P2', 'P3'], 2, { P2: 1, P3: 1 }), trees: chainTrees(), catalog: CHAIN_CATALOG, planetType: BARREN })
}

function splitBetweenTwoProducts(coolantFactories: number, mechanicalPartsFactories: number, firstProduct: number): GameTemplate {
  const coolant = { typeId: COOLANT, targetPerDay: coolantFactories * COOLANT_PER_FACTORY_PER_DAY }
  const mechanicalParts = { typeId: MECHANICAL_PARTS, targetPerDay: mechanicalPartsFactories * MECHANICAL_PARTS_PER_FACTORY_PER_DAY }
  const productions = firstProduct === COOLANT ? [coolant, mechanicalParts] : [mechanicalParts, coolant]
  return generateColonyLayout({ row: factoryRow('P2', 1, 5), trees: treesOf(productions), catalog: DISTINCT_INPUTS_CATALOG, planetType: BARREN })
}

function broadcastChainTemplate(launchpads: number): GameTemplate {
  const trees = treesOf(
    [{ typeId: BROADCAST_NODE, targetPerDay: BROADCAST_NODE_PER_FACTORY_PER_DAY }],
    DISTINCT_INPUTS_CATALOG,
    { [COOLANT]: 'buy', [MECHANICAL_PARTS]: 'buy' },
  )
  const row = chainRow(['P3', 'P4'], launchpads, { P3: 1, P4: launchpads - 1 })
  return generateColonyLayout({ row, trees, catalog: DISTINCT_INPUTS_CATALOG, planetType: BARREN })
}

describe('generateColonyLayout on a planet of one tier', () => {
  it('builds a Coolant planet with 1 launchpad and 10 factories: 11 pins, 10 links and 30 routes with the schema quantities', () => {
    const template = g1Template()

    expect(template.P).toHaveLength(11)
    expect(template.P[0]).toMatchObject({ S: null, T: 2544 })
    expect(template.P.slice(1).map(pin => ({ S: pin.S, T: pin.T }))).toEqual(Array.from({ length: 10 }, () => ({ S: COOLANT, T: 2474 })))
    expect(linkKeys(template)).toEqual(expectedLinkKeys(Array.from({ length: 10 }, (_, index): [number, number] => [index + 2, 1])))
    expect(template.L.every(link => link.Lv === 0)).toBe(true)
    expect(template.R).toHaveLength(30)
    const expected = Array.from({ length: 10 }, (_, index) => factoryRoutes(1, index + 2, COOLANT_QUANTITIES)).flat()
    expect(routeKeys(template)).toEqual(expectedRouteKeys(expected))
  })

  it('shares 9 factories between 2 launchpads 5 and 4, each factory routed through its own launchpad, with 9 + 1 links', () => {
    const template = g2Template()
    const launchpadOfFactory: Record<number, number> = { 3: 1, 4: 2, 5: 1, 6: 2, 7: 1, 8: 2, 9: 1, 10: 2, 11: 1 }

    expect(template.P).toHaveLength(11)
    expect(template.P.slice(0, 2).map(pin => ({ S: pin.S, T: pin.T }))).toEqual([{ S: null, T: 2546 }, { S: null, T: 2546 }])
    expect(template.P.slice(2).map(pin => ({ S: pin.S, T: pin.T }))).toEqual(Array.from({ length: 9 }, () => ({ S: COOLANT, T: 2491 })))
    expect(linkKeys(template)).toEqual(expectedLinkKeys([[1, 2], ...Object.entries(launchpadOfFactory).map(([factory, launchpad]): [number, number] => [Number(factory), launchpad])]))
    expect(template.R).toHaveLength(27)
    const expected = Object.entries(launchpadOfFactory).flatMap(([factory, launchpad]) => factoryRoutes(launchpad, Number(factory), COOLANT_QUANTITIES))
    expect(routeKeys(template)).toEqual(expectedRouteKeys(expected))
  })

  it('sets the command center level, the chosen planet type, the reference diameter and a comment rounded to 100 characters', () => {
    const named = generateColonyLayout({
      row: factoryRow('P2', 1, 4),
      trees: coolantTrees(4),
      catalog: withTypeName(DISTINCT_INPUTS_CATALOG, COOLANT, LONG_TYPE_NAME),
      planetType: LAVA,
    })
    const plain = generateColonyLayout({ row: factoryRow('P2', 1, 4), trees: coolantTrees(4), catalog: DISTINCT_INPUTS_CATALOG, planetType: LAVA })
    const renamed = generateColonyLayout({ row: factoryRow('P2', 1, 4), trees: coolantTrees(4), catalog: DISTINCT_INPUTS_CATALOG, planetType: LAVA, name: 'Starter Coolant colony' })

    expect(named).toMatchObject({ CmdCtrLv: 5, Pln: 2015, Diam: REFERENCE_DIAMETER })
    expect(named.P[0]).toMatchObject({ S: null, T: 2545 })
    expect(named.P[1]).toMatchObject({ S: COOLANT, T: 2481 })
    expect(named.Cmt).toBe(LONG_TYPE_NAME)
    expect(plain.Cmt).toContain('Coolant')
    expect(plain.Cmt).toContain('P2')
    expect(plain.Cmt).toContain('4')
    expect(renamed.Cmt).toBe('Starter Coolant colony')
  })

  it('splits 5 factories between two P2 products by largest remainder, at least one each, catalog order on a tie', () => {
    const tied = splitBetweenTwoProducts(3.5, 1.5, MECHANICAL_PARTS)
    const byRemainder = splitBetweenTwoProducts(3.2, 1.8, COOLANT)
    const atLeastOne = splitBetweenTwoProducts(4.6, 0.4, COOLANT)

    expect([pinsWithProduct(tied, COOLANT), pinsWithProduct(tied, MECHANICAL_PARTS)]).toEqual([4, 1])
    expect([pinsWithProduct(byRemainder, COOLANT), pinsWithProduct(byRemainder, MECHANICAL_PARTS)]).toEqual([3, 2])
    expect([pinsWithProduct(atLeastOne, COOLANT), pinsWithProduct(atLeastOne, MECHANICAL_PARTS)]).toEqual([4, 1])
  })

  it('keeps every building at least the minimum spacing from the others on a crowded planet of 3 launchpads and 40 factories', () => {
    const template = generateColonyLayout({ row: factoryRow('P2', 3, 40), trees: coolantTrees(40), catalog: DISTINCT_INPUTS_CATALOG, planetType: TEMPERATE })

    expect(template.P).toHaveLength(43)
    expect(template.P.every(pin => Number.isFinite(pin.La) && Number.isFinite(pin.Lo))).toBe(true)
    const spacings = template.P.flatMap((pin, index) => template.P.slice(index + 1).map(other => Math.hypot(pin.La - other.La, pin.Lo - other.Lo)))
    expect(Math.min(...spacings)).toBeGreaterThanOrEqual(MIN_BUILDING_SPACING_RADIANS - SPACING_TOLERANCE)
  })

  it('refuses a row without a known layout and a product without a schema in the catalog', () => {
    const unknownVolume: FactoryPlanetRow = { ...factoryRow('P2', 1, 4), layout: null, status: 'unknownVolume', planets: null }
    const doesNotFit: FactoryPlanetRow = { ...factoryRow('P2', 1, 4), status: 'doesNotFit', planets: null }
    const withoutCoolantSchema: PlannerCatalog = { ...DISTINCT_INPUTS_CATALOG, recipes: DISTINCT_INPUTS_CATALOG.recipes.filter(recipe => recipe.outputTypeId !== COOLANT) }

    expect(() => generateColonyLayout({ row: unknownVolume, trees: coolantTrees(4), catalog: DISTINCT_INPUTS_CATALOG, planetType: BARREN })).toThrow()
    expect(() => generateColonyLayout({ row: doesNotFit, trees: coolantTrees(4), catalog: DISTINCT_INPUTS_CATALOG, planetType: BARREN })).toThrow()
    expect(() => generateColonyLayout({ row: factoryRow('P2', 1, 4), trees: coolantTrees(4), catalog: withoutCoolantSchema, planetType: BARREN })).toThrow()
  })
})

describe('generateColonyLayout on a planet that makes a whole chain', () => {
  it('routes the Coolant of the P2 factories through the launchpad to the Robotics factory, never from factory to factory', () => {
    const template = g3Template()

    expect(template.P.map(pin => ({ S: pin.S, T: pin.T }))).toEqual([
      { S: null, T: 2545 },
      { S: COOLANT, T: 2481 },
      { S: COOLANT, T: 2481 },
      { S: ROBOTICS, T: 2481 },
    ])
    expect(linkKeys(template)).toEqual(expectedLinkKeys([[2, 1], [3, 1], [4, 1]]))
    const expected = [
      ...factoryRoutes(1, 2, COOLANT_QUANTITIES),
      ...factoryRoutes(1, 3, COOLANT_QUANTITIES),
      { P: [1, 4], Q: 12, T: COOLANT },
      { P: [4, 1], Q: 3, T: ROBOTICS },
    ]
    expect(routeKeys(template)).toEqual(expectedRouteKeys(expected))
    const factoryPins = [2, 3, 4]
    expect(template.R.every(route => route.P.filter(pin => factoryPins.includes(pin)).length === 1)).toBe(true)
  })

  it('walks the chain of launchpads from the producer of the Coolant to the launchpad of the Robotics factory', () => {
    const template = g3bTemplate()

    expect(linkKeys(template)).toEqual(expectedLinkKeys([[1, 2], [3, 1], [4, 2]]))
    const expected = [
      ...factoryRoutes(1, 3, COOLANT_QUANTITIES),
      { P: [1, 2, 4], Q: 12, T: COOLANT },
      { P: [4, 2], Q: 3, T: ROBOTICS },
    ]
    expect(routeKeys(template)).toEqual(expectedRouteKeys(expected))
  })

  it('accepts a route of 7 pins across 6 launchpads and refuses the 8 pins of a seventh launchpad', () => {
    const longestRoute = Math.max(...broadcastChainTemplate(6).R.map(route => route.P.length))

    expect(longestRoute).toBe(MAX_ROUTE_PINS)
    expect(() => broadcastChainTemplate(7)).toThrow()
  })
})

describe('generated templates as a whole', () => {
  it('G1 to G3b: every route follows existing links, every processor makes the product of a schema, no pin is out of bounds', () => {
    const generated: Array<{ template: GameTemplate, catalog: PlannerCatalog }> = [
      { template: g1Template(), catalog: DISTINCT_INPUTS_CATALOG },
      { template: g2Template(), catalog: DISTINCT_INPUTS_CATALOG },
      { template: g3Template(), catalog: CHAIN_CATALOG },
      { template: g3bTemplate(), catalog: CHAIN_CATALOG },
    ]

    for (const { template, catalog } of generated) {
      const linked = new Set(template.L.flatMap(link => [`${link.S}-${link.D}`, `${link.D}-${link.S}`]))
      const products = new Set(catalog.recipes.map(recipe => recipe.outputTypeId))

      expect(template.R.length).toBeGreaterThan(0)
      for (const route of template.R) {
        expect(route.P.every(pin => Number.isInteger(pin) && pin >= 1 && pin <= template.P.length)).toBe(true)
        expect(route.P.length).toBeLessThanOrEqual(MAX_ROUTE_PINS)
        route.P.slice(1).forEach((pin, position) => expect(linked.has(`${route.P[position]}-${pin}`)).toBe(true))
      }
      for (const link of template.L) {
        expect(link.S).toBeGreaterThanOrEqual(1)
        expect(link.S).toBeLessThanOrEqual(template.P.length)
        expect(link.D).toBeGreaterThanOrEqual(1)
        expect(link.D).toBeLessThanOrEqual(template.P.length)
      }
      for (const pin of template.P.filter(candidate => candidate.S !== null)) expect(products.has(pin.S as number)).toBe(true)
    }
  })
})
