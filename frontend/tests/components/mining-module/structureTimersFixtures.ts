import type { StructureTimer } from '@/composables/useStructureTimers'

export const TIMERS_PATH = '/structure-timers'
export const CORPORATION_ALPHA = 98262101
export const CORPORATION_BETA = 98262102
export const NOW = '2027-01-02T12:00:00+00:00'

export function timer(overrides: Partial<StructureTimer>): StructureTimer {
  return {
    id: '7d1b0c62-0000-4000-8000-000000000001',
    corporationId: CORPORATION_ALPHA,
    structureId: 1035000000401,
    structureTypeId: 35832,
    structureTypeName: 'Astrahus',
    solarSystemId: 30002659,
    solarSystemName: 'Dodixie',
    structureName: null,
    kind: 'armor',
    source: 'notification',
    exitAt: '2027-01-03T18:30:00+00:00',
    note: null,
    createdAt: '2027-01-01T18:30:00+00:00',
    ...overrides,
  }
}

export const ARMOR_TIMER = timer({ id: '7d1b0c62-0000-4000-8000-000000000001' })

export const HULL_TIMER_SOON = timer({
  id: '7d1b0c62-0000-4000-8000-000000000002',
  kind: 'hull',
  structureId: 1035000000402,
  structureTypeName: 'Fortizar',
  exitAt: '2027-01-02T12:45:00+00:00',
})

export const MANUAL_TIMER = timer({
  id: '7d1b0c62-0000-4000-8000-000000000003',
  source: 'manual',
  kind: 'other',
  structureId: null,
  structureTypeId: null,
  structureTypeName: null,
  structureName: 'Rock Hollow',
  exitAt: '2027-01-02T09:00:00+00:00',
  note: 'bring logistics',
})
