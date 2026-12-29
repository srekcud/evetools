import type { PriceSource } from '@/stores/industry/types'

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

export type JobGroup = 'blueprint' | 'component' | 'final'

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

export type JobLocationStatus = 'inside' | 'outside' | 'unknown'

export type JobLocation = {
  locationId: number | null
  kind: 'container' | 'hangar' | null
  name: string | null
  divisionName: string | null
  status: JobLocationStatus
  unknownReason: string | null
}

export type JobLocations = {
  blueprint: JobLocation
  output: JobLocation
}

export type JobMatch = {
  id: string
  bomLineId: string
  esiJobId: number
  cost: number | null
  status: string
  startDate?: string | null
  endDate: string | null
  runs: number
  successfulRuns?: number | null
  characterName: string | null
  matchedAt: string
  facilityId: number | null
  facilityName: string | null
  manual: boolean
  locations?: JobLocations | null
}

export type ProjectPurchase = {
  id: string
  bomLineId: string
  typeId: number
  quantity: number
  unitPrice: number
  totalPrice: number
  source: string
  transactionId: string | null
  createdAt: string
  isMine: boolean
  buyerName: string | null
}

export type CharacterMatchFailure = {
  characterName: string
  reason: string
  statusCode: number | null
}

export type LineMatchFailureReason = 'producer_missing_from_sde' | 'no_runs' | 'contribution_not_refreshed' | 'invention_data_missing'

export type LineMatchFailure = {
  typeId: number
  typeName: string
  reason: LineMatchFailureReason
}

export type MatchJobsResult = {
  jobMatches: JobMatch[]
  jobsCost: number | null
  syncedCharacters: number
  failedCharacters: CharacterMatchFailure[]
  failedLines: LineMatchFailure[]
}

export type MatchJobsFailures = Pick<MatchJobsResult, 'failedCharacters' | 'failedLines'>

export type LineReservation = {
  participantId: string
  characterName: string | null
  quantity: number
  isMine: boolean
  expiresAt: string
}

export type PendingContribution = {
  participantId: string
  characterName: string | null
  quantity: number
  isMine: boolean
}

export type InventionConfidence = {
  neededCopies: number
  chance: number
  attemptsFor80: number
  attemptsFor90: number
}

export type BomItem = {
  id: string
  typeId: number
  typeName: string
  requiredQuantity: number
  fulfilledQuantity: number
  remainingQuantity: number
  fulfillmentPercent: number
  estimatedPrice: number | null
  estimatedTotal: number | null
  estimatedPriceSource?: PriceSource | null
  launchPrice?: number | null
  unclaimedQuantity?: number | null
  unclaimedValue?: number | null
  isJob: boolean
  jobGroup: JobGroup | null
  activityType: string | null
  blueprintName?: string | null
  parentTypeId: number | null
  meLevel: number | null
  teLevel: number | null
  runs: number | null
  expectedBlueprintCopies?: number | null
  inventionConfidence?: InventionConfidence | null
  isFulfilled: boolean
  jobMatches: JobMatch[]
  matchedRuns: number
  purchases: ProjectPurchase[]
  purchasedQuantity: number
  reservations: LineReservation[]
  pendingContributions: PendingContribution[]
  reservedQuantity: number
  freeQuantity: number
  containerQuantity?: number | null
  containerStockState?: 'known' | 'unknown' | 'none'
}

// --- Contributions ---
