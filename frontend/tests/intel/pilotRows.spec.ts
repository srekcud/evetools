import { buildPilotRows, unnamedHostileCount, type ResolvedPilot } from '@/intel/pilotRows'
import { K7_MDS, MJ_5F9, ZERO_P_F3K } from './chatLogFixtures'
import { DAY_MS, HOUR_MS, MINUTE_MS, NOW_MS, reportOf } from './intelFixtures'

const RESOLVED: ResolvedPilot[] = [
  { name: 'Aria Voss', characterId: 9001, corporationId: 2001, corporationName: 'Hollow Order', allianceId: 3001, allianceName: 'Pale Accord' },
  { name: 'Dras Okoye', characterId: 9002, corporationId: 2002, corporationName: 'Kestrel Works', allianceId: null, allianceName: null },
]

const JUMPS = new Map([[30003, 2], [30001, 4]])

const ariaAtMj = reportOf(MJ_5F9, 10 * MINUTE_MS, { pilots: ['Aria Voss'], ships: ['Sabre', 'Loki'], pilotShips: [{ pilot: 'Aria Voss', ships: ['Sabre', 'Loki'] }] })
const ariaAndDrasAtK7 = reportOf(K7_MDS, 30 * MINUTE_MS, { pilots: ['Aria Voss', 'Dras Okoye'], ships: ['Sabre'] })
const kelAtZeroP = reportOf(ZERO_P_F3K, 3 * HOUR_MS, { pilots: ['Kel Marrin'], ships: ['Loki'], pilotShips: [{ pilot: 'Kel Marrin', ships: ['Loki'] }] })
const ariaTwoDaysAgo = reportOf(K7_MDS, 2 * DAY_MS, { pilots: ['Aria Voss'], ships: ['Rifter'], pilotShips: [{ pilot: 'Aria Voss', ships: ['Rifter'] }] })
const oldTimerEightDaysAgo = reportOf(MJ_5F9, 8 * DAY_MS, { pilots: ['Old Timer'], ships: ['Loki'] })
const unnamedRecent = reportOf(K7_MDS, 5 * MINUTE_MS, { hostileCount: 4 })
const unnamedYesterday = reportOf(MJ_5F9, 26 * HOUR_MS, { hostileCount: 2 })
const unnamedClear = reportOf(K7_MDS, 1 * MINUTE_MS, { status: 'clear', hostileCount: null })

const REPORTS = [
  ariaAndDrasAtK7,
  ariaAtMj,
  kelAtZeroP,
  ariaTwoDaysAgo,
  oldTimerEightDaysAgo,
  unnamedRecent,
  unnamedYesterday,
  unnamedClear,
]

function rowsFor(period: 'hour' | 'day' | 'week', query = '') {
  return buildPilotRows(REPORTS, RESOLVED, { period, query, jumpsBySolarSystemId: JUMPS }, NOW_MS)
}

describe('pilot rows', () => {
  it('builds one row per named pilot of the last hour, the most recently seen first, with deduplicated ships and a recent first history', () => {
    expect(rowsFor('hour')).toEqual([
      {
        name: 'Aria Voss',
        unresolved: false,
        characterId: 9001,
        corporationName: 'Hollow Order',
        allianceName: 'Pale Accord',
        lastSeenSystem: MJ_5F9,
        lastSeenAgeSeconds: 600,
        jumps: 2,
        ships: ['Loki', 'Sabre'],
        unassignedShips: [],
        history: [ariaAtMj, ariaAndDrasAtK7],
      },
      {
        name: 'Dras Okoye',
        unresolved: false,
        characterId: 9002,
        corporationName: 'Kestrel Works',
        allianceName: null,
        lastSeenSystem: K7_MDS,
        lastSeenAgeSeconds: 1800,
        jumps: 4,
        ships: [],
        unassignedShips: ['Sabre'],
        history: [ariaAndDrasAtK7],
      },
    ])
  })

  it('widens the rows with the period and labels a pilot the EVE API does not know as unresolved, with unknown jumps', () => {
    expect(rowsFor('day').map(row => row.name)).toEqual(['Aria Voss', 'Dras Okoye', 'Kel Marrin'])
    expect(rowsFor('day')[2]).toEqual({
      name: 'Kel Marrin',
      unresolved: true,
      characterId: null,
      corporationName: null,
      allianceName: null,
      lastSeenSystem: ZERO_P_F3K,
      lastSeenAgeSeconds: 10800,
      jumps: null,
      ships: ['Loki'],
      unassignedShips: [],
      history: [kelAtZeroP],
    })

    const weekRows = rowsFor('week')
    expect(weekRows.map(row => row.name)).toEqual(['Aria Voss', 'Dras Okoye', 'Kel Marrin'])
    expect(weekRows[0].history).toEqual([ariaAtMj, ariaAndDrasAtK7, ariaTwoDaysAgo])
    expect(weekRows[0].ships).toEqual(['Loki', 'Rifter', 'Sabre'])
  })

  it('keeps the ships of a report without a pairing apart from the own ships of each pilot of that report, and never repeats an own ship as unassigned', () => {
    const grouped = reportOf(K7_MDS, 5 * MINUTE_MS, { pilots: ['Aria Voss', 'Dras Okoye'], ships: ['Loki', 'Sabre'] })
    const rows = buildPilotRows([grouped, ariaAtMj], RESOLVED, { period: 'hour', query: '', jumpsBySolarSystemId: JUMPS }, NOW_MS)

    expect(rows.map(row => [row.name, row.ships, row.unassignedShips])).toEqual([
      ['Aria Voss', ['Loki', 'Sabre'], []],
      ['Dras Okoye', [], ['Loki', 'Sabre']],
    ])
  })

  it('gives each pilot only the ships paired with them in a report that names several pilots', () => {
    const paired = reportOf(K7_MDS, 5 * MINUTE_MS, {
      pilots: ['Aria Voss', 'Dras Okoye'],
      ships: ['Loki', 'Sabre'],
      pilotShips: [{ pilot: 'Aria Voss', ships: ['Loki'] }, { pilot: 'Dras Okoye', ships: ['Sabre'] }],
    })
    const rows = buildPilotRows([paired], RESOLVED, { period: 'hour', query: '', jumpsBySolarSystemId: JUMPS }, NOW_MS)

    expect(rows.map(row => [row.name, row.ships, row.unassignedShips])).toEqual([
      ['Aria Voss', ['Loki'], []],
      ['Dras Okoye', ['Sabre'], []],
    ])
  })

  it('filters by a case insensitive search on the pilot name, the corporation and the alliance', () => {
    expect(rowsFor('day', 'hollow').map(row => row.name)).toEqual(['Aria Voss'])
    expect(rowsFor('day', 'PALE acc').map(row => row.name)).toEqual(['Aria Voss'])
    expect(rowsFor('day', 'kestrel').map(row => row.name)).toEqual(['Dras Okoye'])
    expect(rowsFor('day', 'MARR').map(row => row.name)).toEqual(['Kel Marrin'])
    expect(rowsFor('day', 'zzz')).toEqual([])
  })

  it('counts the hostile reports without a pilot name in the period, clear reports excluded', () => {
    expect([unnamedHostileCount(REPORTS, 'hour', NOW_MS), unnamedHostileCount(REPORTS, 'day', NOW_MS), unnamedHostileCount(REPORTS, 'week', NOW_MS)]).toEqual([1, 1, 2])
  })
})
