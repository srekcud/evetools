import type { components } from '@/types/api.generated'

export type ProjectCourier = components['schemas']['ProjectCourier']
export type CourierQuoteStatus = ProjectCourier['quoteStatus']
export type CourierLine = ProjectCourier['lines'][number]
export type CourierTransportState = CourierLine['transportState']
export type CourierLinkedContract = NonNullable<ProjectCourier['contract']>
export type CourierCandidate = ProjectCourier['candidates'][number]
export type CourierContractFigures = Pick<
  CourierCandidate,
  'contractId' | 'characterId' | 'state' | 'volume' | 'reward' | 'collateral' | 'startLocationId' | 'startLocationName' | 'endLocationId' | 'endLocationName'
>
export type CourierOtherOriginLine = ProjectCourier['otherOriginLines'][number]
export type CourierUnknownOriginLine = ProjectCourier['unknownOriginLines'][number]

export type ProjectPurchasesToDeliver = components['schemas']['ProjectPurchasesToDeliver']
export type PurchaseToDeliverRow = ProjectPurchasesToDeliver['rows'][number]
export type PurchaseDeliveryState = PurchaseToDeliverRow['deliveryState']
export type PurchaseOriginKind = PurchaseToDeliverRow['originKind']
export type ContainerStockState = ProjectPurchasesToDeliver['stockState']
