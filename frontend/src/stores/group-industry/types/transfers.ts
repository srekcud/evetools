import type { components } from '@/types/api.generated'

export type ProjectStationTransfer = components['schemas']['ProjectStationTransfer']

export type StationTransferCarrierKind = ProjectStationTransfer['carrier']['kind']

export type StationTransferState = ProjectStationTransfer['state']

export type StationTransferPlace = ProjectStationTransfer['from']

export type StationTransferLine = ProjectStationTransfer['lines'][number]

export type StationTransferSource = StationTransferLine['arrivalSource']

export interface DeclareStationTransferInput {
  fromSolarSystemId: number
  fromLocationId: number | null
  toSolarSystemId: number
  toLocationId: number | null
  lines: { typeId: number; quantity: number }[]
  carrierCharacterId: number | null
  contractId: number | null
}

export type ProjectTransportLegs = components['schemas']['ProjectTransportLegs']
export type ProjectTransportLeg = ProjectTransportLegs['legs'][number]
export type ProjectTransportLegPlace = ProjectTransportLeg['departure']
export type ProjectTransportLegLine = ProjectTransportLeg['lines'][number]
export type ProjectTransportLegLineState = ProjectTransportLegLine['state']
export type ProjectTransportLegLineSource = ProjectTransportLegLine['source']
export type ProjectTransportLegsUnreadable = ProjectTransportLegs['unreadable'][number]
