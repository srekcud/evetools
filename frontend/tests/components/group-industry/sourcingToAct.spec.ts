import {
  itemIdsNotAtJobStation,
  lackingStationsOf,
  materialNeedsAction,
  materialsOfFilter,
} from '@/components/group-industry/sourcingToAct'
import type { BomItem, ContainerVerification, StationQuantity, TypeStationQuantities } from '@/stores/group-industry/types'
import { BOM_LINE_DEFAULTS } from '../../bomLineDefaults'

const AMARR = { locationId: 100, stationName: 'Amarr VIII' }
const JITA = { locationId: 200, stationName: 'Jita IV' }
const TRITANIUM = 34
const PYERITE = 35

function item(id: string, typeId: number, remainingQuantity: number): BomItem {
  return { ...BOM_LINE_DEFAULTS, id, typeId, typeName: `type-${typeId}`, remainingQuantity } as BomItem
}

function verification(bomItemId: string, stockStations: ContainerVerification['stockStations'], status: ContainerVerification['status'] = 'verified'): ContainerVerification {
  return {
    bomItemId,
    typeId: 0,
    typeName: 'x',
    requiredQuantity: 100,
    containerQuantity: 100,
    consumedQuantity: 0,
    status,
    unknownReason: null,
    assetsSyncedAt: null,
    missingContainerNames: [],
    unknownLineNames: [],
    stockStations,
  }
}

function needAt(station: { locationId: number | null; stationName: string | null }, needed: number, consumed = 0): StationQuantity {
  return { ...station, needed, consumed, inProduction: 0, onSite: 0, out: 0, toBring: needed, inTransit: 0, unknownReason: null }
}

function quantitiesOf(typeId: number, ...stations: StationQuantity[]): TypeStationQuantities {
  return { typeId, typeName: `type-${typeId}`, lineIds: [], unknownReason: null, stations }
}

describe('lackingStationsOf', () => {
  it('lists the job station that still needs stock held elsewhere, with the missing quantity', () => {
    const lacking = lackingStationsOf([{ ...JITA, quantity: 100 }], quantitiesOf(TRITANIUM, needAt(AMARR, 100, 10)))

    expect(lacking.map(({ station, missing }) => [station.stationName, missing])).toEqual([['Amarr VIII', 90]])
  })

  it('says nothing when the stock is already at the job station, when the holdings are unresolved or when there is no stock', () => {
    const needs = quantitiesOf(TRITANIUM, needAt(AMARR, 100))

    expect([
      lackingStationsOf([{ ...AMARR, quantity: 100 }], needs),
      lackingStationsOf([{ locationId: null, stationName: null, quantity: 100 }], needs),
      lackingStationsOf([], needs),
      lackingStationsOf([{ ...JITA, quantity: 100 }], null),
    ]).toEqual([[], [], [], []])
  })
})

describe('itemIdsNotAtJobStation', () => {
  const items = [item('line-trit', TRITANIUM, 0), item('line-pye', PYERITE, 0)]
  const quantities = [quantitiesOf(TRITANIUM, needAt(AMARR, 100)), quantitiesOf(PYERITE, needAt(AMARR, 100))]

  it('flags only the lines whose stock is not at the station where the job runs', () => {
    const ids = itemIdsNotAtJobStation(
      items,
      [verification('line-trit', [{ ...JITA, quantity: 100 }]), verification('line-pye', [{ ...AMARR, quantity: 100 }])],
      quantities,
    )

    expect([...ids]).toEqual(['line-trit'])
  })

  it('ignores a line whose container check failed and every line while the station quantities are unknown', () => {
    const holdings = [{ ...JITA, quantity: 100 }]

    expect([
      itemIdsNotAtJobStation(items, [verification('line-trit', holdings, 'container_not_found')], quantities).size,
      itemIdsNotAtJobStation(items, [verification('line-trit', holdings)], null).size,
    ]).toEqual([0, 0])
  })
})

describe('material filters', () => {
  const remaining = item('remaining', TRITANIUM, 5)
  const covered = item('covered', PYERITE, 0)
  const coveredButElsewhere = item('elsewhere', 36, 0)
  const notAtJobStation = new Set(['elsewhere'])

  it('needs an action when something remains or the stock is not where the job runs', () => {
    expect([remaining, covered, coveredButElsewhere].map(line => materialNeedsAction(line, notAtJobStation))).toEqual([true, false, true])
  })

  it('splits the lines between to act on and covered, and keeps every line for all', () => {
    const lines = [remaining, covered, coveredButElsewhere]

    expect([
      materialsOfFilter(lines, 'toAct', notAtJobStation).map(line => line.id),
      materialsOfFilter(lines, 'covered', notAtJobStation).map(line => line.id),
      materialsOfFilter(lines, 'all', notAtJobStation).map(line => line.id),
    ]).toEqual([['remaining', 'elsewhere'], ['covered'], ['remaining', 'covered', 'elsewhere']])
  })
})
