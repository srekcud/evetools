import type { components } from '@/types/api.generated'

export type TypeStationQuantities = components['schemas']['ProjectStationQuantities']
export type StationQuantity = NonNullable<TypeStationQuantities['stations']>[number]

export type ProjectSurplus = components['schemas']['ProjectSurplus']
export type ProjectSurplusLine = ProjectSurplus['lines'][number]

export type ProjectStructureHealth = components['schemas']['ProjectStructureHealth']
export type StructureHealthRow = ProjectStructureHealth['rows'][number]
export type StructureHealthState = StructureHealthRow['state']

export type ProjectReferences = components['schemas']['ProjectReferences']
export type ProjectReferenceRow = ProjectReferences['rows'][number]

export type ProjectActivity = components['schemas']['ProjectActivity']
export type ProjectActivityEvent = ProjectActivity['events'][number]
export type ProjectRunningJob = ProjectActivity['runningJobs'][number]
