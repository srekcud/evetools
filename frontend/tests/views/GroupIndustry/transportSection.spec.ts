import { isMultiStation, showsTransportSection } from '@/views/GroupIndustry/transportSection'
import { readTransportCollapsed, transportCollapsedStorageKey, writeTransportCollapsed } from '@/views/GroupIndustry/transportCollapse'
import type { GroupProjectStatus } from '@/stores/group-industry/types'
import { stationQuantity, typeQuantities, STATION_A_ID, STATION_B_ID, TRITANIUM, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'

const PROJECT_ID = 'project-nyx-batch'

function storageHolding(value: string | null): Pick<Storage, 'getItem'> {
  return { getItem: () => value }
}

describe('multi-station project', () => {
  it('is multi-station when the stations of the types name two distinct places', () => {
    const quantities = [
      typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel' })]),
      typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru' })]),
    ]

    expect(isMultiStation(quantities)).toBe(true)
  })

  it('is multi-station with two places on one type', () => {
    const quantities = [typeQuantities(TRITANIUM, [
      stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel' }),
      stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru' }),
    ])]

    expect(isMultiStation(quantities)).toBe(true)
  })

  it('is not multi-station with one place, the same place twice, an unresolved place or unreadable stations', () => {
    expect({
      none: isMultiStation([]),
      one: isMultiStation([typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel' })])]),
      twice: isMultiStation([
        typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel' })]),
        typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel' })]),
      ]),
      unresolved: isMultiStation([typeQuantities(TRITANIUM, [
        stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel' }),
        stationQuantity({ locationId: null, stationName: null }),
      ])]),
      unreadable: isMultiStation([typeQuantities(TRITANIUM, null, 'plan_unavailable')]),
    }).toEqual({ none: false, one: false, twice: false, unresolved: false, unreadable: false })
  })
})

describe('statuses showing the transport section', () => {
  it('shows it while the project is prepared and executed and hides it from the selling on', () => {
    const shown = (status: GroupProjectStatus): boolean => showsTransportSection(status)

    expect({
      draft: shown('draft'),
      published: shown('published'),
      in_progress: shown('in_progress'),
      selling: shown('selling'),
      completed: shown('completed'),
    }).toEqual({ draft: true, published: true, in_progress: true, selling: false, completed: false })
  })
})

describe('transport section collapse memory', () => {
  it('reads the collapsed state back, treats anything else or a throwing storage as expanded', () => {
    const blocked = { getItem: () => { throw new DOMException('blocked', 'SecurityError') } }

    expect({
      collapsed: readTransportCollapsed(storageHolding('closed'), PROJECT_ID),
      expanded: readTransportCollapsed(storageHolding('open'), PROJECT_ID),
      missing: readTransportCollapsed(storageHolding(null), PROJECT_ID),
      blocked: readTransportCollapsed(blocked, PROJECT_ID),
    }).toEqual({ collapsed: true, expanded: false, missing: false, blocked: false })
  })

  it('writes the state under a key of its own per project and survives a storage that throws', () => {
    const written: [string, string][] = []
    const storage = { setItem: (key: string, value: string) => { written.push([key, value]) } }
    const blocked = { setItem: () => { throw new DOMException('quota', 'QuotaExceededError') } }

    writeTransportCollapsed(storage, PROJECT_ID, true)
    writeTransportCollapsed(storage, 'project-other', false)

    expect(() => writeTransportCollapsed(blocked, PROJECT_ID, true)).not.toThrow()
    expect(written).toEqual([[transportCollapsedStorageKey(PROJECT_ID), 'closed'], [transportCollapsedStorageKey('project-other'), 'open']])
    expect(transportCollapsedStorageKey(PROJECT_ID)).toBe(`group-industry-transport-${PROJECT_ID}`)
  })
})
