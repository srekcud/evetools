export type StationTransferCarrierKind = 'courier' | 'jump_bridge' | 'pilot'

export type StationTransferState = 'awaiting_departure' | 'in_transit' | 'arrived' | 'unknown'

export type StationTransferSource = 'assets' | 'declared' | 'pending'

export interface StationTransferPlace {
  solarSystemId: number
  solarSystemName: string | null
  locationId: number | null
  stationName: string | null
}

export interface StationTransferLine {
  typeId: number
  typeName: string
  quantity: number
  volume: number | null
  departed: number | null
  arrived: number | null
  inTransit: number | null
  departureSource: Exclude<StationTransferSource, 'pending'>
  arrivalSource: StationTransferSource
  unknownReason: string | null
}

export interface ProjectStationTransfer {
  id: string
  routeId: string
  legIndex: number
  legCount: number
  from: StationTransferPlace
  to: StationTransferPlace
  carrier: { kind: StationTransferCarrierKind; characterId: number | null; contractId: number | null }
  declaredBy: string
  declaredAt: string
  expectedArrivalAt: string
  arrivedAt: string | null
  state: StationTransferState
  volume: number | null
  unknownReason: string | null
  lines: StationTransferLine[]
}

export interface DeclareStationTransferInput {
  fromSolarSystemId: number
  fromLocationId: number | null
  toSolarSystemId: number
  toLocationId: number | null
  lines: { typeId: number; quantity: number }[]
  carrierCharacterId: number | null
  contractId: number | null
}

export interface ProjectTransportLegPlace {
  locationId: number | null
  stationName: string | null
  solarSystemId: number | null
  solarSystemName: string | null
}

export type ProjectTransportLegLineState = 'ready' | 'in_production' | 'in_transit'

export type ProjectTransportLegLineSource = 'purchase' | 'project' | 'personal_stock' | 'transfer'

export interface ProjectTransportLegLine {
  typeId: number
  typeName: string
  quantity: number | null
  state: ProjectTransportLegLineState
  source: ProjectTransportLegLineSource
  readyAt: string | null
  unitVolume: number | null
  volume: number | null
  unknownReason: string | null
}

export interface ProjectTransportLeg {
  key: string
  departure: ProjectTransportLegPlace
  arrival: ProjectTransportLegPlace
  access: 'granted' | 'unknown'
  carrierCharacterIds: number[]
  volume: number | null
  lines: ProjectTransportLegLine[]
}

export interface ProjectTransportLegsUnreadable {
  typeId: number
  typeName: string
  locationId: number | null
  reason: string
}

export interface ProjectTransportLegs {
  personalStockUnknownReason: string | null
  unreadable: ProjectTransportLegsUnreadable[]
  legs: ProjectTransportLeg[]
}
