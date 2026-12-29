export type IntermediateStockProposalState = 'ready' | 'not_solo' | 'assets_unknown'

export type IntermediateStockUnknownReason =
  | 'personal_assets_not_synced'
  | 'container_not_found'
  | 'no_director'
  | 'corporation_assets_not_synced'
  | 'no_visible_division'
  | 'owner_without_corporation'

export interface IntermediateStockStationQuantity {
  locationId: number
  locationName: string
  systemName: string | null
  quantity: number
  onSite: boolean | null
}

export interface IntermediateStockProposalLine {
  bomItemId: string
  typeId: number
  typeName: string
  demandQuantity: number
  remainingQuantity: number
  personalQuantity: number
  containerQuantity: number | null
  stockQuantity: number
  proposedQuantity: number
  stockByStation: IntermediateStockStationQuantity[]
  plannedStationName: string | null
}

export interface IntermediateStockProposal {
  id: string
  state: IntermediateStockProposalState
  unknownReason: IntermediateStockUnknownReason | null
  lines: IntermediateStockProposalLine[]
}

export interface IntermediateStockSelection {
  bomItemId: string
  quantity: number
}

export type T2BlueprintCopyProposalState = 'ready' | 'not_solo' | 'assets_unknown' | 'invention_excluded'

export type T2BlueprintCopyUnknownReason =
  | 'blueprints_not_synced'
  | 'container_not_found'
  | 'no_director'
  | 'corporation_assets_not_synced'
  | 'no_visible_division'
  | 'owner_without_corporation'

export interface T2BlueprintCopyProposalLine {
  productTypeId: number
  typeName: string
  manufacturingRuns: number
  personalRuns: number
  containerRuns: number | null
  availableRuns: number
  proposedRuns: number
  declaredRuns: number
}

export interface T2BlueprintCopyProposal {
  id: string
  state: T2BlueprintCopyProposalState
  unknownReason: T2BlueprintCopyUnknownReason | null
  lines: T2BlueprintCopyProposalLine[]
}

export interface T2BlueprintToProvideLine {
  productTypeId: number
  typeName: string
  runs: number
}

export interface T2BlueprintsToProvide {
  id: string
  excludesInvention: boolean
  lines: T2BlueprintToProvideLine[]
}

export interface T2BlueprintCopySelection {
  productTypeId: number
  runs: number
}
