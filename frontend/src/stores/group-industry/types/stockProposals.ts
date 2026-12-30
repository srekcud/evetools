import type { components } from '@/types/api.generated'

export type IntermediateStockProposal = components['schemas']['ProjectIntermediateStockProposal']
export type IntermediateStockProposalState = IntermediateStockProposal['state']
export type IntermediateStockUnknownReason = NonNullable<IntermediateStockProposal['unknownReason']>
export type IntermediateStockProposalLine = IntermediateStockProposal['lines'][number]
export type IntermediateStockStationQuantity = IntermediateStockProposalLine['stockByStation'][number]

export interface IntermediateStockSelection {
  bomItemId: string
  quantity: number
}

export type T2BlueprintCopyProposal = components['schemas']['ProjectT2BlueprintCopyProposal']
export type T2BlueprintCopyProposalState = T2BlueprintCopyProposal['state']
export type T2BlueprintCopyUnknownReason = NonNullable<T2BlueprintCopyProposal['unknownReason']>
export type T2BlueprintCopyProposalLine = T2BlueprintCopyProposal['lines'][number]

export type T2BlueprintsToProvide = components['schemas']['ProjectT2BlueprintsToProvide']
export type T2BlueprintToProvideLine = T2BlueprintsToProvide['lines'][number]

export interface T2BlueprintCopySelection {
  productTypeId: number
  runs: number
}
