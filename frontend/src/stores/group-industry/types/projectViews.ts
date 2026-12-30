import type { components } from '@/types/api.generated'

export type TypeStationQuantities = components['schemas']['ProjectStationQuantities']
export type StationQuantity = NonNullable<TypeStationQuantities['stations']>[number]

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

export type ProjectStructureHealth = components['schemas']['ProjectStructureHealth']
export type StructureHealthRow = ProjectStructureHealth['rows'][number]
export type StructureHealthState = StructureHealthRow['state']

export type ProjectReferences = components['schemas']['ProjectReferences']
export type ProjectReferenceRow = ProjectReferences['rows'][number]

export type ProjectActivity = components['schemas']['ProjectActivity']
export type ProjectActivityEvent = ProjectActivity['events'][number]
export type ProjectRunningJob = ProjectActivity['runningJobs'][number]
