import type { components } from '@/types/api.generated'

export type ProjectWorkStations = components['schemas']['ProjectWorkStations']
export type WorkStationType = ProjectWorkStations['workTypes'][number]
export type WorkTypeKey = WorkStationType['workType']
export type WorkStationLockReason = NonNullable<WorkStationType['lockReason']>
export type WorkStationRow = WorkStationType['rows'][number]
export type WorkStationRig = WorkStationRow['rigs'][number]
export type WorkTransportLeg = WorkStationRow['transportLegs'][number]
export type StructureToSpecify = ProjectWorkStations['structuresToSpecify'][number]

export type SourcingDecisions = components['schemas']['ProjectSourcingDecisions']
export type SourcingRow = SourcingDecisions['rows'][number]
export type SetupSourcingChoice = keyof SourcingRow['options']
export type SourcingOption = NonNullable<SourcingRow['options'][SetupSourcingChoice]>

export type SetupMarketWrite = {
  typeId: number
  market: 'jita' | 'structure'
}
