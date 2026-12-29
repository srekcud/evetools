export type CourierQuoteStatus = 'ready' | 'no_purchases' | 'volume_unknown' | 'workshop_unknown' | 'route_unknown'

export type CourierTransportState = 'not_shipped' | 'waiting' | 'in_transit' | 'delivered' | 'failed' | 'unknown'

export interface CourierLine {
  bomLineId: string
  typeId: number
  typeName?: string | null
  purchasedQuantity: number
  transportState: CourierTransportState
}

export interface CourierContractFigures {
  contractId: number
  characterId: number
  state: CourierTransportState
  volume: number | null
  reward: number | null
  collateral: number | null
  startLocationId: number | null
  startLocationName: string | null
  endLocationId: number | null
  endLocationName: string | null
}

export interface CourierLinkedContract extends CourierContractFigures {
  issuedAt: string | null
  unknownReason: string | null
  linkedAt: string
}

export interface CourierCandidate extends CourierContractFigures {
  issuedAt: string
  matchesQuote: boolean
}

export interface CourierOtherOriginLine {
  solarSystemId: number
  solarSystemName: string | null
  typeId: number
  typeName: string | null
  quantity: number
}

export interface CourierUnknownOriginLine {
  typeId: number
  typeName: string | null
  quantity: number
}

export interface ProjectCourier {
  id: string
  volumeCubicMeters: number | null
  collateral: number | null
  reward: number | null
  jumps: number | null
  quoteStatus: CourierQuoteStatus
  missingVolumeTypeIds: number[]
  daysToComplete: number
  expirationDays: number
  originSolarSystemId: number | null
  originSolarSystemName: string | null
  courierHubSolarSystemId: number | null
  courierHubSolarSystemName: string | null
  workshopSolarSystemId: number | null
  workshopSolarSystemName: string | null
  canLink: boolean
  contract: CourierLinkedContract | null
  lines: CourierLine[]
  candidates: CourierCandidate[]
  otherOriginLines: CourierOtherOriginLine[]
  unknownOriginLines: CourierUnknownOriginLine[]
}

export type PurchaseDeliveryState = 'missing' | 'partial' | 'delivered' | 'unknown'

export type PurchaseOriginKind = 'jita' | 'other' | 'unknown'

export type ContainerStockState = 'known' | 'unknown' | 'none'

export interface PurchaseToDeliverRow {
  bomLineId: string
  typeId: number
  typeName: string | null
  originKind: PurchaseOriginKind
  solarSystemId: number | null
  solarSystemName: string | null
  purchasedQuantity: number
  missingQuantity: number | null
  deliveryState: PurchaseDeliveryState
}

export interface ProjectPurchasesToDeliver {
  id: string
  stockState: ContainerStockState
  purchaseCount: number
  rows: PurchaseToDeliverRow[]
}
