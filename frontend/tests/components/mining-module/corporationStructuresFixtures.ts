import type {
  CorporationStructureRow,
  CorporationStructures,
  CorporationStructuresResponse,
} from '@/composables/useCorporationStructures'

export const STRUCTURES_PATH = '/mining/corporation-structures'
export const CORPORATION_ALPHA = 98262101
export const CORPORATION_BETA = 98262102
export const LONG_STRUCTURE_NAME = 'Ihakana - Deep Core Tatara Of The Southern Belt Mining Consortium'

export function structure(overrides: Partial<CorporationStructureRow>): CorporationStructureRow {
  return {
    structureId: 1035000000300,
    name: 'Structure',
    typeId: 35832,
    typeName: 'Astrahus',
    solarSystemId: 30002647,
    solarSystemName: 'Jaspet',
    state: 'shield_vulnerable',
    health: 'ok',
    fuelDays: 12.5,
    fuelExpiresAt: '2027-01-13T18:00:00+00:00',
    offlineServiceNames: [],
    stage: null,
    ...overrides,
  }
}

export const FUEL_DEPOT = structure({
  structureId: 1035000000301,
  name: 'Jaspet - Fuel Depot',
})

export const ROCK_HOLLOW = structure({
  structureId: 1035000000302,
  name: 'NOL-M9 - Rock Hollow',
  typeId: 35835,
  typeName: 'Athanor',
  solarSystemId: 30004712,
  solarSystemName: 'NOL-M9',
  health: 'low-fuel',
  fuelDays: 2.5,
  fuelExpiresAt: '2027-01-04T00:00:00+00:00',
  stage: 'three_days',
})

export const DEEP_CORE = structure({
  structureId: 1035000000303,
  name: LONG_STRUCTURE_NAME,
  typeId: 35836,
  typeName: 'Tatara',
  solarSystemId: 30003135,
  solarSystemName: 'Ihakana',
  health: 'offline-service',
  fuelDays: 5.8,
  fuelExpiresAt: '2027-01-06T19:00:00+00:00',
  offlineServiceNames: ['Reprocessing', 'Reactor'],
  stage: 'week',
})

export const UNREAD_FUEL_DRILL = structure({
  structureId: 1035000000304,
  name: 'Tenal - Moon Drill',
  typeId: 81826,
  typeName: 'Metenox Moon Drill',
  solarSystemId: 30001161,
  solarSystemName: 'Tenal',
  health: 'unknown',
  fuelDays: null,
  fuelExpiresAt: null,
})

export function structuresOf(overrides: Partial<CorporationStructures>): CorporationStructures {
  return {
    corporationId: CORPORATION_ALPHA,
    access: 'ok',
    lastSuccessAt: '2027-01-01T11:30:00+00:00',
    structures: [],
    ...overrides,
  }
}

export function structuresResponse(...corporations: CorporationStructures[]): CorporationStructuresResponse {
  return { corporations }
}
