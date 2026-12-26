import {
  FACTORY_TOLERANCE,
  SECONDS_PER_DAY,
  activeNodes,
  buildPlan,
  defaultTargetPerDay,
  extractionPerHourOf,
  factoriesOfTier,
  indexCatalog,
  type BuildChoice,
  type CatalogIndex,
  type PlannedProduction,
  type PlannerCatalog,
  type PlannerSettings,
  type TreeNode,
} from '@/utils/planetaryPlanner'
import { FACILITY_BY_TIER, LINK_LENGTH_KM, LINK_LEVEL, MAX_LAUNCHPADS, chainRowOf, linkLoadOfCatalog, type ChainLayout, type ChainPlanetRow } from '@/utils/planetaryChain'

export { FACILITY_BY_TIER, LINK_LENGTH_KM, LINK_LEVEL, MAX_LAUNCHPADS, linkLoadOfCatalog }
export type { ChainLayout, ChainPlanetRow }

export interface PlanetFacility {
  cpu: number
  pg: number
}

export interface PlannerFacility extends PlanetFacility {
  typeId: number
}

export interface PlannerPlanetType {
  typeId: number
  name: string
  commandCenter: PlanetFacility
  launchpad: PlannerFacility & { capacity: number }
  facilities: { basic: PlannerFacility | null, advanced: PlannerFacility | null, highTech: PlannerFacility | null }
}

export interface PlannerExtractionPlanetTypes {
  typeId: number
  planetTypes: string[]
}

export interface AccountCharacter {
  characterId: number
  characterName: string
  usedPlanets: number
  maxPlanets: number | null
}

export interface ExtractionYield {
  typeId: number
  perHourPerPlanet: number
  planets: number
}

export interface PlannerAccount {
  usedPlanets: number
  characters: AccountCharacter[]
  extractionYields: ExtractionYield[]
  factories: Record<'P1' | 'P2' | 'P3' | 'P4', number>
}

export type FactoryTier = 'P2' | 'P3' | 'P4'

export interface PlanetLayout {
  launchpads: number
  factories: number
  dailyVolume: number
  capacity: number
  days: number
}

export interface FactoryPlanetRow {
  role: 'factory'
  tier: FactoryTier
  planetTypes: string[]
  factoriesNeeded: number
  layout: PlanetLayout | null
  status: 'ok' | 'unknownVolume' | 'doesNotFit'
  planets: number | null
}

export interface ExtractionPlanetRow {
  role: 'extraction'
  typeId: number
  planetTypes: string[]
  perHour: number
  yieldPerHour: number | null
  yieldSource: 'override' | 'account' | null
  p1Factories: number
  planets: number | null
}

export interface TierAllocation {
  tier: FactoryTier
  onFreeSlots: number
  onNewPlanets: number
  freeRemaining: number
}

export type PlanetMode = 'auto' | 'perTier' | 'wholeChain'
export type EffectivePlanetMode = Exclude<PlanetMode, 'auto'>
export type PlanetRow = FactoryPlanetRow | ExtractionPlanetRow | ChainPlanetRow

export interface PlanetPlan {
  planetMode: EffectivePlanetMode
  rows: PlanetRow[]
  totalPlanets: number
  incomplete: boolean
  charactersNeeded: number
  usedPlanets: number | null
  accountMaxPlanets: number | null
  freePlanets: number | null
  addedByProduction: number[]
  allocations: TierAllocation[][]
}

export const PLANETS_PER_CHARACTER = 6
export const SECONDS_PER_HOUR = 3600

const MIN_TIERS_FOR_AUTO_CHAIN = 2
const FACTORY_TIERS_FROM_TOP: readonly FactoryTier[] = ['P4', 'P3', 'P2']

interface PlanetContext {
  catalog: PlannerCatalog
  index: CatalogIndex
  days: number
  account: PlannerAccount | null
  overrides: Record<number, number>
}

function volumeOf(typeId: number, index: CatalogIndex): number | null {
  const type = index.typeById.get(typeId)
  if (!type) throw new Error(`Type ${typeId} is missing from the planner catalog`)
  return type.volume
}

function cycleVolumePerDay(node: TreeNode, index: CatalogIndex): number | null {
  const recipe = index.recipeByOutput.get(node.typeId)
  if (!recipe) throw new Error(`Type ${node.typeId} has no recipe in the planner catalog`)

  const outputVolume = volumeOf(node.typeId, index)
  if (outputVolume === null) return null
  let inputsVolume = 0
  for (const input of recipe.inputs) {
    const inputVolume = volumeOf(input.typeId, index)
    if (inputVolume === null) return null
    inputsVolume += input.quantity * inputVolume
  }
  return (Math.max(inputsVolume, recipe.outputQuantity * outputVolume) * SECONDS_PER_DAY) / recipe.cycleSeconds
}

function dailyVolumeOfNodes(tier: FactoryTier, nodes: TreeNode[], index: CatalogIndex): number | null {
  const volumes = nodes.filter(node => node.tier === tier && node.factories !== null).map(node => cycleVolumePerDay(node, index))
  if (volumes.length === 0 || volumes.some(volume => volume === null)) return null
  return Math.max(...(volumes as number[]))
}

export function factoryDailyVolume(tier: FactoryTier, trees: TreeNode[], catalog: PlannerCatalog): number | null {
  return dailyVolumeOfNodes(tier, trees.flatMap(activeNodes), indexCatalog(catalog))
}

function layoutWithLaunchpads(planetType: PlannerPlanetType, facility: PlanetFacility, link: PlanetFacility, launchpads: number, dailyVolume: number, days: number): PlanetLayout {
  const { commandCenter, launchpad } = planetType
  const capacity = launchpads * launchpad.capacity
  const launchpadLinks = launchpads - 1
  const byCpu = Math.floor((commandCenter.cpu - launchpads * launchpad.cpu - launchpadLinks * link.cpu) / (facility.cpu + link.cpu))
  const byPower = Math.floor((commandCenter.pg - launchpads * launchpad.pg - launchpadLinks * link.pg) / (facility.pg + link.pg))
  const byVolume = Math.floor(capacity / (dailyVolume * days))
  return { launchpads, factories: Math.max(0, Math.min(byCpu, byPower, byVolume)), dailyVolume, capacity, days }
}

export function bestLayout(planetType: PlannerPlanetType, facility: PlanetFacility, link: PlanetFacility, dailyVolume: number, days: number): PlanetLayout {
  const layouts = Array.from({ length: MAX_LAUNCHPADS }, (_, position) => layoutWithLaunchpads(planetType, facility, link, position + 1, dailyVolume, days))
  return layouts.reduce((best, candidate) => (candidate.factories > best.factories ? candidate : best))
}

function hostingPlanetTypes(tier: FactoryTier, catalog: PlannerCatalog): { planetType: PlannerPlanetType, facility: PlanetFacility }[] {
  return catalog.planetTypes.flatMap(planetType => {
    const facility = planetType.facilities[FACILITY_BY_TIER[tier]]
    return facility === null ? [] : [{ planetType, facility }]
  })
}

export function factoryLayout(tier: FactoryTier, catalog: PlannerCatalog, dailyVolume: number, days: number): { planetTypes: string[], layout: PlanetLayout | null } {
  const hosts = hostingPlanetTypes(tier, catalog)
  if (hosts.length === 0) return { planetTypes: [], layout: null }
  const link = linkLoadOfCatalog(catalog)
  const layouts = hosts.map(host => bestLayout(host.planetType, host.facility, link, dailyVolume, days))
  const fewest = layouts.reduce<PlanetLayout | null>((best, candidate) => (best === null || candidate.factories < best.factories ? candidate : best), null)
  return { planetTypes: hosts.map(host => host.planetType.name), layout: fewest }
}

export function planetsForFactories(factories: number, perPlanet: number): number {
  return Math.ceil(factories / perPlanet)
}

export function extractionPlanets(perHour: number, yieldPerHour: number): number {
  return Math.ceil(perHour / yieldPerHour - FACTORY_TOLERANCE)
}

export function charactersNeeded(totalPlanets: number): number {
  return Math.ceil(totalPlanets / PLANETS_PER_CHARACTER)
}

export function accountMaxPlanets(account: PlannerAccount | null): number | null {
  if (account === null || account.characters.length === 0) return null
  let total = 0
  for (const character of account.characters) {
    if (character.maxPlanets === null) return null
    total += character.maxPlanets
  }
  return total
}

export function isValidPlanetBudget(value: number): boolean {
  return Number.isInteger(value) && value >= 1
}

export function isValidExtractionYield(value: number): boolean {
  return Number.isFinite(value) && value > 0
}

function factoryRowOf(tier: FactoryTier, factoriesNeeded: number, nodes: TreeNode[], context: PlanetContext): FactoryPlanetRow {
  const dailyVolume = dailyVolumeOfNodes(tier, nodes, context.index)
  const { planetTypes, layout } = dailyVolume === null
    ? { planetTypes: hostingPlanetTypes(tier, context.catalog).map(host => host.planetType.name), layout: null }
    : factoryLayout(tier, context.catalog, dailyVolume, context.days)

  if (layout === null) return { role: 'factory', tier, planetTypes, factoriesNeeded, layout: null, status: 'unknownVolume', planets: null }
  if (layout.factories === 0) return { role: 'factory', tier, planetTypes, factoriesNeeded, layout, status: 'doesNotFit', planets: null }
  return { role: 'factory', tier, planetTypes, factoriesNeeded, layout, status: 'ok', planets: planetsForFactories(factoriesNeeded, layout.factories) }
}

function p1FactoriesByResource(nodes: TreeNode[]): Map<number, number> {
  const fractional = new Map<number, number>()
  for (const node of nodes) {
    if (node.tier !== 'P1' || node.factories === null) continue
    for (const child of node.children.filter(input => input.tier === 'P0')) {
      const already = fractional.get(child.typeId)
      fractional.set(child.typeId, already === undefined ? node.factories : already + node.factories)
    }
  }
  return new Map([...fractional].map(([typeId, factories]) => [typeId, Math.max(0, Math.ceil(factories - FACTORY_TOLERANCE))]))
}

function extractionRowsOf(nodes: TreeNode[], context: PlanetContext): ExtractionPlanetRow[] {
  const p1Factories = p1FactoriesByResource(nodes)

  return extractionPerHourOf(nodes)
    .sort((left, right) => left.typeId - right.typeId)
    .map(({ typeId, perHour }) => {
      const typed = context.overrides[typeId] as number | undefined
      const accountEntry = context.account?.extractionYields.find(accountYield => accountYield.typeId === typeId)
      const known = accountEntry !== undefined && isValidExtractionYield(accountEntry.perHourPerPlanet) ? accountEntry : undefined
      const yieldPerHour = typed ?? known?.perHourPerPlanet ?? null
      const yieldSource = typed !== undefined ? 'override' : known ? 'account' : null
      const feedingFactories = p1Factories.get(typeId)
      if (feedingFactories === undefined) throw new Error(`Raw resource ${typeId} feeds no P1 factory of the plan`)
      return {
        role: 'extraction' as const,
        typeId,
        planetTypes: context.catalog.extractionPlanetTypes.find(entry => entry.typeId === typeId)?.planetTypes ?? [],
        perHour,
        yieldPerHour,
        yieldSource,
        p1Factories: feedingFactories,
        planets: yieldPerHour === null ? null : extractionPlanets(perHour, yieldPerHour),
      }
    })
}

function factoryRowsOf(nodes: TreeNode[], context: PlanetContext): FactoryPlanetRow[] {
  return FACTORY_TIERS_FROM_TOP.flatMap(tier => {
    const factoriesNeeded = factoriesOfTier(nodes, tier)
    return factoriesNeeded === 0 ? [] : [factoryRowOf(tier, factoriesNeeded, nodes, context)]
  })
}

function chainRowsOf(trees: TreeNode[], nodes: TreeNode[], context: PlanetContext): ChainPlanetRow[] {
  const row = chainRowOf(trees, nodes, { catalog: context.catalog, days: context.days, volumeOf: typeId => volumeOf(typeId, context.index) })
  return row === null ? [] : [row]
}

function planetRowsOf(trees: TreeNode[], planetMode: EffectivePlanetMode, context: PlanetContext): PlanetRow[] {
  const nodes = trees.flatMap(activeNodes)
  const hostingRows = planetMode === 'wholeChain' ? chainRowsOf(trees, nodes, context) : factoryRowsOf(nodes, context)
  return [...hostingRows, ...extractionRowsOf(nodes, context)]
}

function totalPlanetsOf(rows: PlanetRow[]): number {
  return rows.reduce((total, row) => total + (row.planets === null ? 0 : row.planets), 0)
}

function isIncomplete(rows: PlanetRow[]): boolean {
  return rows.some(row => row.planets === null)
}

function chainIsPreferred(chain: ChainPlanetRow | undefined, factoryRows: FactoryPlanetRow[]): boolean {
  if (chain === undefined || chain.tiers.length < MIN_TIERS_FOR_AUTO_CHAIN || chain.status !== 'ok' || chain.planets === null) return false
  if (factoryRows.some(row => row.planets === null)) return true
  return chain.planets <= totalPlanetsOf(factoryRows)
}

function effectivePlanetModeOf(planetMode: PlanetMode, trees: TreeNode[], context: PlanetContext): EffectivePlanetMode {
  if (planetMode !== 'auto') return planetMode
  const nodes = trees.flatMap(activeNodes)
  return chainIsPreferred(chainRowsOf(trees, nodes, context)[0], factoryRowsOf(nodes, context)) ? 'wholeChain' : 'perTier'
}

function openSlotsOf(row: FactoryPlanetRow | undefined): number {
  if (row === undefined || row.planets === null || row.layout === null) return 0
  return row.planets * row.layout.factories - row.factoriesNeeded
}

function allocationsOf(rows: PlanetRow[], previousRows: PlanetRow[]): TierAllocation[] {
  const factoryRows = (list: PlanetRow[]) => list.filter((row): row is FactoryPlanetRow => row.role === 'factory')
  const previousByTier = new Map(factoryRows(previousRows).map(row => [row.tier, row]))

  return factoryRows(rows).flatMap(row => {
    const previous = previousByTier.get(row.tier)
    const added = row.factoriesNeeded - (previous ? previous.factoriesNeeded : 0)
    if (row.status !== 'ok' || row.layout === null || added <= 0) return []
    const onFreeSlots = Math.min(openSlotsOf(previous), added)
    return [{ tier: row.tier, onFreeSlots, onNewPlanets: added - onFreeSlots, freeRemaining: openSlotsOf(row) }]
  })
}

export function buildPlanetPlan(
  productions: PlannedProduction[],
  catalog: PlannerCatalog,
  choices: Record<number, BuildChoice>,
  settings: PlannerSettings,
  account: PlannerAccount | null,
  overrides: Record<number, number>,
  planetMode: PlanetMode = 'perTier',
): PlanetPlan {
  const context: PlanetContext = { catalog, index: indexCatalog(catalog), days: settings.daysBetweenRounds, account, overrides }
  const { trees } = buildPlan(productions, catalog, choices, settings)

  const effectiveMode = effectivePlanetModeOf(planetMode, trees, context)
  const rowsAfterEachProduction = trees.map((_, position) => planetRowsOf(trees.slice(0, position + 1), effectiveMode, context))
  const rows = rowsAfterEachProduction.length === 0 ? [] : rowsAfterEachProduction[rowsAfterEachProduction.length - 1]
  const totalsAfterEachProduction = rowsAfterEachProduction.map(totalPlanetsOf)
  const totalPlanets = totalPlanetsOf(rows)
  const accountMax = accountMaxPlanets(account)

  return {
    planetMode: effectiveMode,
    rows,
    totalPlanets,
    incomplete: isIncomplete(rows),
    charactersNeeded: charactersNeeded(totalPlanets),
    usedPlanets: account === null ? null : account.usedPlanets,
    accountMaxPlanets: accountMax,
    freePlanets: accountMax === null ? null : Math.max(0, accountMax - totalPlanets),
    addedByProduction: totalsAfterEachProduction.map((total, position) => total - (position === 0 ? 0 : totalsAfterEachProduction[position - 1])),
    allocations: rowsAfterEachProduction.map((productionRows, position) => allocationsOf(productionRows, position === 0 ? [] : rowsAfterEachProduction[position - 1])),
  }
}

export type MaximumProductionStatus = 'noProductions' | 'unknownBudget' | 'incomplete' | 'doesNotFit'

export type MaximumProduction =
  | { status: 'applied', targets: number[], totalPlanets: number, budget: number }
  | { status: MaximumProductionStatus }

interface FactorEvaluation {
  targets: number[]
  totalPlanets: number
}

interface FactorBracket {
  fitting: number
  tooLarge: number
  best: FactorEvaluation
}

const INITIAL_FACTOR = 1
const SMALLEST_FACTOR = 0.001
const MAX_FACTOR_DOUBLINGS = 64
const FACTOR_BISECTION_ITERATIONS = 60
const MIN_MAXIMUM_TARGET = 1

function bracketFactor(evaluate: (factor: number) => FactorEvaluation, budget: number): FactorBracket | null {
  const initial = evaluate(INITIAL_FACTOR)
  if (initial.totalPlanets > budget) {
    const smallest = evaluate(SMALLEST_FACTOR)
    return smallest.totalPlanets > budget ? null : { fitting: SMALLEST_FACTOR, tooLarge: INITIAL_FACTOR, best: smallest }
  }

  let bracket: FactorBracket = { fitting: INITIAL_FACTOR, tooLarge: INITIAL_FACTOR, best: initial }
  for (let doubling = 0; doubling < MAX_FACTOR_DOUBLINGS; doubling++) {
    const factor = bracket.fitting * 2
    const evaluation = evaluate(factor)
    if (evaluation.totalPlanets > budget) return { ...bracket, tooLarge: factor }
    bracket = { fitting: factor, tooLarge: factor, best: evaluation }
  }
  throw new Error(`The maximum production still fits ${budget} planets after ${MAX_FACTOR_DOUBLINGS} doublings of its factor`)
}

function refineFactor(evaluate: (factor: number) => FactorEvaluation, budget: number, start: FactorBracket): FactorEvaluation {
  let { fitting, tooLarge, best } = start
  for (let iteration = 0; iteration < FACTOR_BISECTION_ITERATIONS; iteration++) {
    const middle = (fitting + tooLarge) / 2
    const evaluation = evaluate(middle)
    if (evaluation.totalPlanets > budget) {
      tooLarge = middle
    } else {
      fitting = middle
      best = evaluation
    }
  }
  return best
}

export function maximumProduction(
  productions: PlannedProduction[],
  catalog: PlannerCatalog,
  choices: Record<number, BuildChoice>,
  settings: PlannerSettings,
  account: PlannerAccount | null,
  overrides: Record<number, number>,
  planetMode: PlanetMode,
  planetBudget: number | null = null,
): MaximumProduction {
  if (planetBudget !== null && !isValidPlanetBudget(planetBudget)) throw new Error(`Invalid planet budget ${String(planetBudget)}`)
  if (productions.length === 0) return { status: 'noProductions' }
  const accountBudget = accountMaxPlanets(account)
  if (accountBudget === null) return { status: 'unknownBudget' }
  const budget = planetBudget === null ? accountBudget : Math.min(accountBudget, planetBudget)
  if (buildPlanetPlan(productions, catalog, choices, settings, account, overrides, planetMode).incomplete) return { status: 'incomplete' }

  const { recipeByOutput } = indexCatalog(catalog)
  const defaults = productions.map(production => {
    const recipe = recipeByOutput.get(production.typeId)
    if (!recipe) throw new Error(`Type ${production.typeId} has no recipe in the planner catalog`)
    return defaultTargetPerDay(recipe)
  })
  const evaluate = (factor: number): FactorEvaluation => {
    const targets = defaults.map(defaultPerDay => Math.max(MIN_MAXIMUM_TARGET, Math.floor(defaultPerDay * factor)))
    const planned = productions.map((production, position) => ({ typeId: production.typeId, targetPerDay: targets[position] }))
    return { targets, totalPlanets: buildPlanetPlan(planned, catalog, choices, settings, account, overrides, planetMode).totalPlanets }
  }

  const bracket = bracketFactor(evaluate, budget)
  if (bracket === null) return { status: 'doesNotFit' }
  const { targets, totalPlanets } = refineFactor(evaluate, budget, bracket)
  return { status: 'applied', targets, totalPlanets, budget }
}
