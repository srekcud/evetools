import type { components } from '@/types/api.generated'

export type ProjectSettlement = components['schemas']['IndustryProjectSettlement']

export type TransfersUnavailableReason = NonNullable<ProjectSettlement['transfersUnavailableReason']>

export type ProjectTransfer = NonNullable<ProjectSettlement['transfers']>[number]

export type ClosingChecksData = ProjectSettlement['checks']

// --- Container Verification ---

export type ContainerVerification = components['schemas']['ProjectContainerVerification']

export type ContainerVerificationStatus = ContainerVerification['status']

export type ContainerCheckUnknownReason = NonNullable<ContainerVerification['unknownReason']>

export type ContainerStockStation = NonNullable<ContainerVerification['stockStations']>[number]

export type CorporationAssetsRefresh = {
  status: 'pending' | 'completed' | 'error' | 'up_to_date' | 'in_progress'
  error?: string
}

// --- Line Rental Rates ---

export type LineRentalRates = components['schemas']['LineRentalRates']

export type LineRentalSuggestion = components['schemas']['LineRentalSuggestion']

export type LineRentalCategory = NonNullable<LineRentalSuggestion['category']>

export type LineRentalUnknownReason = NonNullable<LineRentalSuggestion['unknownReason']>

// --- Input types for API calls ---
