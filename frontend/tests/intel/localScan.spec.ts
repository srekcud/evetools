import { aggregateLocal, MAX_LOCAL_PILOTS, splitLocalList } from '@/intel/localScan'
import type { PilotSummary } from '@/intel/pilotDanger'
import type { ResolvedPilot } from '@/intel/pilotRows'
import { pendingSummaryOf, summaryOf, unknownSummaryOf } from './pilotDangerFixtures'

const ARIA: ResolvedPilot = { name: 'Aria Voss', characterId: 9001, corporationId: 2001, corporationName: 'Hollow Order', allianceId: 3001, allianceName: 'Pale Accord' }
const BRAN: ResolvedPilot = { name: 'Bran Teller', characterId: 9002, corporationId: 2001, corporationName: 'Hollow Order', allianceId: 3001, allianceName: 'Pale Accord' }
const CASS: ResolvedPilot = { name: 'Cass Dorn', characterId: 9003, corporationId: 2002, corporationName: 'Kestrel Works', allianceId: 3001, allianceName: 'Pale Accord' }
const DRAS: ResolvedPilot = { name: 'Dras Okoye', characterId: 9004, corporationId: 2003, corporationName: 'Lone Wolves', allianceId: null, allianceName: null }

function dangersOf(...summaries: PilotSummary[]): Map<number, PilotSummary> {
  return new Map(summaries.map(summary => [summary.characterId, summary]))
}

describe('split of the pasted Local list', () => {
  it('keeps one name per non blank line and trims the spaces around it', () => {
    const { names } = splitLocalList('  Aria Voss  \n\n   \r\nBran Teller\t\n')

    expect(names).toEqual(['Aria Voss', 'Bran Teller'])
  })

  it('drops a name pasted twice whatever its case and keeps the first spelling', () => {
    const { names } = splitLocalList('Aria Voss\nBran Teller\naria voss\nARIA VOSS\nBran Teller')

    expect(names).toEqual(['Aria Voss', 'Bran Teller'])
  })

  it('returns no name for an empty paste', () => {
    expect(splitLocalList('').names).toEqual([])
    expect(splitLocalList(' \n \r\n').names).toEqual([])
  })

  it('keeps the first names up to the limit and counts the names left out', () => {
    const pasted = Array.from({ length: MAX_LOCAL_PILOTS + 7 }, (_, index) => `Pilot ${index}`).join('\n')

    const { names, ignoredCount } = splitLocalList(pasted)

    expect(names).toHaveLength(MAX_LOCAL_PILOTS)
    expect(names[0]).toBe('Pilot 0')
    expect(ignoredCount).toBe(7)
  })

  it('counts no ignored name when the list fits the limit', () => {
    expect(splitLocalList('Aria Voss\nBran Teller').ignoredCount).toBe(0)
  })
})

describe('aggregate of the pasted Local by alliance and corporation', () => {
  it('groups by alliance then corporation with the count and the highest ready score', () => {
    const scan = aggregateLocal(
      ['Aria Voss', 'Bran Teller', 'Cass Dorn'],
      [ARIA, BRAN, CASS],
      dangersOf(summaryOf(9001, { score: 40 }), summaryOf(9002, { score: 85 }), summaryOf(9003, { score: 20 })),
    )

    expect(scan.alliances).toHaveLength(1)
    const alliance = scan.alliances[0]
    expect(alliance.allianceName).toBe('Pale Accord')
    expect(alliance.pilotCount).toBe(3)
    expect(alliance.maxScore).toBe(85)
    expect(alliance.corporations.map(corporation => [corporation.corporationName, corporation.pilotCount, corporation.maxScore])).toEqual([
      ['Hollow Order', 2, 85],
      ['Kestrel Works', 1, 20],
    ])
  })

  it('carries the level of the highest scored pilot to its corporation and alliance', () => {
    const scan = aggregateLocal(
      ['Aria Voss', 'Bran Teller'],
      [ARIA, BRAN],
      dangersOf(summaryOf(9001, { score: 20, level: 'low' }), summaryOf(9002, { score: 85, level: 'high' })),
    )

    expect(scan.alliances[0].maxDanger).toEqual({ score: 85, level: 'high' })
    expect(scan.alliances[0].corporations[0].maxDanger).toEqual({ score: 85, level: 'high' })
  })

  it('counts a pilot the EVE API did not recognise as unknown and keeps it out of the groups', () => {
    const scan = aggregateLocal(
      ['Aria Voss', 'Ghost Pilot'],
      [ARIA],
      dangersOf(summaryOf(9001, { score: 40 })),
    )

    expect(scan.unresolvedNames).toEqual(['Ghost Pilot'])
    expect(scan.unknownCount).toBe(1)
    expect(scan.pilotCount).toBe(2)
    expect(scan.alliances[0].pilotCount).toBe(1)
  })

  it('matches a resolved pilot to its pasted name whatever the case', () => {
    const scan = aggregateLocal(['aria voss'], [ARIA], dangersOf(summaryOf(9001, { score: 40 })))

    expect(scan.unresolvedNames).toEqual([])
    expect(scan.alliances[0].maxScore).toBe(40)
  })

  it('counts a resolved pilot with an unknown or unavailable reading as unknown and a pending one as pending', () => {
    const scan = aggregateLocal(
      ['Aria Voss', 'Bran Teller', 'Cass Dorn'],
      [ARIA, BRAN, CASS],
      dangersOf(summaryOf(9001, { score: 40 }), unknownSummaryOf(9002), pendingSummaryOf(9003)),
    )

    expect(scan.unknownCount).toBe(1)
    expect(scan.pendingCount).toBe(1)
    expect(scan.alliances[0].unknownCount).toBe(1)
    expect(scan.alliances[0].maxScore).toBe(40)
  })

  it('treats a resolved pilot with no reading yet as pending', () => {
    const scan = aggregateLocal(['Aria Voss'], [ARIA], new Map())

    expect(scan.pendingCount).toBe(1)
    expect(scan.unknownCount).toBe(0)
    expect(scan.alliances[0].maxScore).toBeNull()
  })

  it('gathers the pilots without an alliance in their own group, after the alliances', () => {
    const scan = aggregateLocal(
      ['Dras Okoye', 'Aria Voss'],
      [DRAS, ARIA],
      dangersOf(summaryOf(9004, { score: 99 }), summaryOf(9001, { score: 10 })),
    )

    expect(scan.alliances.map(alliance => alliance.allianceName)).toEqual(['Pale Accord', null])
    expect(scan.alliances[1].corporations[0].corporationName).toBe('Lone Wolves')
  })

  it('orders the alliances by highest score then by size and leaves groups without a score last', () => {
    const quiet: ResolvedPilot = { ...CASS, characterId: 9010, name: 'Quiet One', allianceId: 3002, allianceName: 'Quiet Alliance', corporationId: 2010 }
    const loud: ResolvedPilot = { ...CASS, characterId: 9011, name: 'Loud One', allianceId: 3003, allianceName: 'Loud Alliance', corporationId: 2011 }
    const unrated: ResolvedPilot = { ...CASS, characterId: 9012, name: 'Unrated One', allianceId: 3004, allianceName: 'Unrated Alliance', corporationId: 2012 }

    const scan = aggregateLocal(
      ['Quiet One', 'Loud One', 'Unrated One'],
      [quiet, loud, unrated],
      dangersOf(summaryOf(9010, { score: 30 }), summaryOf(9011, { score: 90 }), unknownSummaryOf(9012)),
    )

    expect(scan.alliances.map(alliance => alliance.allianceName)).toEqual(['Loud Alliance', 'Quiet Alliance', 'Unrated Alliance'])
  })

  it('takes the most severe standing among the pilots of a group', () => {
    const blue = summaryOf(9001, { standing: { state: 'blue', value: 5, source: 'alliance', reason: null } })
    const red = summaryOf(9002, { standing: { state: 'red', value: -10, source: 'character', reason: null } })

    const scan = aggregateLocal(['Aria Voss', 'Bran Teller'], [ARIA, BRAN], dangersOf(blue, red))

    expect(scan.alliances[0].standing).toBe('red')
    expect(scan.alliances[0].corporations[0].standing).toBe('red')
  })

  it('gives an unknown standing to a group whose pilots have no reading yet', () => {
    const scan = aggregateLocal(['Aria Voss'], [ARIA], new Map())

    expect(scan.alliances[0].standing).toBe('unknown')
  })

  it('returns an empty scan for an empty list', () => {
    const scan = aggregateLocal([], [], new Map())

    expect(scan).toEqual({ alliances: [], unresolvedNames: [], pilotCount: 0, unknownCount: 0, pendingCount: 0 })
  })
})
