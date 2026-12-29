import type { components } from '@/types/api.generated'

/**
 * Shared type definitions for the industry module.
 */

export interface SearchResult {
  typeId: number
  typeName: string
  isT2: boolean
}

export interface BlacklistCategory {
  key: string
  label: string
  groupIds: number[]
  blacklisted: boolean
  partiallyBlacklisted: boolean
}

export interface BlacklistItem {
  typeId: number
  typeName: string
}

export interface BlacklistConfig {
  categories: BlacklistCategory[]
  groupIds: number[]
  items: BlacklistItem[]
  excludeInvention: boolean
}

export interface StructureConfig {
  id: string
  name: string
  locationId: number | null
  solarSystemId: number | null
  securityType: 'highsec' | 'lowsec' | 'nullsec'
  structureType: 'station' | 'raitaru' | 'azbel' | 'sotiyo' | 'athanor' | 'tatara' | 'engineering_complex' | 'refinery'
  rigs: string[]
  isDefault: boolean
  isCorporationStructure: boolean
  manufacturingMaterialBonus: number
  reactionMaterialBonus: number
  manufacturingTimeBonus: number | null
  reactionTimeBonus: number | null
  hullToSpecify: boolean
  facilityTaxRate: number | null
  createdAt: string
}

export interface StructureSearchResult {
  locationId: number
  locationName: string
  solarSystemId: number | null
  solarSystemName: string | null
  structureType: string | null
  typeId: number | null
  isCorporationOwned?: boolean
}

export interface RigOption {
  name: string
  bonus: number
  timeBonus?: number
  costBonus?: number
  categoryBonuses?: Record<string, number>
  category: string
  size: 'M' | 'L' | 'XL'
  targetCategories: string[]
}

export interface StructureBonusPreview {
  manufacturingMaterialBonus: number
  reactionMaterialBonus: number
  manufacturingTimeBonus: number | null
  reactionTimeBonus: number | null
  hullToSpecify: boolean
}

export const STRUCTURE_LIST_FORMAT = 'evetools.industry-structures'

export const STRUCTURE_LIST_VERSION = 1

export interface StructureListEntry {
  name: string
  locationId: number | null
  solarSystemId: number | null
  structureType: string
  securityType: string
  rigs: string[]
  facilityTaxRate: number | null
}

export interface StructureListDocument {
  format: string
  version: number
  structures: StructureListEntry[]
}

export type StructureImportStatus = 'create' | 'update' | 'skip' | 'invalid'

export interface StructureImportLine {
  index: number
  name: string
  locationId: number | null
  status: StructureImportStatus
  errors: string[]
}

export interface StructureImportOutcome {
  applied: boolean
  entries: StructureImportLine[]
}

export interface RigOptions {
  manufacturing: RigOption[]
  reaction: RigOption[]
}

export interface CorporationStructureSharedConfig {
  securityType: 'highsec' | 'lowsec' | 'nullsec'
  structureType: string
  rigs: string[]
  manufacturingMaterialBonus: number
  reactionMaterialBonus: number
  facilityTaxRate: number | null
}

export interface CorporationStructure {
  locationId: number
  locationName: string
  solarSystemId: number | null
  solarSystemName: string | null
  sharedConfig: CorporationStructureSharedConfig | null
  isCorporationOwned: boolean | null
  structureType: string | null
}

export interface CharacterSkill {
  characterId: number
  characterName: string
  industry: number
  advancedIndustry: number
  reactions: number
  source: 'esi' | 'manual'
  lastSyncAt: string | null
}

export type CharacterSyncFailureReason = 'missing_token' | 'missing_scope' | 'authentication_required' | 'esi_rate_limited' | 'esi_unavailable' | 'esi_error' | 'sync_failed' | 'no_director'

export interface CharacterSyncFailure {
  characterName: string
  reason: CharacterSyncFailureReason
  statusCode: number | null
  corporationId?: number
}

export interface UserSettings {
  favoriteManufacturingSystemId: number | null
  favoriteManufacturingSystemName: string | null
  favoriteReactionSystemId: number | null
  favoriteReactionSystemName: string | null
  exportCostPerM3: number
  courierHubSolarSystemId: number
  courierHubSolarSystemName: string | null
  jumpBridgeCostPerM3: number
  maxJobDurationDays: number
}

// Profit Margin types

export type MissingDataReason = 'market_price' | 'adjusted_price' | 'cost_index' | 'facility_tax' | 'invention_probability' | 'inventor_skills'

export type InventionUnknownReason = 'missing_invention_probability' | 'missing_market_price' | 'missing_inventor_skills' | 'relic_not_chosen'

export type ProductionCostUnknownReason = InventionUnknownReason | 'missing_material_price' | JobInstallCostUnknownReason

// Batch Scan types

export type BpcPrice = {
  blueprintTypeId: number
  pricePerRun: number
  updatedAt: string
}

export type ScannerFavorite = {
  typeId: number
  createdAt: string
}

// Buy vs Build types
export type JobInstallCostUnknownReason = 'missing_cost_index' | 'missing_adjusted_price' | 'missing_facility_tax'

// Pivot Advisor types

export type PivotUnknownReason = 'missing_material_price' | 'missing_daily_volume' | InventionUnknownReason | JobInstallCostUnknownReason

// Stockpile types
export type StockpileStage = 'raw_material' | 'intermediate' | 'component' | 'final_product'

export type StockpileTarget = {
  id: string
  typeId: number
  typeName: string
  targetQuantity: number
  stage: StockpileStage
  sourceProductTypeId: number | null
  createdAt: string
  updatedAt: string | null
}

export type AppraisalPriceSources = {
  sell: PriceSource | null
  buy: PriceSource | null
  sellWeighted: PriceSource | null
  buyWeighted: PriceSource | null
}

// Slot Tracker types
export type SlotActivity = 'manufacturing' | 'reaction' | 'science'

export type SlotUsage = { used: number; max: number; percent?: number }

export type CharacterSlotUsage = { used: number; max: number | null }

export type SlotProjectLink = { id: string; name: string | null }

export type SlotTrackerJob = {
  jobId: number; productTypeId: number; productTypeName: string | null
  activityType: string; runs: number; progress: number
  timeLeftSeconds: number; facilityName: string | null
  startDate: string; endDate: string
  project: SlotProjectLink | null
}

export type FreeSlotEntry = {
  activityType: string; count: number
  suggestion: {
    typeId: number; typeName: string; reason: string | null
    project: { id: string; name: string | null } | null; runs: number | null
    stockByStation?: PivotStockStation[]
  } | null
}

export type SlotTrackerCharacter = {
  characterId: number; characterName: string; isMain: boolean
  slots: Record<SlotActivity, CharacterSlotUsage>
  skillsUnknown: boolean; jobsStale: boolean
  jobs: SlotTrackerJob[]; freeSlots: FreeSlotEntry[]
}

export type TimelineJob = {
  jobId: number; characterName: string; productTypeId: number; productTypeName: string | null
  activityType: string; runs: number; timeLeftSeconds: number; endDate: string
  project: SlotProjectLink | null
}

export type SlotTrackerData = {
  globalKpis: Record<SlotActivity, SlotUsage & { percent: number }>
  characters: SlotTrackerCharacter[]; timeline: TimelineJob[]
  skillsMayBeStale: boolean
  unknownSkillsCharacterCount: number
  jobsSyncedAt: string | null
  jobsSyncIntervalSeconds: number
  assetsReadState: 'ok' | 'stale' | 'never_synced' | null
  assetsStaleAfterHours: number
}

// Cross-tab navigation intent for the Industry cockpit
export type ProjectPrefill = { typeId: number; typeName: string; runs?: number; me?: number; te?: number; isT2?: boolean; excludedTypeIds?: number[]; decryptorTypeId?: number | null; decryptorName?: string }

export type ProjectPrefillItem = { typeId: number; typeName: string; meLevel: number; teLevel: number; runs: number; blueprintSource?: 'owned' | 'assumed' }

export type NavigationIntent =
  | { target: 'projects'; openCreateModal?: boolean; prefill?: ProjectPrefill; prefillItems?: ProjectPrefillItem[] }
  | { target: 'margins'; typeId: number }
  | { target: 'batch' }
  | { target: 'buy-vs-build'; typeId: number }
  | { target: 'pivot'; typeId: number }
  | { target: 'slots' }
  | { target: 'stockpile' }
  | null

export type SellMarketKey = 'jita' | 'capital'

export interface SellMarketLine {
  key: SellMarketKey
  name: string
  unitPrice: number | null
  coveragePercent: number | null
  dailyVolume: number | null
  volumeKind: 'region_history' | 'structure_estimate'
  feeRate: number | null
  netUnitPrice: number | null
  daysToSell: number | null
}

export interface SellMarketImmediateSale {
  averageUnitPrice: number | null
  coveragePercent: number | null
  netUnitPrice: number | null
}

export interface SellMarketResponse {
  typeId: number
  typeName: string | null
  quantity: number
  sellShareOfDailyVolume: number
  markets: SellMarketLine[]
  immediateSale: SellMarketImmediateSale
}

export type OpportunityMarket = 'all' | 'jita' | 'capital'
export type OpportunitySort = 'week' | 'hour'
export type OpportunityLimit = 'market' | 'capital' | 'slots'

export interface OpportunityMissingSkill {
  skillId: number
  name: string | null
  level: number
}

export interface ProductionOpportunity {
  typeId: number
  typeName: string | null
  categoryLabel: string
  market: 'jita' | 'capital'
  sellPrice: number
  dailyVolume: number
  unitCost: number
  profitPerUnit: number
  marginPercent: number | null
  weeklyQuantity: number | null
  limitedBy: OpportunityLimit | null
  weeklyProfit: number | null
  iskPerSlotHour: number | null
  missingSkills: OpportunityMissingSkill[]
  groupHint: boolean
}

export interface ProductionOpportunitiesResponse {
  capitalCap: number | null
  capitalStructureName: string | null
  freeSlots: { manufacturing: number; reaction: number } | null
  sellShareOfDailyVolume: number
  salesFeesKnown: boolean
  unknownProductCount: number
  rows: ProductionOpportunity[]
}

export type BlueprintKind = 'bpo' | 'bpc' | 'bpr'
export type BlueprintScope = 'personal' | 'corporation'
export type CorporationBlueprintState = 'known' | 'no_director' | 'no_visibility'

export interface BlueprintLibraryEntry {
  typeId: number
  name: string
  kind: BlueprintKind
  me: number
  te: number
  runs: number | null
  scope: BlueprintScope
  ownerName: string | null
  locationId: number
  divisionNumber: number | null
  divisionName: string | null
  count: number
  usedByRunningJob: boolean
  productTypeId: number | null
  productName: string | null
}

export interface BlueprintLibrary {
  corporationState: CorporationBlueprintState
  blueprints: BlueprintLibraryEntry[]
}

export type StructureAccessState = 'granted' | 'denied' | 'unknown'

export type FactoryStationAccess = {
  characterId: number
  characterName: string
  status: StructureAccessState
}

export type FactoryStation = {
  id: string
  name: string
  structureType: string
  securityType: string
  locationId: number | null
  solarSystemId: number | null
  solarSystemName: string | null
  specialisations: ('manufacturing' | 'reaction')[]
  manufacturingCostIndex: number | null
  reactionCostIndex: number | null
  access: FactoryStationAccess[]
  linesInUse: number | null
  projects: { id: string; name: string | null }[]
}

export type FactoryProjectStockState = 'reserved' | 'consumed' | 'returned'

export type FactoryProjectStockLine = {
  id: string
  projectId: string
  projectName: string | null
  projectStatus: string
  typeId: number
  typeName: string
  state: FactoryProjectStockState
  quantity: number
}

export type PersonalStockContainer = {
  id: string
  itemId: number
  name: string
  divisionName: string | null
  stationId: number | null
  stationName: string | null
  status: 'known' | 'unknown'
  unknownReason: string | null
  itemCount: number | null
}

type Schemas = components['schemas']

export type ProfitMarginResult = Schemas['IndustryProfitMargin']
export type MissingData = ProfitMarginResult['missingData'][number]
export type PartialPriceWarning = ProfitMarginResult['warnings'][number]
export type ProfitMarginMaterial = ProfitMarginResult['materials'][number]
export type ProfitMarginJobStep = ProfitMarginResult['jobInstallSteps'][number]
export type ProfitMarginSellPrices = ProfitMarginResult['sellPrices']
export type MarginEntry = NonNullable<ProfitMarginResult['margins'][string]>
export type ProfitMarginInvention = NonNullable<ProfitMarginResult['invention']>
export type ProfitMarginInventionOption = ProfitMarginInvention['options'][number]
export type ProfitMarginRelic = ProfitMarginInvention['relics'][number]
export type ProfitMarginPriceSources = NonNullable<ProfitMarginResult['priceSources']>

export type BatchScanItem = Schemas['IndustryBatchScan']
export type BatchScanContractSales = NonNullable<BatchScanItem['contractSales']>
export type MaterialsAndSalePriceSources = NonNullable<BatchScanItem['priceSources']>
export type PriceSource = NonNullable<MaterialsAndSalePriceSources['materials']>

type GeneratedBuyVsBuild = Schemas['IndustryBuyVsBuild']
type GeneratedBuyVsBuildComponent = GeneratedBuyVsBuild['components'][number]
export type BuyVsBuildVerdict = GeneratedBuyVsBuildComponent['verdict'] | 'loss'
export type BuyVsBuildComponent = Omit<GeneratedBuyVsBuildComponent, 'verdict'> & { verdict: BuyVsBuildVerdict }
export type BuyVsBuildResult = Omit<GeneratedBuyVsBuild, 'components'> & { components: BuyVsBuildComponent[] }
export type BuyVsBuildMaterial = BuyVsBuildComponent['buildMaterials'][number]
export type BuyVsBuildComponentPriceSources = NonNullable<BuyVsBuildComponent['priceSources']>

export type PivotAnalysisResult = Schemas['IndustryPivotAdvisor']
export type PivotSourceProduct = PivotAnalysisResult['sourceProduct']
export type PivotCandidate = PivotAnalysisResult['candidates'][number]
export type PivotMissingComponent = PivotCandidate['missingComponents'][number]
export type PivotComponentCoverage = PivotAnalysisResult['matrix'][number]
export type PivotStockStation = PivotComponentCoverage['stockByStation'][number]

export type StockpileStatus = Schemas['StockpileStatus']
export type StockpileStageStatus = StockpileStatus['stages'][StockpileStage]
export type StockpileItemStatus = StockpileStageStatus['items'][number]
export type StockpileLocation = StockpileItemStatus['locations'][number]
export type StockpileKpis = StockpileStatus['kpis']
export type StockpileBottleneck = StockpileKpis['bottleneck']
export type StockpileEstOutput = StockpileKpis['estOutput']
export type StockpileShoppingItem = Pick<StockpileItemStatus, 'typeId' | 'typeName' | 'stage' | 'stock' | 'targetQuantity' | 'deficit' | 'deficitCost' | 'percent'>
export type StockpileFailedProduct = StockpileStatus['failedProducts'][number]
export type StockpilePriceSources = NonNullable<StockpileStatus['priceSources']>
export type StockpileImportPreview = Schemas['StockpileImportPreview']
export type StockpileImportPreviewItem = StockpileImportPreview['stages'][StockpileStage][number]
export type StockpileImportPriceSources = NonNullable<StockpileImportPreview['priceSources']>
