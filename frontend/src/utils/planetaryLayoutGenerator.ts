import { FACILITY_BY_TIER, type ChainPlanetRow } from '@/utils/planetaryChain'
import type { FactoryPlanetRow, FactoryTier, PlannerPlanetType } from '@/utils/planetaryPlanets'
import { FACTORY_TOLERANCE, activeNodes, indexCatalog, type CatalogIndex, type PlannerCatalog, type PlannerRecipe, type TreeNode } from '@/utils/planetaryPlanner'
import { planetSetupOf, setupPositions, type PlanetSetup, type SetupNode, type SetupPosition } from '@/utils/planetarySetup'

export const REFERENCE_DIAMETER = 0.5
export const MIN_BUILDING_SPACING_RADIANS = 0.05

const COMMAND_CENTER_LEVEL = 5
const MAX_ROUTE_PINS = 7
const MAX_COMMENT_LENGTH = 100
const COMMENT_SEPARATOR = ' · '
const FIRST_PIN_NUMBER = 1
const NO_HEADS = 0
const PLAIN_LINK_LEVEL = 0

export interface GameTemplatePin {
  H: number
  La: number
  Lo: number
  S: number | null
  T: number
}

export interface GameTemplateLink {
  D: number
  Lv: number
  S: number
}

export interface GameTemplateRoute {
  P: number[]
  Q: number
  T: number
}

export interface GameTemplate {
  CmdCtrLv: number
  Cmt: string
  Diam: number
  L: GameTemplateLink[]
  P: GameTemplatePin[]
  Pln: number
  R: GameTemplateRoute[]
}

export interface GenerateColonyLayoutInput {
  row: FactoryPlanetRow | ChainPlanetRow
  trees: TreeNode[]
  catalog: PlannerCatalog
  planetType: PlannerPlanetType
  name?: string
}

interface ProductShare {
  typeId: number
  fractionalFactories: number
}

interface PlacedFactory {
  pin: number
  launchpad: number
  tier: FactoryTier
  productTypeId: number
}

interface Coordinates {
  La: number
  Lo: number
}

function repeated<T>(value: T, count: number): T[] {
  return Array.from({ length: count }, () => value)
}

function recipeOf(typeId: number, index: CatalogIndex): PlannerRecipe {
  const recipe = index.recipeByOutput.get(typeId)
  if (recipe === undefined) throw new Error(`Product ${typeId} has no schema in the planner catalog`)
  return recipe
}

function pinOf(pins: Map<number, number>, nodeId: number): number {
  const pin = pins.get(nodeId)
  if (pin === undefined) throw new Error(`Setup node ${nodeId} has no pin`)
  return pin
}

function factoryTierOf(node: SetupNode): FactoryTier {
  if (node.tier === null || node.tier === 'P1') throw new Error(`Setup factory ${node.id} is not a P2 to P4 factory`)
  return node.tier
}

function productSharesOf(tier: FactoryTier, nodes: TreeNode[], catalog: PlannerCatalog, index: CatalogIndex): ProductShare[] {
  const fractional = new Map<number, number>()
  for (const node of nodes) {
    if (node.tier !== tier || node.factories === null) continue
    const already = fractional.get(node.typeId)
    fractional.set(node.typeId, already === undefined ? node.factories : already + node.factories)
  }
  const positionOf = (typeId: number): number => catalog.recipes.indexOf(recipeOf(typeId, index))
  return [...fractional]
    .map(([typeId, fractionalFactories]): ProductShare => ({ typeId, fractionalFactories }))
    .sort((left, right) => positionOf(left.typeId) - positionOf(right.typeId))
}

function remainderRank(exact: number, whole: number): number {
  return Math.round((exact - whole) / FACTORY_TOLERANCE)
}

function guaranteeOneEach(counts: number[]): number[] {
  const adjusted = [...counts]
  for (let position = 0; position < adjusted.length; position++) {
    if (adjusted[position] > 0) continue
    const donor = adjusted.indexOf(Math.max(...adjusted))
    adjusted[donor] -= 1
    adjusted[position] = 1
  }
  return adjusted
}

function allocateFactories(fractionalFactories: number[], factories: number): number[] {
  const total = fractionalFactories.reduce((sum, fractional) => sum + fractional, 0)
  if (total <= 0) throw new Error('The products of this planet need no factory')
  const exact = fractionalFactories.map(fractional => (fractional * factories) / total)
  const counts = exact.map(share => Math.floor(share + FACTORY_TOLERANCE))
  const leftover = factories - counts.reduce((sum, count) => sum + count, 0)
  const byRemainder = exact
    .map((share, position) => ({ position, rank: remainderRank(share, counts[position]) }))
    .sort((left, right) => right.rank - left.rank || left.position - right.position)
  byRemainder.slice(0, leftover).forEach(({ position }) => { counts[position] += 1 })
  return factories >= counts.length ? guaranteeOneEach(counts) : counts
}

function productsPerFactory(tier: FactoryTier, factories: number, nodes: TreeNode[], catalog: PlannerCatalog, index: CatalogIndex): number[] {
  const shares = productSharesOf(tier, nodes, catalog, index)
  if (shares.length === 0) throw new Error(`The plan has no ${tier} product to make on this planet`)
  const counts = allocateFactories(shares.map(share => share.fractionalFactories), factories)
  return counts.flatMap((count, position) => repeated(shares[position].typeId, count))
}

function productByFactoryOf(setup: PlanetSetup, nodes: TreeNode[], catalog: PlannerCatalog, index: CatalogIndex): Map<number, number> {
  const factoryNodes = setup.nodes.filter(node => node.kind === 'factory')
  const tiers = [...new Set(factoryNodes.map(factoryTierOf))]
  const products = new Map<number, number>()
  for (const tier of tiers) {
    const tierNodes = factoryNodes.filter(node => factoryTierOf(node) === tier)
    const tierProducts = productsPerFactory(tier, tierNodes.length, nodes, catalog, index)
    tierNodes.forEach((node, position) => products.set(node.id, tierProducts[position]))
  }
  return products
}

function placedFactoriesOf(setup: PlanetSetup, productByFactory: Map<number, number>, pins: Map<number, number>): PlacedFactory[] {
  const launchpadIds = setup.nodes.filter(node => node.kind === 'launchpad').map(node => node.id)
  return setup.nodes.filter(node => node.kind === 'factory').map((node): PlacedFactory => {
    const link = setup.links.find(candidate => candidate.from === node.id)
    if (link === undefined) throw new Error(`Setup factory ${node.id} is not linked to a launchpad`)
    const productTypeId = productByFactory.get(node.id)
    if (productTypeId === undefined) throw new Error(`Setup factory ${node.id} has no product`)
    return { pin: pinOf(pins, node.id), launchpad: launchpadIds.indexOf(link.to), tier: factoryTierOf(node), productTypeId }
  })
}

function launchpadWalk(launchpadPins: number[], from: number, to: number): number[] {
  const walk = launchpadPins.slice(Math.min(from, to), Math.max(from, to) + 1)
  return from <= to ? walk : walk.reverse()
}

function nearestProducer(producers: PlacedFactory[], launchpad: number): PlacedFactory {
  return producers.reduce((nearest, candidate) => (Math.abs(candidate.launchpad - launchpad) < Math.abs(nearest.launchpad - launchpad) ? candidate : nearest))
}

function checkedRoute(route: GameTemplateRoute): GameTemplateRoute {
  if (route.P.length > MAX_ROUTE_PINS) throw new Error(`The route of ${route.T} crosses ${route.P.length} pins, the game keeps at most ${MAX_ROUTE_PINS}`)
  return route
}

function routesOf(factory: PlacedFactory, placed: PlacedFactory[], launchpadPins: number[], index: CatalogIndex): GameTemplateRoute[] {
  const recipe = recipeOf(factory.productTypeId, index)
  const inputRoutes = recipe.inputs.map(input => {
    const producers = placed.filter(candidate => candidate.productTypeId === input.typeId)
    const walk = producers.length === 0
      ? [launchpadPins[factory.launchpad]]
      : launchpadWalk(launchpadPins, nearestProducer(producers, factory.launchpad).launchpad, factory.launchpad)
    return checkedRoute({ P: [...walk, factory.pin], Q: input.quantity, T: input.typeId })
  })
  const outputRoute = checkedRoute({ P: [factory.pin, launchpadPins[factory.launchpad]], Q: recipe.outputQuantity, T: recipe.outputTypeId })
  return [...inputRoutes, outputRoute]
}

function radiansPerUnit(positions: SetupPosition[]): number {
  let nearest = Infinity
  positions.forEach((position, first) => {
    positions.slice(first + 1).forEach(other => {
      nearest = Math.min(nearest, Math.hypot(position.x - other.x, position.y - other.y))
    })
  })
  if (!Number.isFinite(nearest) || nearest <= 0) throw new Error('A colony layout needs at least two buildings at distinct positions')
  return MIN_BUILDING_SPACING_RADIANS / nearest
}

function coordinatesOf(setup: PlanetSetup): Map<number, Coordinates> {
  const positions = setupPositions(setup)
  const scale = radiansPerUnit(setup.nodes.map(node => positions[node.id]))
  return new Map(setup.nodes.map(node => [node.id, { La: positions[node.id].y * scale, Lo: positions[node.id].x * scale }]))
}

function facilityTypeIdOf(planetType: PlannerPlanetType, tier: FactoryTier): number {
  const facility = planetType.facilities[FACILITY_BY_TIER[tier]]
  if (facility === null) throw new Error(`Planet type ${planetType.name} has no ${FACILITY_BY_TIER[tier]} installation for ${tier}`)
  return facility.typeId
}

function pinsOf(setup: PlanetSetup, planetType: PlannerPlanetType, productByFactory: Map<number, number>): GameTemplatePin[] {
  const coordinates = coordinatesOf(setup)
  return setup.nodes.map((node): GameTemplatePin => {
    const at = coordinates.get(node.id) as Coordinates
    if (node.kind === 'launchpad') return { H: NO_HEADS, ...at, S: null, T: planetType.launchpad.typeId }
    const product = productByFactory.get(node.id)
    if (product === undefined) throw new Error(`Setup factory ${node.id} has no product`)
    return { H: NO_HEADS, ...at, S: product, T: facilityTypeIdOf(planetType, factoryTierOf(node)) }
  })
}

function commentOf(placed: PlacedFactory[], index: CatalogIndex, name: string | undefined): string {
  if (name !== undefined) return name.slice(0, MAX_COMMENT_LENGTH)
  const productNames = [...new Set(placed.map(factory => factory.productTypeId))].map(typeId => {
    const type = index.typeById.get(typeId)
    if (type === undefined) throw new Error(`Type ${typeId} is missing from the planner catalog`)
    return type.name
  })
  const tiers = [...new Set(placed.map(factory => factory.tier))]
  return [productNames.join(', '), tiers.join('/'), `${placed.length} factories`].join(COMMENT_SEPARATOR).slice(0, MAX_COMMENT_LENGTH)
}

export function generateColonyLayout({ row, trees, catalog, planetType, name }: GenerateColonyLayoutInput): GameTemplate {
  const setup = planetSetupOf(row)
  if (setup === null) throw new Error('This planet row has no known layout to generate')
  const index = indexCatalog(catalog)
  const pins = new Map(setup.nodes.map((node, position): [number, number] => [node.id, FIRST_PIN_NUMBER + position]))
  const productByFactory = productByFactoryOf(setup, trees.flatMap(activeNodes), catalog, index)
  const placed = placedFactoriesOf(setup, productByFactory, pins)
  const launchpadPins = setup.nodes.filter(node => node.kind === 'launchpad').map(node => pinOf(pins, node.id))

  return {
    CmdCtrLv: COMMAND_CENTER_LEVEL,
    Cmt: commentOf(placed, index, name),
    Diam: REFERENCE_DIAMETER,
    L: setup.links.map((link): GameTemplateLink => ({ D: pinOf(pins, link.to), Lv: PLAIN_LINK_LEVEL, S: pinOf(pins, link.from) })),
    P: pinsOf(setup, planetType, productByFactory),
    Pln: planetType.typeId,
    R: placed.flatMap(factory => routesOf(factory, placed, launchpadPins, index)),
  }
}
