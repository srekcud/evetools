import type { components } from '@/types/api.generated'

export type ProjectChain = components['schemas']['ProjectChain']
export type ChainNode = ProjectChain['nodes'][number]
export type ChainStage = ChainNode['stage']
export type ChainActivity = NonNullable<ChainNode['activity']>
export type ChainStatus = ChainNode['status']
export type ChainCostState = ChainNode['costState']
export type ChainSupplier = ChainNode['suppliers'][number]
export type ChainJob = ChainNode['jobs'][number]
export type ChainPlannedStructure = NonNullable<ChainNode['plannedStructure']>
export type PlannedStructureStatus = ChainPlannedStructure['status']
export type ChainPlannedCopyDuration = NonNullable<ChainNode['plannedCopyDuration']>
export type ChainStepMark = NonNullable<ChainNode['mark']>
export type ChainStepMarkState = ChainStepMark['state']
export type ChainSkillGap = ChainNode['skillGaps'][number]

export type ProjectMissingData = components['schemas']['ProjectMaterialSourcing']['rows'][number]['missingData'][number]
export type ProjectPartialPriceWarning = components['schemas']['ProjectMaterialSourcing']['rows'][number]['warnings'][number]
