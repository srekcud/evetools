import type { PriceSource } from '@/stores/industry/types'
import type { ContributionStatus, ContributionType, GroupMemberRole, GroupMemberStatus } from './project'

export type ContributionValueSource = 'wallet_purchase' | 'jita_price' | 'launch_price' | 'donation'

export type UnclaimedStockAllocationMode = 'assign' | 'donate'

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

export type UnclaimedStockAllocationLine = {
  bomItemId: string
  typeName: string
  quantity: number
}

export type AllocateAllUnclaimedStockResult = {
  projectId: string
  mode: UnclaimedStockAllocationMode
  allocated: UnclaimedStockAllocationLine[]
  skipped: UnclaimedStockAllocationLine[]
}

export type MaterialValuePreview = {
  matchedQuantity: number
  matchedValue: number | null
  unmatchedQuantity: number
}

export type EditContributionInput = {
  quantity?: number
  estimatedValue?: number
  note?: string
}

export type GroupContribution = {
  id: string
  memberCharacterName: string | null
  memberId: string
  bomItemId: string | null
  bomItemTypeName: string | null
  type: ContributionType
  quantity: number
  walletBackedQuantity?: number | null
  estimatedValue: number | null
  estimatedValueSource?: PriceSource | null
  status: ContributionStatus
  isAutoDetected: boolean
  duplicatesDerived: boolean
  isVerified: boolean
  valuedAtJitaPrice: boolean
  valueSource?: ContributionValueSource | null
  awaitingQuantity?: number
  switchableToJitaPrice?: boolean
  reopenable: boolean
  editableByViewer?: boolean
  reviewableByViewer?: boolean
  reviewedByCharacterName: string | null
  reviewedAt: string | null
  note: string | null
  createdAt: string
}

// --- Members ---

export type GroupMember = {
  id: string
  characterName: string | null
  characterId: number | null
  corporationId: number | null
  corporationName: string | null
  role: GroupMemberRole
  status: GroupMemberStatus
  totalContributionValue: number | null
  contributionCount: number
  joinedAt: string
}

// --- Sales ---
