import type { components } from '@/types/api.generated'

export type LineBlueprintCandidate = components['schemas']['ProjectLineBlueprintCandidate']

export type LineBlueprintKind = NonNullable<LineBlueprintCandidate['kind']>

export type LineBlueprintState = LineBlueprintCandidate['state']

export type LineBlueprintTransferToMake = NonNullable<LineBlueprintCandidate['transferToMake']>

export type ProjectLineBlueprint = components['schemas']['ProjectLineBlueprint']

export interface AttachLineBlueprintInput {
  bomLineId: string
  itemId: number
}

export type ProjectOverview = components['schemas']['IndustryProjectOverview']

export type ProjectOverviewFlow = NonNullable<ProjectOverview['flow']>

export type ProjectOverviewAwaited = ProjectOverview['awaited'][number]
