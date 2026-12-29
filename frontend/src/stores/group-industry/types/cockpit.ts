import type { PlacedActionJob } from './placedActions'
import type { GroupProjectStatus } from './project'

export type ProjectPhaseKey = 'prepare' | 'supply' | 'produce' | 'sell' | 'close'

export type ProjectPhaseState = 'done' | 'current' | 'blocked' | 'upcoming'

export type ProjectPhaseBlockedReasonCode = 'materials_missing' | 'jobs_unfinished'

export type ProjectNextActionCode =
  | 'project_completed'
  | 'settle_transfers'
  | 'copy_recap'
  | 'review_join_requests'
  | 'review_contributions'
  | 'start_project'
  | 'source_material'
  | 'deliver_purchases'
  | 'launch_job'
  | 'await_jobs'
  | 'start_selling'
  | 'record_sale'
  | 'complete_project'
  | 'nothing_to_do'

export type ProjectNextActionTab = 'materials' | 'contributions' | 'sales' | 'finances' | 'members'

export type ProjectPhase = {
  key: ProjectPhaseKey
  state: ProjectPhaseState
  counter: { done: number; total: number }
  blockedReason: { code: ProjectPhaseBlockedReasonCode; count: number } | null
}

export type ProjectNextAction = {
  code: ProjectNextActionCode
  blocked: boolean
  tab: ProjectNextActionTab | null
  targetStatus: GroupProjectStatus | null
  bomLineId: string | null
  typeId: number | null
  typeName: string | null
  quantity: number | null
  endsAt: string | null
  jobs: PlacedActionJob[]
}

export type ProjectPriceAlert = {
  typeId: number
  typeName: string
  quantity: number
  jitaUnitPrice: number
  breakEvenPerUnit: number
  gapPerUnit: number
}

export type OrderPositionState = 'first' | 'undercut' | 'unknown'

export type OrderPositionUnknownReason = 'market_not_followed' | 'no_market_data'

export type ProjectSellOrder = {
  orderId: number
  characterName: string
  typeId: number
  typeName: string
  volumeRemain: number
  locationId: number
  marketName: string | null
  price: number
  bestPrice: number | null
  rank: number | null
  state: OrderPositionState
  unknownReason: OrderPositionUnknownReason | null
  undercutSince: string | null
  suggestedPrice: number | null
}

export type ProjectSellOrders = {
  projectId: string
  orders: ProjectSellOrder[]
  charactersToReconnect: string[]
  syncedAt: string | null
}

export type ProjectCockpit = {
  projectId: string
  status: GroupProjectStatus
  phases: ProjectPhase[]
  nextAction: ProjectNextAction
  purchasesToDeliverCount: number
  purchasesToDeliverUnknownCount: number
  priceAlert: ProjectPriceAlert | null
  undercutOrders: ProjectSellOrder[]
}
