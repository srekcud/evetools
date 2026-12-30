import type { components } from '@/types/api.generated'

export type ProjectCockpit = components['schemas']['ProjectCockpit']
export type ProjectPhase = components['schemas']['IndustryWorkshopProject']['phases'][number]
export type ProjectPhaseKey = ProjectPhase['key']
export type ProjectPhaseState = ProjectPhase['state']
export type ProjectPhaseBlockedReasonCode = NonNullable<ProjectPhase['blockedReason']>['code']
export type ProjectNextActionTab = NonNullable<components['schemas']['IndustryAction']['tab']>
export type ProjectPriceAlert = NonNullable<ProjectCockpit['priceAlert']>

export type ProjectSellOrders = components['schemas']['ProjectSellOrders']
export type ProjectSellOrder = ProjectSellOrders['orders'][number]
export type OrderPositionState = ProjectSellOrder['state']
export type OrderPositionUnknownReason = NonNullable<ProjectSellOrder['unknownReason']>
