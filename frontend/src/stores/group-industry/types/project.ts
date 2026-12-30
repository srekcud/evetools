import type { components } from '@/types/api.generated'

export type GroupProjectStatus = 'draft' | 'published' | 'in_progress' | 'selling' | 'completed'

export type GroupMemberRole = 'owner' | 'admin' | 'member'

export type GroupMemberStatus = 'pending' | 'accepted' | 'removed'

export type ContributionType = 'material' | 'job_install' | 'bpc' | 'line_rental' | 'courier'

export type ContributionStatus = 'pending' | 'approved' | 'rejected'

export type ContainerVerificationStatus =
  | 'verified'
  | 'partial'
  | 'missing'
  | 'container_not_found'
  | 'container_in_hidden_division'
  | 'corporation_assets_stale'
  | 'unknown'

export type ContainerCheckUnknownReason = 'owner_without_corporation' | 'corporation_assets_not_synced' | 'no_visible_division' | 'no_director' | 'job_consumption_unknown'


// --- Project ---

export type GroupProjectItem = {
  typeId: number
  typeName: string
  meLevel: number
  teLevel: number
  runs: number
}

export type ProjectTemplate = {
  id: string
  name: string
  items: GroupProjectItem[]
  blacklistGroupIds: number[]
  blacklistTypeIds: number[]
  acceptsOutsideFavoriteSystem: boolean
  excludesInvention: boolean
  minimumOutsideSaving: number
  sellStructureId: number | null
  sellStructureName: string | null
  sharedWithCorporation: boolean
  ownerName: string | null
  isOwn: boolean
  usageCount: number
  createdAt: string
}

export type SaveProjectTemplateInput = {
  projectId: string
  name: string
  sharedWithCorporation: boolean
}

export type GroupProject = {
  id: string
  name: string | null
  status: GroupProjectStatus
  shortLinkCode: string
  containerNames: string[]
  private: boolean
  personalUse?: boolean
  solo?: boolean
  planStatus?: 'ready' | 'computing' | 'failed'
  planError?: string | null
  acceptsOutsideFavoriteSystem: boolean
  excludesInvention: boolean
  minimumOutsideSaving: number
  producerCharacterIds?: number[] | null
  sellStructureId: number | null
  sellStructureName: string | null
  notes: string | null
  ownerCharacterName: string
  ownerCorporationId: number | null
  membersCount: number
  contributionsCount: number
  items: GroupProjectItem[]
  totalBomValue: number | null
  fulfillmentPercent: number
  approvedContributionValue: number | null
  pendingContributionCount?: number | null
  brokerFeePercent: number | null
  salesTaxPercent: number | null
  lineRentalRatesOverride: Record<string, number> | null
  blacklistGroupIds: number[]
  blacklistTypeIds: number[]
  createdAt: string
  myRole: GroupMemberRole | null
  myStatus: 'accepted' | 'pending' | null
}

// --- BOM ---

export type ProjectBomLine = components['schemas']['ProjectBomLine']
export type BomItem = ProjectBomLine
export type JobGroup = NonNullable<BomItem['jobGroup']>
export type JobMatch = BomItem['jobMatches'][number]
export type JobLocations = NonNullable<JobMatch['locations']>
export type JobLocation = JobLocations['blueprint']
export type JobLocationStatus = JobLocation['status']
export type ProjectPurchase = BomItem['purchases'][number]
export type LineReservation = BomItem['reservations'][number]
export type PendingContribution = BomItem['pendingContributions'][number]
export type InventionConfidence = NonNullable<BomItem['inventionConfidence']>

export type MatchJobsResult = components['schemas']['MatchJobsResult']
export type CharacterMatchFailure = MatchJobsResult['failedCharacters'][number]
export type LineMatchFailure = MatchJobsResult['failedLines'][number]
export type LineMatchFailureReason = LineMatchFailure['reason']
export type MatchJobsFailures = Pick<MatchJobsResult, 'failedCharacters' | 'failedLines'>
