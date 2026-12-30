import type { components } from '@/types/api.generated'

export type GroupContribution = components['schemas']['IndustryProjectContribution']

export type ContributionValueSource = NonNullable<GroupContribution['valueSource']>

export type AllocateAllUnclaimedStockResult = components['schemas']['IndustryProjectUnclaimedStockAllocation']

export type UnclaimedStockAllocationMode = AllocateAllUnclaimedStockResult['mode']

export type UnclaimedStockAllocationLine = AllocateAllUnclaimedStockResult['allocated'][number]

export type AllocateUnclaimedStockInput = {
  bomItemId: string
  quantity: number
  mode: UnclaimedStockAllocationMode
  participantId?: string
}

export type AllocateAllUnclaimedStockInput = {
  mode: UnclaimedStockAllocationMode
  participantId?: string
}

export type MaterialValuePreview = components['schemas']['MaterialValuePreview']

export type EditContributionInput = {
  quantity?: number
  estimatedValue?: number
  note?: string
}

// --- Members ---

export type GroupMember = components['schemas']['ProjectParticipant']
