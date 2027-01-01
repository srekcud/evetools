import { allianceGroupKey, corporationGroupKey, markersOfGroup, pilotsOfAlliance } from '@/intel/groupMarkers'
import type { LocalScanAlliance } from '@/intel/localScan'
import type { PilotCard } from '@/intel/pilotDanger'
import { cardOf } from './pilotDangerFixtures'

const ARIA = { name: 'Aria Voss', characterId: 9001 }
const BRAN = { name: 'Bran Teller', characterId: 9002 }
const CASS = { name: 'Cass Dorn', characterId: 9003 }

function cardsOf(...cards: PilotCard[]): Map<number, PilotCard> {
  return new Map(cards.map(card => [card.characterId, card]))
}

function hotdropOf(hints: PilotCard['zkillboard']['hotdrop']['hints'], unknownHints: PilotCard['zkillboard']['hotdrop']['unknownHints'] = []): PilotCard['zkillboard']['hotdrop'] {
  return { state: 'ready', retryAfterSeconds: null, hints, unknownHints }
}

describe('markers of a Local scan group', () => {
  it('lists each marker once with the names of the pilots that carry it', () => {
    const cards = cardsOf(
      cardOf(9001, { hints: ['interdictor'], hotdrop: hotdropOf(['cyno']) }),
      cardOf(9002, { hints: ['interdictor', 'gate_camp'], hotdrop: hotdropOf(['cyno', 'capital']) }),
    )

    const group = markersOfGroup([ARIA, BRAN], cards)

    expect(group.markers).toEqual([
      { kind: 'cyno', pilotNames: ['Aria Voss', 'Bran Teller'] },
      { kind: 'capital', pilotNames: ['Bran Teller'] },
      { kind: 'interdictor', pilotNames: ['Aria Voss', 'Bran Teller'] },
      { kind: 'gate_camp', pilotNames: ['Bran Teller'] },
    ])
    expect(group.readCount).toBe(2)
    expect(group.totalCount).toBe(2)
  })

  it('orders the markers cyno, covert cyno, black ops, capital, interdictor, gate camp', () => {
    const cards = cardsOf(cardOf(9001, { hints: ['gate_camp', 'interdictor'], hotdrop: hotdropOf(['capital', 'black_ops', 'covert_cyno', 'cyno']) }))

    expect(markersOfGroup([ARIA], cards).markers.map(marker => marker.kind)).toEqual(['cyno', 'covert_cyno', 'black_ops', 'capital', 'interdictor', 'gate_camp'])
  })

  it('counts a pilot whose sheet was not read as not read and gives it no marker', () => {
    const cards = cardsOf(cardOf(9001, { hints: ['interdictor'], hotdrop: hotdropOf([]) }))

    const group = markersOfGroup([ARIA, BRAN], cards)

    expect(group.totalCount).toBe(2)
    expect(group.readCount).toBe(1)
    expect(group.markers).toEqual([{ kind: 'interdictor', pilotNames: ['Aria Voss'] }])
  })

  it('counts a sheet that zKillboard could not serve as not read', () => {
    const cards = cardsOf(
      cardOf(9001, { state: 'unavailable', retryAfterSeconds: 60, score: null, level: null, hints: [], hotdrop: { state: 'unavailable', retryAfterSeconds: 60, hints: [], unknownHints: [] } }),
      cardOf(9002, { state: 'unknown', score: null, level: null, hints: [], hotdrop: { state: 'unknown', retryAfterSeconds: null, hints: [], unknownHints: [] } }),
    )

    const group = markersOfGroup([ARIA, BRAN], cards)

    expect(group.readCount).toBe(0)
    expect(group.markers).toEqual([])
  })

  it('counts a read pilot whose cyno could not be ruled out as undetermined', () => {
    const cards = cardsOf(
      cardOf(9001, { hints: [], hotdrop: hotdropOf([], ['cyno', 'covert_cyno']) }),
      cardOf(9002, { hints: [], hotdrop: { state: 'unavailable', retryAfterSeconds: 60, hints: [], unknownHints: [] } }),
      cardOf(9003, { hints: [], hotdrop: hotdropOf([]) }),
    )

    const group = markersOfGroup([ARIA, BRAN, CASS], cards)

    expect(group.readCount).toBe(3)
    expect(group.undeterminedCount).toBe(2)
    expect(group.markers).toEqual([])
  })

  it('keeps the gate hints of a pilot whose hotdrop reading is unavailable', () => {
    const cards = cardsOf(cardOf(9001, { hints: ['interdictor'], hotdrop: { state: 'unavailable', retryAfterSeconds: 60, hints: [], unknownHints: [] } }))

    expect(markersOfGroup([ARIA], cards).markers).toEqual([{ kind: 'interdictor', pilotNames: ['Aria Voss'] }])
  })

  it('reports nothing read for an empty group', () => {
    expect(markersOfGroup([], new Map())).toEqual({ totalCount: 0, readCount: 0, undeterminedCount: 0, markers: [] })
  })
})

describe('group keys of the Local scan', () => {
  it('tells an alliance from a corporation and from no alliance', () => {
    expect(allianceGroupKey(3001)).toBe('alliance:3001')
    expect(allianceGroupKey(null)).toBe('alliance:none')
    expect(corporationGroupKey(2001)).toBe('corporation:2001')
  })

  it('lists the pilots of every corporation of an alliance', () => {
    const alliance = {
      corporations: [
        { pilots: [{ ...ARIA, danger: null }, { ...BRAN, danger: null }] },
        { pilots: [{ ...CASS, danger: null }] },
      ],
    } as unknown as LocalScanAlliance

    expect(pilotsOfAlliance(alliance).map(pilot => pilot.characterId)).toEqual([9001, 9002, 9003])
  })
})
