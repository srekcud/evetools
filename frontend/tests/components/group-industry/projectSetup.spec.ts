import {
  blacklistAfter,
  marketsToWrite,
  sourcingQuery,
  sourcingSummary,
  stationRowsOf,
  VISIBLE_STATIONS_LIMIT,
  visibleStationRowsOf,
  stationsPayload,
  stationsSummary,
} from '@/components/group-industry/projectSetup'
import {
  BASE_ROW,
  BASE_TYPE_ID,
  COMPONENT_ROW,
  COMPONENT_TYPE_ID,
  COMPONENTS_ALTERNATIVE_ID,
  componentsType,
  copyType,
  manyStationsReactionType,
  COPY_CHOSEN_ID,
  projectWorkStations,
  REACTION_ALTERNATIVE_ID,
  REACTION_RECOMMENDED_ID,
  REACTION_ROW,
  REACTION_TYPE_ID,
  reactionType,
  sourcingDecisions,
  sourcingOption,
  sourcingRow,
  stationRow,
  unknownAmountsRow,
} from '../../projectSetupFixtures'

describe('project setup stations summary', () => {
  it('sums the chosen candidates with the gap to the recommended ones, and gives an unknown total and gap, never zero, when a chosen total is unknown', () => {
    const picks = { reaction: REACTION_ALTERNATIVE_ID, components: COMPONENTS_ALTERNATIVE_ID }
    const withUnknownReaction = projectWorkStations([
      reactionType({ rows: [stationRow('1001'), unknownAmountsRow(REACTION_ALTERNATIVE_ID)] }),
      componentsType(),
    ])

    const known = stationsSummary(projectWorkStations(), picks)
    const unknown = stationsSummary(withUnknownReaction, picks)

    expect({ known, unknown }).toEqual({
      known: {
        totalCost: 1650,
        gapToRecommended: 150,
        transportCost: 50,
        stationIds: [REACTION_ALTERNATIVE_ID, COMPONENTS_ALTERNATIVE_ID],
      },
      unknown: {
        totalCost: null,
        gapToRecommended: null,
        transportCost: null,
        stationIds: [REACTION_ALTERNATIVE_ID, COMPONENTS_ALTERNATIVE_ID],
      },
    })
  })
})

describe('project setup stations payload', () => {
  it('keeps only the types that have a chosen station, recommended ones included', () => {
    const reaction = reactionType()
    const withoutStation = { ...componentsType(), workType: 'hulls' as const, recommendedStructureId: null, chosenStructureId: null, rows: [] }

    const payload = stationsPayload([reaction, withoutStation, componentsType(), copyType()], { components: COMPONENTS_ALTERNATIVE_ID })

    expect(payload).toEqual({ reaction: REACTION_RECOMMENDED_ID, components: COMPONENTS_ALTERNATIVE_ID, blueprints: COPY_CHOSEN_ID })
  })
})

describe('project setup sourcing query', () => {
  it('sends the built lines as build and the bought ones as buy, base lines left out', () => {
    const rows = [COMPONENT_ROW, REACTION_ROW, BASE_ROW]

    const query = sourcingQuery(rows, { [COMPONENT_TYPE_ID]: 'build', [REACTION_TYPE_ID]: 'jita', [BASE_TYPE_ID]: 'structure' })

    expect(query).toEqual({ build: [COMPONENT_TYPE_ID], buy: [REACTION_TYPE_ID] })
  })
})

describe('project setup blacklist and markets', () => {
  it('adds the lines that are no longer built, removes the ones that are built again and gives null when nothing changes', () => {
    const rows = [sourcingRow(7), sourcingRow(9), BASE_ROW]
    const picks = { 7: 'build', 9: 'jita' } as const

    const changed = blacklistAfter([5, 7], rows, picks)
    const unchanged = blacklistAfter([5, 9], rows, picks)

    expect({ changed, unchanged }).toEqual({ changed: [5, 9], unchanged: null })
  })

  it('writes only the markets the user picked for bought lines', () => {
    const boughtOnCapital = sourcingRow(44, { options: { build: sourcingOption(), jita: sourcingOption(), structure: sourcingOption() }, chosen: 'jita', bought: true })
    const rows = [boughtOnCapital, BASE_ROW]

    const writes = marketsToWrite(rows, { 44: 'structure' })

    expect(writes).toEqual([{ typeId: 44, market: 'structure' }])
  })
})

describe('project setup sourcing summary', () => {
  it('moves the delivered cost by the difference of the picked market and compares it to the first answer', () => {
    const decisions = sourcingDecisions(1000)

    const summary = sourcingSummary(decisions, { [REACTION_TYPE_ID]: 'structure' }, 1000)

    expect(summary).toEqual({
      total: 950,
      gapToBaseline: -50,
      jita: { amount: 80, types: 1, importCost: 5 },
      structure: { amount: 150, types: 1 },
    })
  })
})

describe('project setup station rows order', () => {
  it('puts the cheapest favorite system row first and keeps the others in their received order without mutating the type', () => {
    const type = reactionType({
      rows: [
        stationRow('1201', { totalCost: 900, inFavoriteSystem: false }),
        stationRow('1202', { totalCost: 1000, inFavoriteSystem: true }),
        stationRow('1203', { totalCost: 1100, inFavoriteSystem: false }),
        stationRow('1204', { totalCost: 1200, inFavoriteSystem: true }),
      ],
    })
    const receivedOrder = type.rows.map(row => row.structureId)

    const rows = stationRowsOf(type)

    expect({
      ordered: rows.map(row => row.structureId),
      typeRows: type.rows.map(row => row.structureId),
      newList: rows !== type.rows,
    }).toEqual({
      ordered: ['1202', '1201', '1203', '1204'],
      typeRows: receivedOrder,
      newList: true,
    })
  })

  it('returns the rows in the received order when none is in the favorite system or the first one already is', () => {
    const outside = reactionType({
      rows: [stationRow('1301', { totalCost: 900 }), stationRow('1302', { totalCost: 1000 })],
    })
    const alreadyFirst = reactionType({
      rows: [
        stationRow('1401', { totalCost: 900, inFavoriteSystem: true }),
        stationRow('1402', { totalCost: 1000, inFavoriteSystem: false }),
        stationRow('1403', { totalCost: 1100, inFavoriteSystem: true }),
      ],
    })
    const empty = reactionType({ rows: [] })

    expect({
      outside: stationRowsOf(outside).map(row => row.structureId),
      alreadyFirst: stationRowsOf(alreadyFirst).map(row => row.structureId),
      empty: stationRowsOf(empty),
      newLists: [stationRowsOf(outside) !== outside.rows, stationRowsOf(alreadyFirst) !== alreadyFirst.rows, stationRowsOf(empty) !== empty.rows],
    }).toEqual({ outside: ['1301', '1302'], alreadyFirst: ['1401', '1402', '1403'], empty: [], newLists: [true, true, true] })
  })
})

describe('project setup station rows order with unknown amounts', () => {
  it('puts a favorite system row with an unknown total first, even after priced rows outside, and keeps the others in order', () => {
    const type = reactionType({
      rows: [
        stationRow('1501', { totalCost: 900, inFavoriteSystem: false }),
        stationRow('1502', { totalCost: 1000, inFavoriteSystem: false }),
        unknownAmountsRow('1503', { inFavoriteSystem: true }),
      ],
    })

    const rows = stationRowsOf(type)

    expect({
      ordered: rows.map(row => row.structureId),
      favoriteTotal: rows[0].totalCost,
      newList: rows !== type.rows,
    }).toEqual({ ordered: ['1503', '1501', '1502'], favoriteTotal: null, newList: true })
  })
})

describe('visible station rows', () => {
  const idsOf = (rows: Array<{ structureId: string }>) => rows.map(row => row.structureId)

  it('keeps the first six stations in order when collapsed, with the selected station added at the end when beyond the sixth, and all of them when expanded', () => {
    const type = manyStationsReactionType(9)

    expect({
      limit: VISIBLE_STATIONS_LIMIT,
      collapsed: idsOf(visibleStationRowsOf(type, {}, false)),
      selectedBeyond: idsOf(visibleStationRowsOf(type, { reaction: '5008' }, false)),
      selectedWithin: idsOf(visibleStationRowsOf(type, { reaction: '5003' }, false)),
      expanded: idsOf(visibleStationRowsOf(type, { reaction: '5008' }, true)),
    }).toEqual({
      limit: 6,
      collapsed: ['5001', '5002', '5003', '5004', '5005', '5006'],
      selectedBeyond: ['5001', '5002', '5003', '5004', '5005', '5006', '5008'],
      selectedWithin: ['5001', '5002', '5003', '5004', '5005', '5006'],
      expanded: ['5001', '5002', '5003', '5004', '5005', '5006', '5007', '5008', '5009'],
    })
  })

  it('shows every station of a type with six stations or fewer', () => {
    expect({
      six: idsOf(visibleStationRowsOf(manyStationsReactionType(6), {}, false)),
      two: idsOf(visibleStationRowsOf(reactionType(), {}, false)),
    }).toEqual({
      six: ['5001', '5002', '5003', '5004', '5005', '5006'],
      two: ['1001', '1002'],
    })
  })
})
