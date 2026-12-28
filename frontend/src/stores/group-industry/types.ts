/**
 * Shared type definitions for the group industry module.
 * Types mirror the API resource DTOs from src/ApiResource/GroupIndustry/.
 */

import type { InventionUnknownReason, PriceSource, ProfitMarginInventionOption } from '@/stores/industry/types'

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

export type SaleChannel = 'market' | 'contract'

export type GroupSale = {
  id: string
  typeId: number
  typeName: string
  quantity: number
  unitPrice: number
  totalPrice: number
  venue: string | null
  channel: SaleChannel
  soldAt: string
  recordedByCharacterName: string | null
  sellerCharacterId: number | null
  sellerCharacterName: string | null
  linkedToWalletTransaction: boolean
  heldByViewer?: boolean
  contractId?: number | null
  contractFees?: number | null
  createdAt: string
}

export type GroupSaleSuggestion = {
  transactionId: string
  typeId: number
  typeName: string
  quantity: number
  unitPrice: number
  totalPrice: number
  date: string
  sellerCharacterId: number
  sellerCharacterName: string
  locationId: number
  possibleDuplicateSaleIds: string[]
}

// --- Distribution ---

export type MemberDistribution = {
  memberId: string
  characterName: string | null
  totalCostsEngaged: number | null
  materialCosts: number | null
  jobInstallCosts: number | null
  bpcCosts: number | null
  lineRentalCosts: number | null
  courierCosts: number | null
  sharePercent: number | null
  profitPart: number | null
  payoutTotal: number | null
}

export type UnsoldProduct = {
  typeId: number
  typeName: string
  unsoldQuantity: number
  lastUnitPrice: number | null
}

export type UnmatchedSale = {
  typeId: number
  typeName: string
  quantity: number
  revenue: number
}

export type SellForecastMarket = {
  name: string
  unitPrice: number | null
  coveragePercent: number | null
  feeRate: number | null
  netUnitPrice: number | null
  netRevenue: number | null
  daysToSell: number | null
}

export type SellForecastProduct = {
  typeId: number
  typeName: string
  quantity: number
  structure: SellForecastMarket | null
  jita: SellForecastMarket
}

export type SellForecast = {
  projectId: string
  sellStructure: { id: number; name: string } | null
  products: SellForecastProduct[]
  totals: {
    structureNetRevenue: number | null
    jitaNetRevenue: number | null
    structureUnknownProductCount: number
    jitaUnknownProductCount: number
    remainingCost: number | null
    remainingCostUnknownLineCount: number
    structureProfit: number | null
    jitaProfit: number | null
  }
}

export type UnclaimedStockLine = {
  bomLineId: string
  typeId: number
  typeName: string
  quantity: number
}

export type Distribution = {
  id: string
  totalRevenue: number
  brokerFee: number | null
  salesTax: number | null
  netRevenue: number | null
  totalProjectCost: number | null
  committedCost?: number | null
  marginPercent: number | null
  awaitingSales: boolean
  unsoldProducts: UnsoldProduct[]
  unmatchedSales?: UnmatchedSale[]
  projectedMarginPercent: number | null
  breakEvenPerUnit?: number | null
  breakEvenUnknownReason?: string | null
  costPerUnit?: number | null
  costPerUnitUnknownReason?: string | null
  unclaimedStockLines?: UnclaimedStockLine[]
  marketRevenue?: number
  contractRevenue?: number
  contractFees?: number | null
  surplusStored?: boolean
  storedSurplusValue?: number | null
  members: MemberDistribution[]
}

export type ContractSaleCandidate = {
  contractId: number
  typeId: number
  typeName: string
  quantity: number
  price: number
  unitPrice: number
  completedAt: string
  sellerCharacterId: number
  sellerCharacterName: string
  contractFees: number | null
}

export type ContractSaleSuggestions = {
  projectId: string
  candidates: ContractSaleCandidate[]
  unreadableCharacters: { characterId: number; reason: string }[]
}

// --- Settlement ---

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

export type UpdateGroupProjectInput = Partial<GroupProject> & {
  blacklistCategoryKeys?: string[]
  inventionDecryptors?: Record<number, number | null>
}

export type CreateGroupProjectInput = {
  name?: string
  private: boolean
  personalUse?: boolean
  items: { typeId: number; typeName: string; meLevel: number; teLevel: number; runs: number; inventionSourceTypeId?: number; inventionDecryptorTypeId?: number }[]
  blacklistCategoryKeys?: string[]
  blacklistGroupIds?: number[]
  blacklistTypeIds?: number[]
  containerNames?: string[]
  lineRentalRatesOverride?: Record<string, number>
  brokerFeePercent?: number
  salesTaxPercent?: number
  acceptsOutsideFavoriteSystem: boolean
  excludesInvention?: boolean
  minimumOutsideSaving: number
  producerCharacterIds?: number[]
  templateId?: string
  sellStructureId?: number
}

export type AvailableJob = {
  esiJobId: number
  blueprintTypeId: number
  productTypeId: number
  productTypeName: string | null
  runs: number
  cost: number | null
  status: string
  startDate: string
  endDate: string | null
  characterName: string
  linkedToBomLineId: string | null
  linkedToBomLineName: string | null
  matchId: string | null
  linkedRuns: number
  remainingRuns: number
  linkableBomLineIds: string[]
  linkedToAnotherProject: boolean
}

export type PurchaseSuggestion = {
  transactionId: number
  transactionUuid: string
  typeId: number
  typeName: string | null
  quantity: number
  unitPrice: number
  totalPrice: number
  date: string
  characterName: string
  locationId: number | null
  alreadyLinked: boolean
}

export type WalletReadingStatus = 'read' | 'never_read' | 'missing_scope' | 'no_token'

export type WalletReading = {
  characterName: string
  status: WalletReadingStatus
  readAt: string | null
  nextReadAt: string | null
}

export type WalletRefreshResult = {
  queuedCharacters: number
  notDueCharacters: number
}

export type PurchaseSuggestions = {
  suggestions: PurchaseSuggestion[]
  totalCount: number
  walletReadings: WalletReading[]
}

export type GroupSaleSuggestionList = {
  id: string
  suggestions: GroupSaleSuggestion[]
  walletReadings: WalletReading[]
}

export type LinkedTransactionPurchaseInput = {
  transactionId: string
}

export type ManualPurchaseInput = {
  typeId: number
  quantity: number
  unitPrice: number
}

export type CreatePurchaseInput = LinkedTransactionPurchaseInput | ManualPurchaseInput

export type SubmitContributionInput = {
  type: ContributionType
  bomItemId?: string
  quantity: number
  estimatedValue?: number
  valueSource?: ContributionValueSource
  note?: string
}

export type RecordSaleInput = {
  typeId: number
  typeName: string
  quantity: number
  unitPrice: number
  venue?: string
  channel?: SaleChannel
  soldAt?: string
  sellerCharacterId?: number
}

export type UpdateSaleInput = {
  typeId?: number
  typeName?: string
  quantity?: number
  unitPrice?: number
  venue?: string
  channel?: SaleChannel
  soldAt?: string
  sellerCharacterId?: number
}

export type RecordSaleFromWalletTransactionInput = {
  transactionId: string
  quantity?: number
}

export type RecordedWalletSalesFailure = {
  transactionId: string
  message: string
}

export type RecordedWalletSales = {
  recorded: GroupSale[]
  failures: RecordedWalletSalesFailure[]
}

// --- Cockpit ---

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

export type ChainStage = 'blueprint' | 'material' | 'component' | 'product' | 'sale'

export type ChainActivity = 'manufacturing' | 'reaction' | 'copy' | 'invention'

export type ChainStatus = 'done' | 'active' | 'todo' | 'missing_materials' | 'blocked' | 'unknown'

export type ChainCostState = 'none' | 'unknown' | 'known'

export type PlannedStructureStatus =
  | 'assigned'
  | 'best_in_favorite_system'
  | 'best_configured'
  | 'best_outside_favorite_system'
  | 'best_by_total_cost'

export type ChainSupplier = {
  participantId: string
  characterName: string | null
  type: ContributionType
  quantity: number
}

export type ChainJob = {
  esiJobId: number
  status: string
  runs: number
  characterName: string | null
  endDate: string | null
  cost: number | null
  facilityName: string | null
  locations?: JobLocations | null
}

export type ChainPlannedStructure = {
  name: string | null
  status: PlannedStructureStatus
}

export type ChainPlannedCopyDuration = {
  seconds: number | null
  missingData: ProjectMissingData[]
  characterName: string | null
}

export type ChainStepMarkState = 'launched' | 'done'

export type ChainStepMark = {
  state: ChainStepMarkState
  runs: number
}

export type ChainSkillGap = {
  skillId: number
  skillName: string | null
  requiredLevel: number
  heldLevel: number | null
}

export type ChainNode = {
  id: string
  stage: ChainStage
  parentId: string | null
  typeId: number | null
  typeName: string | null
  blueprintName: string | null
  skillGaps: ChainSkillGap[]
  activity: ChainActivity | null
  runs: number | null
  meLevel: number | null
  teLevel: number | null
  requiredQuantity: number | null
  fulfilledQuantity: number | null
  level: number | null
  status: ChainStatus
  costState: ChainCostState
  realCost: number | null
  suppliers: ChainSupplier[]
  jobs: ChainJob[]
  structures: string[]
  plannedStructure: ChainPlannedStructure | null
  plannedCopyDuration: ChainPlannedCopyDuration | null
  soldQuantity: number | null
  grossRevenue: number | null
  mark: ChainStepMark | null
}

export type ProjectChain = {
  id: string
  nodes: ChainNode[]
}

export interface ProjectMissingData {
  reason: string
  typeId: number | null
}

export interface ProjectPartialPriceWarning {
  reason: string
  typeId: number
  coveragePercent: number
}

export type ResearchVerdict = 'worth' | 'not_worth' | 'unknown'

export interface ResearchDuration {
  targetLevel: number
  seconds: number | null
  missingData: ProjectMissingData[]
}

export interface ResearchCost {
  amount: number | null
  missingData: ProjectMissingData[]
}

export interface ResearchRow {
  typeId: number
  typeName: string | null
  currentLevel: number
  targetLevel: number
  runs: number
  materialSaving: number | null
  researchCost: number | null
  net: number | null
  verdict: ResearchVerdict
  missingData: ProjectMissingData[]
  meResearchDuration: ResearchDuration
  teResearchDuration: ResearchDuration | null
  teResearchCost: ResearchCost | null
}

export interface ProjectResearch {
  id: string
  rows: ResearchRow[]
}

export type ProjectInventionOption = Omit<ProfitMarginInventionOption, 'bestMargin'>

export interface ProjectInventionProduct {
  typeId: number
  typeName: string | null
  runs: number
  me: number
  te: number
  selectedDecryptorTypeId: number | null
  planningFallback: InventionPlanningFallback
  ignoredEfficiency?: { me: number, te: number, keptMe: number, keptTe: number } | null
  invention: {
    baseProbability: number | null
    unknownReason: InventionUnknownReason | null
    datacores: (string | null)[]
    datacoresCostPerAttempt: number | null
    inventor: { characterId: string, characterName: string, skillsKnown: boolean } | null
    options: ProjectInventionOption[]
  }
}

export type InventionPlanningFallback = 'none' | 'no_inventor' | 'unknown_skills'

export interface ProjectInvention {
  id: string
  appliedInventor: { characterId: string, characterName: string } | null
  products: ProjectInventionProduct[]
}

export type MaterialSourcingSide = 'jita' | 'structure' | 'unknown'

export interface MaterialSourcingRow {
  typeId: number
  typeName: string
  quantity: number
  volumePerUnit: number | null
  jumps: number | null
  jitaTotal: number | null
  importTotal: number | null
  jitaWithImportTotal: number | null
  structureTotal: number | null
  bestTotal: number | null
  side: MaterialSourcingSide
  structureFallback: boolean
  saving: number | null
  missingData: ProjectMissingData[]
  warnings: ProjectPartialPriceWarning[]
}

export interface MaterialSourcingTotals {
  jitaWithImport: number | null
  structure: number | null
  best: number | null
}

export interface ProjectMaterialSourcing {
  id: string
  importIskPerCubicMeterJump: number
  courierIskPerCubicMeter: number | null
  jumpBridgeIskPerCubicMeter: number | null
  courierHubSolarSystemName: string | null
  structureId: number | null
  structureName: string | null
  structureSynced: boolean
  structureLastSync: string | null
  hasReservations: boolean
  startedJobConsumptionUnknown?: boolean
  totals: MaterialSourcingTotals
  rows: MaterialSourcingRow[]
}

export type MineralPlanChoice = 'minerals' | 'ore_mix'

export type MineralPlanMarket = 'jita' | 'structure'

export type MineralPlanUnavailableReason =
  | 'no_mineral'
  | 'profile_missing'
  | 'profile_failed'
  | 'profile_levels_unknown'
  | 'no_usable_ore'
  | 'uncovered_mineral'

export interface MineralPlanMinerals {
  deliveredCost: number | null
  volume: number | null
  missingData: ProjectMissingData[]
}

export interface MineralPlanOreLine {
  typeId: number
  typeName: string
  lots: number
  quantity: number
  volume: number | null
  deliveredCost: number | null
  market: MineralPlanMarket
  structureFallback: boolean
}

export interface MineralPlanDirectLine {
  typeId: number
  typeName: string
  quantity: number
  deliveredCost: number | null
  market: MineralPlanMarket
}

export interface MineralPlanSurplusLine {
  typeId: number
  typeName: string
  quantity: number
  jitaBuyValue: number | null
}

export interface MineralPlanOreMix {
  deliveredCost: number | null
  volume: number | null
  refineryTax: number | null
  excludesRefineryTax: boolean
  missingData: ProjectMissingData[]
  warnings: ProjectPartialPriceWarning[]
  ores: MineralPlanOreLine[]
  direct: MineralPlanDirectLine[]
  surplus: MineralPlanSurplusLine[]
  surplusValue: number | null
  indicativeNetCost: number | null
}

export interface MineralPlanUnknownFamily {
  skillTypeId: number
  skillName: string
}

export interface ProjectMineralPlan {
  id: string
  choice: MineralPlanChoice
  minerals: MineralPlanMinerals
  oreMix: MineralPlanOreMix | null
  unavailableReason: MineralPlanUnavailableReason | null
  unpricedOreCount: number
  unknownFamilies: MineralPlanUnknownFamily[]
  startedJobConsumptionUnknown?: boolean
}

export type ReactionStepInput = {
  typeId: number
  typeName: string | null
  quantityPerRun: number
  totalQuantity: number
  isFuelBlock: boolean
}

export type ReactionStep = {
  typeId: number
  typeName: string
  runs: number
  producedQuantity: number
  surplusQuantity: number | null
  neededQuantity: number | null
  outputPerRun: number | null
  baseSecondsPerRun: number | null
  baseTotalSeconds: number | null
  inputs: ReactionStepInput[] | null
}

export type ProjectReactionSteps = {
  id: string
  steps: ReactionStep[]
}

export type PlanningActivity = 'manufacturing' | 'reaction' | 'copy'

export type PlanningWaitKind = 'waiting_job' | 'waiting_materials' | 'unknown'

export type PlanningUnscheduledReason = 'no_eligible_worker' | 'dependency_unscheduled' | 'duration_unknown' | 'invention_not_planned'

export type PlanningWait = {
  kind: PlanningWaitKind
  names: string[]
  lateSeconds: number
}

export type PlanningJob = {
  lineId: string
  typeId: number
  typeName: string
  blueprintName: string | null
  activity: PlanningActivity
  runs: number
  planned: { start: string; end: string } | null
  real: { start: string; end: string; status: 'done' | 'active' } | null
  wait: PlanningWait | null
}

export type PlanningCharacter = {
  characterName: string
  skillsUnknown: boolean
  slots: { manufacturing: number; reaction: number; science: number } | null
  skills: { industry: number; advancedIndustry: number; reactions: number } | null
  endsAt: string | null
  jobs: PlanningJob[]
}

export type PlanningUnscheduled = {
  lineId: string
  typeName: string
  blueprintName: string | null
  reason: PlanningUnscheduledReason
}

export type ProjectPlanning = {
  id: string
  anchor: string
  structureTimeBonusIncluded: boolean
  plannedEnd: string | null
  expectedEnd: string | null
  delaySeconds: number | null
  delayCause: PlanningWait | null
  lanesShown: boolean
  characters: PlanningCharacter[]
  jobs: PlanningJob[]
  unscheduled: PlanningUnscheduled[]
}

export type CourierQuoteStatus = 'ready' | 'no_purchases' | 'volume_unknown' | 'workshop_unknown' | 'route_unknown'

export type CourierTransportState = 'not_shipped' | 'waiting' | 'in_transit' | 'delivered' | 'failed' | 'unknown'

export interface CourierLine {
  bomLineId: string
  typeId: number
  typeName?: string | null
  purchasedQuantity: number
  transportState: CourierTransportState
}

export interface CourierContractFigures {
  contractId: number
  characterId: number
  state: CourierTransportState
  volume: number | null
  reward: number | null
  collateral: number | null
  startLocationId: number | null
  startLocationName: string | null
  endLocationId: number | null
  endLocationName: string | null
}

export interface CourierLinkedContract extends CourierContractFigures {
  issuedAt: string | null
  unknownReason: string | null
  linkedAt: string
}

export interface CourierCandidate extends CourierContractFigures {
  issuedAt: string
  matchesQuote: boolean
}

export interface CourierOtherOriginLine {
  solarSystemId: number
  solarSystemName: string | null
  typeId: number
  typeName: string | null
  quantity: number
}

export interface CourierUnknownOriginLine {
  typeId: number
  typeName: string | null
  quantity: number
}

export interface ProjectCourier {
  id: string
  volumeCubicMeters: number | null
  collateral: number | null
  reward: number | null
  jumps: number | null
  quoteStatus: CourierQuoteStatus
  missingVolumeTypeIds: number[]
  daysToComplete: number
  expirationDays: number
  originSolarSystemId: number | null
  originSolarSystemName: string | null
  courierHubSolarSystemId: number | null
  courierHubSolarSystemName: string | null
  workshopSolarSystemId: number | null
  workshopSolarSystemName: string | null
  canLink: boolean
  contract: CourierLinkedContract | null
  lines: CourierLine[]
  candidates: CourierCandidate[]
  otherOriginLines: CourierOtherOriginLine[]
  unknownOriginLines: CourierUnknownOriginLine[]
}

export type PurchaseDeliveryState = 'missing' | 'partial' | 'delivered' | 'unknown'

export type PurchaseOriginKind = 'jita' | 'other' | 'unknown'

export type ContainerStockState = 'known' | 'unknown' | 'none'

export interface PurchaseToDeliverRow {
  bomLineId: string
  typeId: number
  typeName: string | null
  originKind: PurchaseOriginKind
  solarSystemId: number | null
  solarSystemName: string | null
  purchasedQuantity: number
  missingQuantity: number | null
  deliveryState: PurchaseDeliveryState
}

export interface ProjectPurchasesToDeliver {
  id: string
  stockState: ContainerStockState
  purchaseCount: number
  rows: PurchaseToDeliverRow[]
}

export interface StationQuantity {
  locationId: number | null
  stationName: string | null
  needed: number
  consumed: number
  inProduction: number
  onSite: number | null
  out: number | null
  toBring: number | null
  inTransit: number | null
  unknownReason: string | null
}

export interface TypeStationQuantities {
  typeId: number
  typeName: string
  lineIds: string[]
  unknownReason: string | null
  stations: StationQuantity[] | null
}

export type StructureHealthState = 'ok' | 'low-fuel' | 'offline-service' | 'unknown'

export interface StructureHealthRow {
  structureId: string
  name: string
  kind: string
  state: StructureHealthState
  fuelDays: number | null
  offlineServices: string[]
  facilityTaxPercent: number | null
}

export interface ProjectStructureHealth {
  id: string
  lowFuelThresholdDays: number
  rows: StructureHealthRow[]
}

export interface ProjectReferenceRow {
  productTypeId: number
  projectId: string
  completedAt: string
  units: number | null
  unitCost: number | null
  marginPercent: number | null
}

export interface ProjectReferences {
  id: string
  rows: ProjectReferenceRow[]
}

export interface ProjectSurplusLine {
  lineId: string
  typeId: number
  typeName: string
  requiredQuantity: number
  contributedQuantity: number
  surplusQuantity: number
  unitPrice: number | null
  surplusValue: number | null
  source: 'contribution' | 'production'
}

export interface ProjectSurplus {
  id: string
  totalValue: number | null
  stored: boolean
  storedAt: string | null
  storedBy: string | null
  lines: ProjectSurplusLine[]
}

export interface ProjectActivityEvent {
  id: string
  kind: string
  occurredAt: string
  data: Record<string, unknown>
}

export interface ProjectRunningJob {
  characterName: string
  typeId: number
  typeName: string
  jobCount: number
  runs: number
  startedAt: string | null
  endsAt: string
  cost: number | null
}

export interface ProjectActivity {
  events: ProjectActivityEvent[]
  runningJobs: ProjectRunningJob[]
}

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

export interface JobsSyncInstaller {
  name: string
  isViewer: boolean
  lastSyncedAt: string | null
}

export interface ProjectJobsSync {
  id: string
  intervalSeconds: number
  installers: JobsSyncInstaller[]
}

export interface UnassignedJobCandidate {
  projectId: string
  projectName: string | null
  lineId: string
  lineName: string
  remainingRuns: number
  score: number
  signals: string[]
  oversized: boolean
}

export interface UnassignedJob {
  esiJobId: number
  characterName: string
  blueprintTypeId: number
  productTypeId: number
  productTypeName: string | null
  runs: number
  activityId: number
  stationId: number | null
  stationName: string | null
  startDate: string
  endDate: string
  status: string
  candidates: UnassignedJobCandidate[]
}

export type WorkTypeKey = 'reaction' | 'components' | 'hulls' | 'final_products' | 'blueprints'

export type WorkStationLockReason = 'job_launched' | 'purchase_made'

export type WorkTransportLeg = {
  kind: 'courier' | 'jump_bridge' | 'to_hub'
  fromStructureId: string | null
  toStructureId: string | null
  cubicMeters: number
  cost: number | null
}

export type WorkStationRow = {
  structureId: string
  name: string | null
  kind: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  inFavoriteSystem: boolean
  jumps: number | null
  materialBonusPercent: number
  facilityTaxPercent: number | null
  materialsCost: number | null
  installationCost: number | null
  transportCost: number | null
  transportLegs: WorkTransportLeg[]
  totalCost: number | null
  delta: number | null
  missingData: ProjectMissingData[]
  productCategory: string | null
  rigs: WorkStationRig[]
  noRigForProduct: boolean
}

export type WorkStationRig = {
  categories: string[]
  bonusPercent: number | null
}

export type WorkStationType = {
  workType: WorkTypeKey
  activity: 'manufacturing' | 'reaction' | 'copy'
  jobs: number
  runs: number
  recommendedStructureId: string | null
  chosenStructureId: string | null
  storedRecommendedStructureId: string | null
  choiceStale: boolean
  savingIfRecommended: number | null
  locked: boolean
  lockReason: WorkStationLockReason | null
  costsCompared: boolean
  rows: WorkStationRow[]
}

export type ProjectWorkStations = {
  id: string
  courierHubSolarSystemId: number | null
  courierHubSolarSystemName: string | null
  courierIskPerCubicMeter: number | null
  jumpBridgeIskPerCubicMeter: number | null
  workTypes: WorkStationType[]
  structuresToSpecify: StructureToSpecify[]
}

export type StructureToSpecify = {
  id: string
  name: string
  structureType: string
}

export type SetupSourcingChoice = 'build' | 'jita' | 'structure'

export type SourcingOption = {
  total: number | null
  perUnit: number | null
  price: number | null
  installation: number | null
  transport: number | null
  eligible: boolean
  availableQuantity: number | null
  structureId: string | null
  missingData: ProjectMissingData[]
  perUnitIfSurplusReused: number | null
  coveragePercent: number | null
}

export type SourcingRow = {
  typeId: number
  typeName: string | null
  stage: 'base' | 'reaction' | 'component' | 'hull'
  activity: 'manufacturing' | 'reaction' | null
  quantity: number
  runs: number | null
  surplus: number
  consumerStructureIds: string[]
  options: Partial<Record<SetupSourcingChoice, SourcingOption>>
  recommended: SetupSourcingChoice | null
  chosen: SetupSourcingChoice | null
  bought: boolean
  volumePerUnit: number | null
  savingIfSurplusReused: number | null
  choiceChangesWithoutImport: boolean
}

export type SourcingDecisions = {
  id: string
  rows: SourcingRow[]
  totals: {
    purchases: number | null
    installation: number | null
    transport: number | null
    total: number | null
    missingData: ProjectMissingData[]
  }
  boughtTypeIds: number[]
}

export type SetupMarketWrite = {
  typeId: number
  market: 'jita' | 'structure'
}

export type PlacedActionCode = 'launch_job' | 'source_material' | 'review_contributions' | 'review_join_requests'

export type ActionPlaceKind = 'station' | 'anywhere' | 'unknown'

export interface ActionPlace {
  kind: ActionPlaceKind
  locationId: number | null
  name: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  unknownReason: string | null
}

export type PlacedActionAccess = 'granted' | 'unknown'

export interface PlacedActionReservation {
  characterName: string | null
  quantity: number
}

export interface PlacedActionJob {
  characterName: string | null
  runs: number
  count: number
}

export interface PlacedAction {
  id: string
  projectId: string
  projectName: string | null
  code: PlacedActionCode
  bomLineId: string | null
  typeId: number | null
  typeName: string | null
  quantity: number | null
  place: ActionPlace
  here: boolean | null
  access: PlacedActionAccess | null
  reservedByOthers: PlacedActionReservation[]
  jobs: PlacedActionJob[]
}

export interface CharacterLocationRead {
  id: string
  eveCharacterId: number
  solarSystemId: number | null
  solarSystemName: string | null
  stationId: number | null
  structureId: number | null
  online: boolean | null
  lastLoginAt: string | null
}

export type StationTransferCarrierKind = 'courier' | 'jump_bridge' | 'pilot'

export type StationTransferState = 'awaiting_departure' | 'in_transit' | 'arrived' | 'unknown'

export type StationTransferSource = 'assets' | 'declared' | 'pending'

export interface StationTransferPlace {
  solarSystemId: number
  solarSystemName: string | null
  locationId: number | null
  stationName: string | null
}

export interface StationTransferLine {
  typeId: number
  typeName: string
  quantity: number
  volume: number | null
  departed: number | null
  arrived: number | null
  inTransit: number | null
  departureSource: Exclude<StationTransferSource, 'pending'>
  arrivalSource: StationTransferSource
  unknownReason: string | null
}

export interface ProjectStationTransfer {
  id: string
  routeId: string
  legIndex: number
  legCount: number
  from: StationTransferPlace
  to: StationTransferPlace
  carrier: { kind: StationTransferCarrierKind; characterId: number | null; contractId: number | null }
  declaredBy: string
  declaredAt: string
  expectedArrivalAt: string
  arrivedAt: string | null
  state: StationTransferState
  volume: number | null
  unknownReason: string | null
  lines: StationTransferLine[]
}

export interface DeclareStationTransferInput {
  fromSolarSystemId: number
  fromLocationId: number | null
  toSolarSystemId: number
  toLocationId: number | null
  lines: { typeId: number; quantity: number }[]
  carrierCharacterId: number | null
  contractId: number | null
}

export interface ProjectTransportLegPlace {
  locationId: number | null
  stationName: string | null
  solarSystemId: number | null
  solarSystemName: string | null
}

export type ProjectTransportLegLineState = 'ready' | 'in_production' | 'in_transit'

export type ProjectTransportLegLineSource = 'purchase' | 'project' | 'personal_stock' | 'transfer'

export interface ProjectTransportLegLine {
  typeId: number
  typeName: string
  quantity: number | null
  state: ProjectTransportLegLineState
  source: ProjectTransportLegLineSource
  readyAt: string | null
  unitVolume: number | null
  volume: number | null
  unknownReason: string | null
}

export interface ProjectTransportLeg {
  key: string
  departure: ProjectTransportLegPlace
  arrival: ProjectTransportLegPlace
  access: 'granted' | 'unknown'
  carrierCharacterIds: number[]
  volume: number | null
  lines: ProjectTransportLegLine[]
}

export interface ProjectTransportLegsUnreadable {
  typeId: number
  typeName: string
  locationId: number | null
  reason: string
}

export interface ProjectTransportLegs {
  personalStockUnknownReason: string | null
  unreadable: ProjectTransportLegsUnreadable[]
  legs: ProjectTransportLeg[]
}

export type LineBlueprintKind = 'bpc' | 'bpo'

export type LineBlueprintState = 'here' | 'elsewhere' | 'unknown'

export interface LineBlueprintTransferToMake {
  typeId: number
  typeName: string
  itemId: number
  quantity: number
  from: { locationId: number; name: string; solarSystemName: string | null }
  to: { locationId: number; name: string | null; solarSystemId: number | null; solarSystemName: string | null }
}

export interface LineBlueprintCandidate {
  bomLineId: string
  itemId: number
  typeId: number | null
  typeName: string | null
  kind: LineBlueprintKind | null
  runs: number | null
  materialEfficiency: number | null
  timeEfficiency: number | null
  state: LineBlueprintState
  unknownReason: string | null
  transferToMake: LineBlueprintTransferToMake | null
}

export interface ProjectLineBlueprint extends LineBlueprintCandidate {
  id: string
  attachedBy: string | null
  attachedAt: string
  stepPlace: ActionPlace
  blueprintPlace: { locationId: number | null; name: string | null; solarSystemName: string | null }
}

export interface AttachLineBlueprintInput {
  bomLineId: string
  itemId: number
}

export interface ProjectOverviewFlow {
  toBring: number
  onSite: number
  inProduction: number
  out: number
  done: number
}

export interface ProjectOverviewAwaited {
  name: string
  mine: boolean
  count: number
}

export interface ProjectOverview {
  projectId: string
  myRole: GroupMemberRole
  ownerName: string
  team: { name: string; role: GroupMemberRole }[]
  flow: ProjectOverviewFlow | null
  flowReason: string | null
  flowUnknown: number
  awaited: ProjectOverviewAwaited[]
}
