import type { components } from '@/types/api.generated'

export type PlacedAction = components['schemas']['PlacedAction']

export type PlacedActionCode = PlacedAction['code']

export type ActionPlace = PlacedAction['place']

export type ActionPlaceKind = ActionPlace['kind']

export type PlacedActionAccess = NonNullable<PlacedAction['access']>

export type PlacedActionReservation = PlacedAction['reservedByOthers'][number]

export type PlacedActionJob = PlacedAction['jobs'][number]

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
