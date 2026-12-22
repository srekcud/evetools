import type { ChainPlanetRow } from '@/utils/planetaryChain'
import type { ExtractionPlanetRow, FactoryPlanetRow, FactoryTier, PlanetRow } from '@/utils/planetaryPlanets'

const CHAIN_TIER_ORDER: readonly FactoryTier[] = ['P2', 'P3', 'P4']
const SUMMARY_TIER_ORDER: readonly SetupTier[] = ['P1', 'P2', 'P3', 'P4']
const EXTRACTION_LAUNCHPADS = 1
const MAX_PLANET_PINS = 200
const EXTRACTOR_PINS = 1
const FIRST_RING_FACTORIES = 8
const RING_GROWTH = 8
const RING_STEP = 56
const LAUNCHPAD_SPACING = 48
const MIN_INNER_RADIUS = 64
const LAUNCHPAD_CLEARANCE = 40
const EXTRACTOR_GAP = 56
const FULL_TURN = Math.PI * 2
const QUARTER_TURN = Math.PI / 2

type SetupTier = 'P1' | FactoryTier

export interface SetupNode {
  id: number
  kind: 'launchpad' | 'factory' | 'extractor'
  tier: SetupTier | null
}

export interface SetupLink {
  from: number
  to: number
}

export interface PlanetSetup {
  nodes: SetupNode[]
  links: SetupLink[]
}

export interface SetupPosition {
  x: number
  y: number
}

export interface SetupSummary {
  launchpads: number
  factories: number
  hasExtractor: boolean
  factoriesByTier: { tier: SetupTier, count: number }[]
}

function buildSetup(launchpads: number, factoryTiers: SetupTier[], withExtractor: boolean): PlanetSetup {
  const launchpadNodes = Array.from({ length: launchpads }, (_, index): SetupNode => ({ id: index, kind: 'launchpad', tier: null }))
  const factoryNodes = factoryTiers.map((tier, index): SetupNode => ({ id: launchpads + index, kind: 'factory', tier }))
  const extractorNodes: SetupNode[] = withExtractor ? [{ id: launchpads + factoryTiers.length, kind: 'extractor', tier: null }] : []
  const launchpadLinks = launchpadNodes.slice(1).map((node): SetupLink => ({ from: node.id - 1, to: node.id }))
  const factoryLinks = factoryNodes.map((node, index): SetupLink => ({ from: node.id, to: index % launchpads }))
  const extractorLinks = extractorNodes.map((node): SetupLink => ({ from: node.id, to: 0 }))
  return {
    nodes: [...launchpadNodes, ...factoryNodes, ...extractorNodes],
    links: [...launchpadLinks, ...factoryLinks, ...extractorLinks],
  }
}

function repeated<T>(value: T, count: number): T[] {
  return Array.from({ length: count }, () => value)
}

function factorySetup(row: FactoryPlanetRow): PlanetSetup {
  if (row.layout === null) throw new Error(`Factory planet row ${row.tier} is ok without a layout`)
  return buildSetup(row.layout.launchpads, repeated(row.tier, Math.min(row.layout.factories, row.factoriesNeeded)), false)
}

function chainSetup(row: ChainPlanetRow): PlanetSetup {
  if (row.layout === null) throw new Error('Chain planet row is ok without a layout')
  const { launchpads, factoriesPerPlanet } = row.layout
  const factoryTiers = CHAIN_TIER_ORDER.flatMap(tier => {
    const count = factoriesPerPlanet[tier]
    return count === undefined ? [] : repeated(tier, count)
  })
  return buildSetup(launchpads, factoryTiers, false)
}

function extractionSetup(row: ExtractionPlanetRow): PlanetSetup | null {
  const factories = row.planets === null ? row.p1Factories : Math.ceil(row.p1Factories / row.planets)
  if (EXTRACTION_LAUNCHPADS + factories + EXTRACTOR_PINS > MAX_PLANET_PINS) return null
  return buildSetup(EXTRACTION_LAUNCHPADS, repeated('P1', factories), true)
}

export function planetSetupOf(row: PlanetRow): PlanetSetup | null {
  if (row.role === 'extraction') return extractionSetup(row)
  if (row.status !== 'ok') return null
  return row.role === 'factory' ? factorySetup(row) : chainSetup(row)
}

export function summarizeSetup(setup: PlanetSetup): SetupSummary {
  const factories = setup.nodes.filter(node => node.kind === 'factory')
  return {
    launchpads: setup.nodes.filter(node => node.kind === 'launchpad').length,
    factories: factories.length,
    hasExtractor: setup.nodes.some(node => node.kind === 'extractor'),
    factoriesByTier: SUMMARY_TIER_ORDER
      .map(tier => ({ tier, count: factories.filter(node => node.tier === tier).length }))
      .filter(entry => entry.count > 0),
  }
}

function ringCapacity(ring: number): number {
  return FIRST_RING_FACTORIES + ring * RING_GROWTH
}

function ringSlot(factoryIndex: number): { ring: number, slot: number } {
  let ring = 0
  let slot = factoryIndex
  while (slot >= ringCapacity(ring)) {
    slot -= ringCapacity(ring)
    ring += 1
  }
  return { ring, slot }
}

export function setupPositions(setup: PlanetSetup): Record<number, SetupPosition> {
  const launchpads = setup.nodes.filter(node => node.kind === 'launchpad')
  const factories = setup.nodes.filter(node => node.kind === 'factory')
  const extractors = setup.nodes.filter(node => node.kind === 'extractor')
  const halfSpan = ((launchpads.length - 1) * LAUNCHPAD_SPACING) / 2
  const innerRadius = Math.max(MIN_INNER_RADIUS, halfSpan + LAUNCHPAD_CLEARANCE)
  const slots = factories.map((_, index) => ringSlot(index))
  const outerRing = slots.reduce((highest, { ring }) => Math.max(highest, ring), 0)
  const outerRadius = innerRadius + outerRing * RING_STEP
  const positions: Record<number, SetupPosition> = {}

  launchpads.forEach((node, index) => {
    positions[node.id] = { x: index * LAUNCHPAD_SPACING - halfSpan, y: 0 }
  })
  factories.forEach((node, index) => {
    const { ring, slot } = slots[index]
    const radius = innerRadius + ring * RING_STEP
    const angle = -QUARTER_TURN + (slot / ringCapacity(ring)) * FULL_TURN
    positions[node.id] = { x: radius * Math.cos(angle), y: radius * Math.sin(angle) }
  })
  extractors.forEach(node => {
    positions[node.id] = { x: 0, y: -(outerRadius + EXTRACTOR_GAP) }
  })
  return positions
}
