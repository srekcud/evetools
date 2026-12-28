export const MAX_SUPPLY_DAYS = 90
export const DEFAULT_SUPPLY_DAYS = 4
export const NO_ROUNDING_STEP = 0
const UNROUNDED_STEP = 1
export const SUPPLY_ROUNDING_STEPS = [NO_ROUNDING_STEP, 100, 1000] as const

export interface SupplyFeed {
  typeId: number
  typeName: string | null
  dailyRate: number
  stock: number
  projectedStock: number
  emptyAt: string | null
  volumePerUnit: number | null
}

export interface SupplyLaunchpad {
  colonyId: string | null
  characterId: number
  characterName: string
  planetId: number
  planetName: string | null
  pinId: number
  typeId: number
  typeName: string | null
  capacityM3: number | null
  usedVolumeM3: number | null
  dailyVolumeM3: number | null
  lastViewAt: string
  dataAgeSeconds: number
  dataStale: boolean
  feeds: SupplyFeed[]
}

export type RefillRounding = 'none' | 'up' | 'down'

export interface RefillLine {
  typeId: number
  quantity: number
  dailyRate: number
  projectedStock: number
  unroundedQuantity: number
  rounding: RefillRounding
}

export interface LaunchpadRefill {
  status: 'known' | 'unknown'
  balancedDays: number | null
  capacityDays: number | null
  limited: boolean
  lines: RefillLine[]
  bringM3: number | null
  fillVolumeM3: number | null
  capacityM3: number | null
  autonomyDays: number | null
}

export interface SupplyGrid {
  columns: { typeId: number; typeName: string | null }[]
  rows: { key: string; colonyId: string | null; characterId: number; characterName: string; planetName: string | null; launchpadTypeName: string | null; pinId: number; consumedTypeIds: number[]; refill: LaunchpadRefill }[]
  totals: { typeId: number; quantity: number }[]
  totalM3: number
  excludedCount: number
}

export type SupplyHolderUnknownReason = 'missing_assets_scope' | 'assets_never_read'

export interface SupplyHolderCharacter {
  characterId: number
  characterName: string
  status: 'known' | 'unknown'
  unknownReason: SupplyHolderUnknownReason | null
  assetsReadAt: string | null
  stale: boolean
  quantities: { typeId: number; quantity: number }[]
}

export interface SupplyHolders {
  homeLocationId: number | null
  homeLocationName: string | null
  characters: SupplyHolderCharacter[]
}

export interface StockTransferLine {
  typeId: number
  typeName: string | null
  need: number
  transfer: number | null
  volumeM3: number | null
}

export interface StockTransferRecipient {
  characterId: number
  characterName: string
  lines: StockTransferLine[]
  totalM3: number | null
  excludedCount: number
  rowKeys: string[]
}

export interface StockHolder {
  characterId: number
  characterName: string
  available: number | null
  unknownReason: SupplyHolderUnknownReason | null
}

export interface StockTransferType {
  typeId: number
  typeName: string | null
  holders: StockHolder[]
  shortfall: number | null
}

export interface StockTransferPlan {
  recipients: StockTransferRecipient[]
  types: StockTransferType[]
}

const UNKNOWN_REFILL: LaunchpadRefill = {
  status: 'unknown',
  balancedDays: null,
  capacityDays: null,
  limited: false,
  lines: [],
  bringM3: null,
  fillVolumeM3: null,
  capacityM3: null,
  autonomyDays: null,
}

export function isValidSupplyDays(days: number): boolean {
  return Number.isFinite(days) && days > 0 && days <= MAX_SUPPLY_DAYS
}

function feedVolumes(feeds: readonly SupplyFeed[]): number[] | null {
  const volumes = feeds.map(feed => feed.volumePerUnit)
  return volumes.every(volume => volume !== null) ? volumes : null
}

function volumeAfterFill(feeds: readonly SupplyFeed[], volumes: readonly number[], quantities: readonly number[]): number {
  return feeds.reduce((sum, feed, index) => sum + (feed.projectedStock + quantities[index]) * volumes[index], 0)
}

function roundedQuantities(
  feeds: readonly SupplyFeed[],
  volumes: readonly number[],
  unrounded: readonly number[],
  capacityM3: number,
  roundingStep: number,
): number[] {
  if (roundingStep <= NO_ROUNDING_STEP) return [...unrounded]

  const raised = unrounded.map(quantity => Math.ceil(quantity / roundingStep) * roundingStep)
  if (volumeAfterFill(feeds, volumes, raised) <= capacityM3) return raised
  return unrounded.map(quantity => Math.floor(quantity / roundingStep) * roundingStep)
}

function roundingOf(quantity: number, unroundedQuantity: number): RefillRounding {
  if (quantity > unroundedQuantity) return 'up'
  return quantity < unroundedQuantity ? 'down' : 'none'
}

function neededQuantity(feed: SupplyFeed, days: number, toWholeUnits: (quantity: number) => number): number {
  return Math.max(0, toWholeUnits(feed.dailyRate * days - feed.projectedStock))
}

interface RefillBasis {
  launchpad: SupplyLaunchpad
  volumes: number[]
  capacityM3: number
  days: number
  capacityDays: number
  balancedDays: number
  unrounded: number[]
}

function refillBasisOf(launchpad: SupplyLaunchpad, days: number): RefillBasis | null {
  const volumes = feedVolumes(launchpad.feeds)
  if (launchpad.capacityM3 === null || volumes === null) return null

  const dailyVolume = launchpad.feeds.reduce((sum, feed, index) => sum + feed.dailyRate * volumes[index], 0)
  const capacityDays = launchpad.capacityM3 / dailyVolume
  const balancedDays = Math.min(days, capacityDays)
  const unrounded = launchpad.feeds.map(feed => neededQuantity(feed, balancedDays, Math.ceil))

  return { launchpad, volumes, capacityM3: launchpad.capacityM3, days, capacityDays, balancedDays, unrounded }
}

function assembleRefill(basis: RefillBasis, quantities: readonly number[]): LaunchpadRefill {
  const { launchpad, volumes, unrounded } = basis
  const lines = launchpad.feeds.map((feed, index) => ({
    typeId: feed.typeId,
    quantity: quantities[index],
    dailyRate: feed.dailyRate,
    projectedStock: feed.projectedStock,
    unroundedQuantity: unrounded[index],
    rounding: roundingOf(quantities[index], unrounded[index]),
  }))
  const bringM3 = lines.reduce((sum, line, index) => sum + line.quantity * volumes[index], 0)
  const autonomies = launchpad.feeds
    .map((feed, index) => (feed.dailyRate > 0 ? (feed.projectedStock + lines[index].quantity) / feed.dailyRate : null))
    .filter(autonomy => autonomy !== null)

  return {
    status: 'known',
    balancedDays: basis.balancedDays,
    capacityDays: basis.capacityDays,
    limited: basis.capacityDays < basis.days,
    lines,
    bringM3,
    fillVolumeM3: volumeAfterFill(launchpad.feeds, volumes, quantities),
    capacityM3: basis.capacityM3,
    autonomyDays: autonomies.length === 0 ? null : Math.min(...autonomies),
  }
}

export function planLaunchpadRefill(launchpad: SupplyLaunchpad, days: number, roundingStep: number = NO_ROUNDING_STEP): LaunchpadRefill {
  const basis = refillBasisOf(launchpad, days)
  if (basis === null) return { ...UNKNOWN_REFILL }

  return assembleRefill(basis, roundedQuantities(launchpad.feeds, basis.volumes, basis.unrounded, basis.capacityM3, roundingStep))
}

function lowestAutonomyCandidate(basis: RefillBasis, quantities: readonly number[], step: number): number | null {
  const { launchpad, volumes, capacityM3, days } = basis
  let lowestIndex: number | null = null
  let lowestAutonomy = Infinity

  launchpad.feeds.forEach((feed, index) => {
    if (feed.dailyRate <= 0) return
    const autonomy = (feed.projectedStock + quantities[index]) / feed.dailyRate
    if (autonomy >= days || autonomy >= lowestAutonomy) return

    const raised = quantities.map((quantity, position) => (position === index ? quantity + step : quantity))
    if (volumeAfterFill(launchpad.feeds, volumes, raised) > capacityM3) return

    lowestIndex = index
    lowestAutonomy = autonomy
  })

  return lowestIndex
}

export function planOptimizedLaunchpadRefill(launchpad: SupplyLaunchpad, maxDays: number, roundingStep: number = NO_ROUNDING_STEP): LaunchpadRefill {
  const basis = refillBasisOf(launchpad, maxDays)
  if (basis === null) return { ...UNKNOWN_REFILL }

  const step = roundingStep > NO_ROUNDING_STEP ? roundingStep : UNROUNDED_STEP
  const quantities = launchpad.feeds.map(feed => {
    return Math.floor(neededQuantity(feed, basis.balancedDays, Math.floor) / step) * step
  })

  let candidate = lowestAutonomyCandidate(basis, quantities, step)
  while (candidate !== null) {
    quantities[candidate] += step
    candidate = lowestAutonomyCandidate(basis, quantities, step)
  }

  return assembleRefill(basis, quantities)
}

export function buildSupplyGrid(
  launchpads: readonly SupplyLaunchpad[],
  days: number,
  roundingStep: number = NO_ROUNDING_STEP,
  optimized: boolean = false,
): SupplyGrid {
  if (!isValidSupplyDays(days)) return { columns: [], rows: [], totals: [], totalM3: 0, excludedCount: 0 }

  const plan = optimized ? planOptimizedLaunchpadRefill : planLaunchpadRefill
  const fed = launchpads.filter(launchpad => launchpad.feeds.length > 0)
  const rows = fed.map(launchpad => ({
    key: `${launchpad.colonyId}-${launchpad.pinId}`,
    colonyId: launchpad.colonyId,
    characterId: launchpad.characterId,
    characterName: launchpad.characterName,
    planetName: launchpad.planetName,
    launchpadTypeName: launchpad.typeName,
    pinId: launchpad.pinId,
    consumedTypeIds: launchpad.feeds.map(feed => feed.typeId),
    refill: plan(launchpad, days, roundingStep),
  }))

  const typeNames = new Map<number, string | null>()
  fed.forEach(launchpad => launchpad.feeds.forEach(feed => {
    if (typeNames.get(feed.typeId) == null) typeNames.set(feed.typeId, feed.typeName)
  }))
  const columns = [...typeNames.entries()]
    .sort(([first], [second]) => first - second)
    .map(([typeId, typeName]) => ({ typeId, typeName }))

  const quantityByType = new Map<number, number>()
  let totalM3 = 0
  rows.forEach(row => {
    if (row.refill.status === 'unknown' || row.refill.bringM3 === null) return
    totalM3 += row.refill.bringM3
    row.refill.lines.forEach(line => {
      const known = quantityByType.get(line.typeId)
      quantityByType.set(line.typeId, known === undefined ? line.quantity : known + line.quantity)
    })
  })
  const totals = [...quantityByType.entries()]
    .sort(([first], [second]) => first - second)
    .map(([typeId, quantity]) => ({ typeId, quantity }))

  return {
    columns,
    rows,
    totals,
    totalM3,
    excludedCount: rows.filter(row => row.refill.status === 'unknown').length,
  }
}

export const SUPPLY_TIER_ORDER = ['P1', 'P2', 'P3', 'P4'] as const
export const UNKNOWN_SUPPLY_TIER = 'unknown'

export type SupplyTierKey = (typeof SUPPLY_TIER_ORDER)[number] | typeof UNKNOWN_SUPPLY_TIER
export type SupplyRow = SupplyGrid['rows'][number]

export interface SupplyProduct {
  typeId: number
  typeName: string | null
}

export interface SupplyTierGroup {
  tier: SupplyTierKey
  products: SupplyProduct[]
}

export interface SupplyCharacterOption {
  characterId: number
  characterName: string
}

export interface SupplyKnownTotals {
  quantityByType: Map<number, number>
  totalM3: number
}

export function supplyProductLabel(product: SupplyProduct): string {
  return product.typeName ?? `#${product.typeId}`
}

function compareBySupplyLabel(first: SupplyProduct, second: SupplyProduct): number {
  return supplyProductLabel(first).localeCompare(supplyProductLabel(second), undefined, { sensitivity: 'base' })
}

function supplyTierKeyOf(tier: string | null): SupplyTierKey {
  return SUPPLY_TIER_ORDER.find(known => known === tier) ?? UNKNOWN_SUPPLY_TIER
}

export function groupSupplyProductsByTier(
  products: readonly SupplyProduct[],
  tierOf: (typeId: number) => string | null,
): SupplyTierGroup[] {
  const groupOrder: readonly SupplyTierKey[] = [...SUPPLY_TIER_ORDER, UNKNOWN_SUPPLY_TIER]
  return groupOrder
    .map(tier => ({
      tier,
      products: products
        .filter(product => supplyTierKeyOf(tierOf(product.typeId)) === tier)
        .sort(compareBySupplyLabel),
    }))
    .filter(group => group.products.length > 0)
}

export function supplyCharacterOptions(launchpads: readonly SupplyLaunchpad[]): SupplyCharacterOption[] {
  const byId = new Map<number, SupplyCharacterOption>()
  launchpads
    .filter(launchpad => launchpad.feeds.length > 0)
    .forEach(launchpad => byId.set(launchpad.characterId, { characterId: launchpad.characterId, characterName: launchpad.characterName }))
  return [...byId.values()].sort((first, second) => first.characterName.localeCompare(second.characterName))
}

export function sumKnownSupplyRows(rows: readonly SupplyRow[]): SupplyKnownTotals {
  const quantityByType = new Map<number, number>()
  let totalM3 = 0
  rows.forEach(row => {
    if (row.refill.status === 'unknown' || row.refill.bringM3 === null) return
    totalM3 += row.refill.bringM3
    row.refill.lines.forEach(line => {
      const known = quantityByType.get(line.typeId)
      quantityByType.set(line.typeId, known === undefined ? line.quantity : known + line.quantity)
    })
  })
  return { quantityByType, totalM3 }
}

export interface SupplyCellExplanation {
  dailyRate: number
  days: number
  limited: boolean
  need: number
  projectedStock: number
  unroundedQuantity: number
  quantity: number
  rounding: RefillRounding
  roundingStep: number
  fillVolumeM3: number
  capacityM3: number
}

export function explainSupplyCell(refill: LaunchpadRefill, typeId: number, roundingStep: number): SupplyCellExplanation | null {
  const line = refill.lines.find(candidate => candidate.typeId === typeId)
  if (refill.status === 'unknown' || line === undefined) return null
  if (refill.balancedDays === null || refill.fillVolumeM3 === null || refill.capacityM3 === null) return null

  return {
    dailyRate: line.dailyRate,
    days: refill.balancedDays,
    limited: refill.limited,
    need: line.dailyRate * refill.balancedDays,
    projectedStock: line.projectedStock,
    unroundedQuantity: line.unroundedQuantity,
    quantity: line.quantity,
    rounding: line.rounding,
    roundingStep,
    fillVolumeM3: refill.fillVolumeM3,
    capacityM3: refill.capacityM3,
  }
}

function compareByName(first: { characterName: string }, second: { characterName: string }): number {
  return first.characterName.localeCompare(second.characterName)
}

function heldQuantity(holder: SupplyHolderCharacter, typeId: number): number {
  const entry = holder.quantities.find(quantity => quantity.typeId === typeId)
  return entry === undefined ? 0 : entry.quantity
}

function quantityIn(quantities: ReadonlyMap<number, number> | undefined, typeId: number): number {
  const quantity = quantities?.get(typeId)
  return quantity === undefined ? 0 : quantity
}

function sumOrNull(values: readonly (number | null)[]): number | null {
  let sum = 0
  for (const value of values) {
    if (value === null) return null
    sum += value
  }
  return sum
}

export function planStockTransfers(
  launchpads: readonly SupplyLaunchpad[],
  days: number,
  holders: SupplyHolders,
  roundingStep: number = NO_ROUNDING_STEP,
  optimized: boolean = false,
): StockTransferPlan {
  const grid = buildSupplyGrid(launchpads, days, roundingStep, optimized)
  if (grid.rows.length === 0) return { recipients: [], types: [] }

  const knownKeys = new Set(grid.rows.filter(row => row.refill.status === 'known').map(row => row.key))
  const volumeByType = new Map<number, number>()
  launchpads
    .filter(launchpad => knownKeys.has(`${launchpad.colonyId}-${launchpad.pinId}`))
    .forEach(launchpad => launchpad.feeds.forEach(feed => {
      if (feed.volumePerUnit !== null && !volumeByType.has(feed.typeId)) volumeByType.set(feed.typeId, feed.volumePerUnit)
    }))

  const holderById = new Map(holders.characters.map(character => [character.characterId, character]))
  const typeNameById = new Map(grid.columns.map(column => [column.typeId, column.typeName]))
  const homeIsSet = holders.homeLocationId !== null

  const needByCharacter = new Map<number, Map<number, number>>()

  function needOf(characterId: number, typeId: number): number {
    return quantityIn(needByCharacter.get(characterId), typeId)
  }

  const rowsByCharacter = new Map<number, typeof grid.rows>()
  grid.rows.forEach(row => {
    rowsByCharacter.set(row.characterId, [...(rowsByCharacter.get(row.characterId) ?? []), row])
    if (row.refill.status === 'unknown') return
    const needs = needByCharacter.get(row.characterId) ?? new Map<number, number>()
    row.refill.lines.forEach(line => needs.set(line.typeId, quantityIn(needs, line.typeId) + line.quantity))
    needByCharacter.set(row.characterId, needs)
  })

  function volumeOf(typeId: number): number {
    const volumePerUnit = volumeByType.get(typeId)
    if (volumePerUnit === undefined) throw new Error(`Missing volume for type ${typeId} on a known launchpad`)
    return volumePerUnit
  }

  function transferOf(characterId: number, need: number, typeId: number): number | null {
    const holder = holderById.get(characterId)
    if (!homeIsSet || holder === undefined || holder.status === 'unknown') return null
    return Math.max(0, need - heldQuantity(holder, typeId))
  }

  const recipients: StockTransferRecipient[] = [...rowsByCharacter.entries()]
    .map(([characterId, rows]) => {
      const lines: StockTransferLine[] = [...(needByCharacter.get(characterId) ?? new Map<number, number>()).entries()]
        .map(([typeId, need]) => {
          const transfer = transferOf(characterId, need, typeId)
          return {
            typeId,
            typeName: typeNameById.get(typeId) ?? null,
            need,
            transfer,
            volumeM3: transfer === null ? null : transfer * volumeOf(typeId),
          }
        })
        .sort((first, second) => compareBySupplyLabel(first, second) || first.typeId - second.typeId)
      return {
        characterId,
        characterName: rows[0].characterName,
        lines,
        totalM3: lines.length === 0 ? null : sumOrNull(lines.map(line => line.volumeM3)),
        excludedCount: rows.filter(row => row.refill.status === 'unknown').length,
        rowKeys: rows.map(row => row.key),
      }
    })
    .sort(compareByName)

  const anyUnknownCharacter = holders.characters.some(character => character.status === 'unknown')

  const types: StockTransferType[] = grid.columns.map(column => {
    const known: (StockHolder & { available: number })[] = []
    const unknown: StockHolder[] = []
    if (homeIsSet) {
      holders.characters.forEach(character => {
        const identity = { characterId: character.characterId, characterName: character.characterName }
        if (character.status === 'unknown') {
          unknown.push({ ...identity, available: null, unknownReason: character.unknownReason })
          return
        }
        const available = Math.max(0, heldQuantity(character, column.typeId) - needOf(character.characterId, column.typeId))
        if (available > 0) known.push({ ...identity, available, unknownReason: null })
      })
    }
    known.sort((first, second) => second.available - first.available || compareByName(first, second))
    unknown.sort(compareByName)

    const transfers = recipients.flatMap(recipient => recipient.lines.filter(line => line.typeId === column.typeId).map(line => line.transfer))
    const totalTransfer = sumOrNull(transfers)
    const totalAvailable = known.reduce((sum, holder) => sum + holder.available, 0)
    const shortfall = !homeIsSet || anyUnknownCharacter || totalTransfer === null
      ? null
      : Math.max(0, totalTransfer - totalAvailable)

    return { typeId: column.typeId, typeName: column.typeName, holders: [...known, ...unknown], shortfall }
  })

  return { recipients, types }
}
