import type { ProjectMissingData, ProjectPartialPriceWarning } from './chain'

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
