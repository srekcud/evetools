import type { ContainerCheckUnknownReason, ContainerVerificationStatus } from './project'

export type TransfersUnavailableReason = 'awaiting_sales' | 'unsold_products' | 'unclaimed_stock' | 'unknown_fees' | 'unknown_cost' | 'unknown_seller'

export type ProjectTransfer = {
  fromParticipantId: string
  fromName: string | null
  toParticipantId: string
  toName: string | null
  amount: number
  received: boolean
  journalVerified: boolean
  receivedAt: string | null
  canConfirm: boolean
}

export type ClosingChecksData = {
  pendingContributionCount: number
  unsoldProducts: { typeId: number; typeName: string; quantity: number }[]
  marginPercent: number | null
  transfersTotal: number | null
  transfersReceived: number | null
}

export type ProjectSettlement = {
  reference: string
  transfers: ProjectTransfer[] | null
  transfersUnavailableReason: TransfersUnavailableReason | null
  roundingGap: number
  checks: ClosingChecksData
}

// --- Container Verification ---

export type ContainerVerification = {
  bomItemId: string
  typeId: number
  typeName: string
  requiredQuantity: number
  containerQuantity: number | null
  consumedQuantity: number | null
  status: ContainerVerificationStatus
  unknownReason: ContainerCheckUnknownReason | null
  assetsSyncedAt: string | null
  missingContainerNames: string[]
  unknownLineNames: string[]
  stockStations?: ContainerStockStation[] | null
}

export type ContainerStockStation = {
  locationId: number | null
  stationName: string | null
  quantity: number
}

export type CorporationAssetsRefresh = {
  status: 'pending' | 'completed' | 'error' | 'up_to_date' | 'in_progress'
  error?: string
}

// --- Line Rental Rates ---

export type LineRentalRates = {
  id: string
  rates: Record<string, number>
}

export type LineRentalCategory =
  | 'component_t1'
  | 'module_t1'
  | 'ship_t1'
  | 'module_t2'
  | 'ship_t2'
  | 'capital_t1'
  | 'capital_t2'

export type LineRentalUnknownReason = 'unknown_category' | 'no_linked_job' | 'job_data_missing'

export type LineRentalSuggestion = {
  bomItemId: string
  suggestedValue: number | null
  unknownReason: LineRentalUnknownReason | null
  category: LineRentalCategory | null
  days: number | null
  runs: number | null
  dayFactor: number | null
  ratePerRun: number | null
}

// --- Input types for API calls ---
