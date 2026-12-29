import type { components } from '@/types/api.generated'

export type ProjectResearch = components['schemas']['ProjectResearch']
export type ResearchRow = ProjectResearch['rows'][number]
export type ResearchVerdict = ResearchRow['verdict']
export type ResearchDuration = ResearchRow['meResearchDuration']
export type ResearchCost = NonNullable<ResearchRow['teResearchCost']>

export type ProjectInvention = components['schemas']['ProjectInvention']
export type ProjectInventionProduct = ProjectInvention['products'][number]
export type ProjectInventionOption = ProjectInventionProduct['invention']['options'][number]
export type InventionPlanningFallback = ProjectInventionProduct['planningFallback']
