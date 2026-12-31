import type {
  BomItem,
  ContainerStockStation,
  ContainerVerification,
  ContainerVerificationStatus,
  StationQuantity,
  TypeStationQuantities,
} from '@/stores/group-industry/types'

export interface LackingStation {
  station: StationQuantity
  missing: number
}

export interface SourcingAnchor {
  id: string
  label: string
  count: number | null
  warn: boolean
}

export type MaterialFilter = 'toAct' | 'covered' | 'all'

export const MATERIAL_FILTERS: readonly MaterialFilter[] = ['toAct', 'covered', 'all']

export const LINE_VERIFICATION_STATUSES: readonly ContainerVerificationStatus[] = ['verified', 'partial', 'missing']

export const CONTAINER_PROBLEM_STATUSES: readonly ContainerVerificationStatus[] = [
  'container_not_found',
  'container_in_hidden_division',
  'corporation_assets_stale',
  'unknown',
]

export function jobStationsOf(quantities: TypeStationQuantities | null): StationQuantity[] {
  return (quantities?.stations ?? []).filter(station => station.needed - station.consumed > 0)
}

export function lackingStationsOf(holdings: readonly ContainerStockStation[], quantities: TypeStationQuantities | null): LackingStation[] {
  if (holdings.length === 0 || quantities === null || holdings.some(holding => holding.locationId === null)) return []
  const lacking: LackingStation[] = []
  for (const station of jobStationsOf(quantities)) {
    if (station.locationId === null) continue
    const heldHere = holdings
      .filter(holding => holding.locationId === station.locationId)
      .reduce((total, holding) => total + holding.quantity, 0)
    const missing = station.needed - station.consumed - heldHere
    const heldElsewhere = holdings.some(holding => holding.locationId !== station.locationId)
    if (missing > 0 && heldElsewhere) lacking.push({ station, missing })
  }
  return lacking
}

export function itemIdsNotAtJobStation(
  items: readonly BomItem[],
  verifications: readonly ContainerVerification[],
  quantities: readonly TypeStationQuantities[] | null,
): Set<string> {
  const ids = new Set<string>()
  if (quantities === null) return ids
  const verificationByItemId = new Map(
    verifications.filter(line => LINE_VERIFICATION_STATUSES.includes(line.status)).map(line => [line.bomItemId, line]),
  )
  const quantitiesByTypeId = new Map(quantities.map(quantity => [quantity.typeId, quantity]))
  for (const item of items) {
    const verification = verificationByItemId.get(item.id)
    if (verification === undefined) continue
    if (lackingStationsOf(verification.stockStations ?? [], quantitiesByTypeId.get(item.typeId) ?? null).length > 0) ids.add(item.id)
  }
  return ids
}

export function materialNeedsAction(item: BomItem, notAtJobStation: ReadonlySet<string>): boolean {
  return item.remainingQuantity > 0 || notAtJobStation.has(item.id)
}

export function materialsOfFilter(items: readonly BomItem[], filter: MaterialFilter, notAtJobStation: ReadonlySet<string>): BomItem[] {
  if (filter === 'all') return [...items]
  return items.filter(item => materialNeedsAction(item, notAtJobStation) === (filter === 'toAct'))
}

export function containerProblemOf(verifications: readonly ContainerVerification[]): ContainerVerification | undefined {
  return verifications.find(line => CONTAINER_PROBLEM_STATUSES.includes(line.status))
}

export function missingContainerNamesOf(verifications: readonly ContainerVerification[]): string[] {
  return verifications.find(line => line.missingContainerNames.length > 0)?.missingContainerNames ?? []
}
