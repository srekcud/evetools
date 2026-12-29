import type { components } from '@/types/api.generated'

export type ProjectMaterialSourcing = components['schemas']['ProjectMaterialSourcing']
export type MaterialSourcingRow = ProjectMaterialSourcing['rows'][number]
export type MaterialSourcingTotals = ProjectMaterialSourcing['totals']
export type MaterialSourcingSide = MaterialSourcingRow['side']

export type ProjectMineralPlan = components['schemas']['ProjectMineralPlan']
export type MineralPlanChoice = ProjectMineralPlan['choice']
export type MineralPlanUnavailableReason = NonNullable<ProjectMineralPlan['unavailableReason']>
export type MineralPlanMinerals = ProjectMineralPlan['minerals']
export type MineralPlanOreMix = NonNullable<ProjectMineralPlan['oreMix']>
export type MineralPlanOreLine = MineralPlanOreMix['ores'][number]
export type MineralPlanMarket = MineralPlanOreLine['market']
export type MineralPlanDirectLine = MineralPlanOreMix['direct'][number]
export type MineralPlanSurplusLine = MineralPlanOreMix['surplus'][number]
export type MineralPlanUnknownFamily = ProjectMineralPlan['unknownFamilies'][number]

export type ProjectReactionSteps = components['schemas']['ProjectReactionSteps']
export type ReactionStep = ProjectReactionSteps['steps'][number]
export type ReactionStepInput = NonNullable<ReactionStep['inputs']>[number]
