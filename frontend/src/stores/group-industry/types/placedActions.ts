export type PlacedActionCode = 'launch_job' | 'source_material' | 'review_contributions' | 'review_join_requests'

export type ActionPlaceKind = 'station' | 'anywhere' | 'unknown'

export interface ActionPlace {
  kind: ActionPlaceKind
  locationId: number | null
  name: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  unknownReason: string | null
}

export type PlacedActionAccess = 'granted' | 'unknown'

export interface PlacedActionReservation {
  characterName: string | null
  quantity: number
}

export interface PlacedActionJob {
  characterName: string | null
  runs: number
  count: number
}

export interface PlacedAction {
  id: string
  projectId: string
  projectName: string | null
  code: PlacedActionCode
  bomLineId: string | null
  typeId: number | null
  typeName: string | null
  quantity: number | null
  place: ActionPlace
  here: boolean | null
  access: PlacedActionAccess | null
  reservedByOthers: PlacedActionReservation[]
  jobs: PlacedActionJob[]
  activityType?: string | null
}

export interface CharacterLocationRead {
  id: string
  eveCharacterId: number
  solarSystemId: number | null
  solarSystemName: string | null
  stationId: number | null
  structureId: number | null
  online: boolean | null
  lastLoginAt: string | null
}
