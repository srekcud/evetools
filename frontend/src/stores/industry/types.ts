import type { components } from '@/types/api.generated'

/**
 * Shared type definitions for the industry module.
 */

export const STRUCTURE_LIST_FORMAT = 'evetools.industry-structures'

export const STRUCTURE_LIST_VERSION = 1

// Profit Margin types

export type MissingDataReason = 'market_price' | 'adjusted_price' | 'cost_index' | 'facility_tax' | 'invention_probability' | 'inventor_skills'

export type InventionUnknownReason = 'missing_invention_probability' | 'missing_market_price' | 'missing_inventor_skills' | 'relic_not_chosen'

export type ProductionCostUnknownReason = InventionUnknownReason | 'missing_material_price' | JobInstallCostUnknownReason

// Batch Scan types

// Buy vs Build types
export type JobInstallCostUnknownReason = 'missing_cost_index' | 'missing_adjusted_price' | 'missing_facility_tax'

// Pivot Advisor types

export type PivotUnknownReason = 'missing_material_price' | 'missing_daily_volume' | InventionUnknownReason | JobInstallCostUnknownReason

// Stockpile types
export type AppraisalPriceSources = {
  sell: PriceSource | null
  buy: PriceSource | null
  sellWeighted: PriceSource | null
  buyWeighted: PriceSource | null
}

// Slot Tracker types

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

export type OpportunityMarket = 'all' | 'jita' | 'capital'
export type OpportunitySort = 'week' | 'hour'

type Schemas = components['schemas']

export type SearchResult = Schemas['ProductSearch']
export type ManufacturableProduct = Schemas['ManufacturableType']

export type BlacklistConfig = Schemas['IndustryBlacklist']
export type BlacklistCategory = BlacklistConfig['categories'][number]
export type BlacklistItem = BlacklistConfig['items'][number]

export type CharacterSkill = Schemas['IndustryCharacterSkill']
export type CharacterSkillSync = Schemas['IndustryCharacterSkill.CharacterSkillCollectionResource']
export type CharacterSyncFailure = CharacterSkillSync['failedCharacters'][number]
export type CharacterSyncFailureReason = CharacterSyncFailure['reason']

export type BpcPrice = Schemas['BpcPrice']
export type ScannerFavorite = Schemas['ScannerFavorite']

export type StockpileTarget = Schemas['StockpileTarget']
export type StockpileStage = StockpileTarget['stage']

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
export type StockpileItemsImportResult = Schemas['StockpileImport']
export type StockpileItemsSource = 'eft' | 'multibuy' | 'doctrine'
export type StockpileItemsRequest = {
  source: StockpileItemsSource
  text?: string
  doctrineId?: string
  multiplier: number
}
export type StockpileImportMode = 'replace' | 'merge'
export type StockpileImportPreviewItem = StockpileImportPreview['stages'][StockpileStage][number]
export type StockpileImportPriceSources = NonNullable<StockpileImportPreview['priceSources']>

export type StructureConfig = Schemas['IndustryStructure']
export type StructureSearchResult = Schemas['StructureSearch']
export type RigOptions = Schemas['IndustryStructure.StructureConfigListResource']['rigOptions']
export type RigOption = RigOptions['manufacturing'][number]
export type StructureBonusPreview = Schemas['IndustryStructureBonusPreview']
export type StructureListExport = Schemas['IndustryStructureListExport']
export type StructureListDocument = Omit<StructureListExport, 'id'>
export type StructureListEntry = StructureListExport['structures'][number]
export type StructureImportOutcome = Schemas['IndustryStructureListImport']
export type StructureImportLine = StructureImportOutcome['entries'][number]
export type StructureImportStatus = StructureImportLine['status']
export type CorporationStructure = Schemas['CorporationStructure']
export type CorporationStructureSharedConfig = NonNullable<CorporationStructure['sharedConfig']>
export type UserSettings = Schemas['IndustryUserSettings']

export type SlotTrackerData = Schemas['SlotTracker']
export type SlotTrackerCharacter = SlotTrackerData['characters'][number]
export type SlotTrackerJob = SlotTrackerCharacter['jobs'][number]
export type FreeSlotEntry = SlotTrackerCharacter['freeSlots'][number]
export type SlotActivity = FreeSlotEntry['activityType']
export type CharacterSlotUsage = SlotTrackerCharacter['slots'][SlotActivity]
export type SlotUsage = SlotTrackerData['globalKpis'][SlotActivity]
export type SlotProjectLink = NonNullable<SlotTrackerJob['project']>
export type TimelineJob = SlotTrackerData['timeline'][number]

export type RunningJobsData = Schemas['RunningJobs']
export type RunningJobsCharacter = RunningJobsData['characters'][number]

export type SellMarketResponse = Schemas['IndustrySellMarket']
export type SellMarketLine = SellMarketResponse['markets'][number]
export type SellMarketKey = SellMarketLine['key']
export type SellMarketImmediateSale = SellMarketResponse['immediateSale']

export type ProductionOpportunitiesResponse = Schemas['IndustryOpportunities']
export type ProductionOpportunity = ProductionOpportunitiesResponse['rows'][number]
export type OpportunityMissingSkill = ProductionOpportunity['missingSkills'][number]
export type OpportunityLimit = NonNullable<ProductionOpportunity['limitedBy']>

export type BlueprintLibrary = Schemas['BlueprintLibrary']
export type BlueprintLibraryEntry = BlueprintLibrary['blueprints'][number]
export type BlueprintKind = BlueprintLibraryEntry['kind']
export type BlueprintScope = BlueprintLibraryEntry['scope']
export type CorporationBlueprintState = BlueprintLibrary['corporationState']

export type FactoryStation = Schemas['FactoryStation']
export type FactoryStationAccess = FactoryStation['access'][number]
export type StructureAccessState = FactoryStationAccess['status']
export type FactoryProjectStockLine = Schemas['FactoryProjectStock']
export type FactoryProjectStockState = FactoryProjectStockLine['state']
export type PersonalStockContainer = Schemas['PersonalStockContainer']
export type PersonalStockStations = Schemas['IndustryPersonalStockStations']
export type PersonalStockStationChoice = PersonalStockStations['choices'][number]
