import type { components } from '@/types/api.generated'

export type ProjectPlanning = components['schemas']['ProjectPlanning']
export type PlanningJob = ProjectPlanning['jobs'][number]
export type PlanningActivity = PlanningJob['activity']
export type PlanningWait = NonNullable<PlanningJob['wait']>
export type PlanningWaitKind = PlanningWait['kind']
export type PlanningCharacter = ProjectPlanning['characters'][number]
export type PlanningUnscheduled = ProjectPlanning['unscheduled'][number]
export type PlanningUnscheduledReason = PlanningUnscheduled['reason']
