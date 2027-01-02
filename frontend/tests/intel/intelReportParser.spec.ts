import { parseIntelText } from '@/intel/intelReportParser'
import { createShipLookup, K7_MDS, MJ_5F9, TEST_SHIPS, TEST_SYSTEMS, ZERO_P_F3K } from './chatLogFixtures'

const MULTI_WORD_SHIPS = createShipLookup(['Stratios', 'Stratios Emergency Responder', 'Loki'])

describe('intel report parser', () => {
  it('reads system, named pilots, known ships and the extra hostile count from a report', () => {
    const text = 'K7-MDS Vex Arden Moru Tal +1 sabre loki'

    expect(parseIntelText(text, TEST_SYSTEMS, TEST_SHIPS)).toEqual({
      system: K7_MDS,
      status: 'hostile',
      hostileCount: 3,
      pilots: ['Vex Arden', 'Moru Tal'],
      ships: ['sabre', 'loki'],
      pilotShips: [],
      text,
    })
  })

  it('reports a clear system with an unknown hostile count and an isolated number as the count', () => {
    expect(parseIntelText('0P-F3K clr', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      system: ZERO_P_F3K,
      status: 'clear',
      hostileCount: null,
      pilots: [],
      ships: [],
    })
    expect(parseIntelText('MJ-5F9 4 bubble on gate', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      system: MJ_5F9,
      status: 'hostile',
      hostileCount: 4,
      pilots: [],
      ships: [],
    })
  })

  it('recognises a ship whose name has several words without reading its words as pilots', () => {
    const text = 'K7-MDS Vex Arden Stratios Emergency Responder'

    expect(parseIntelText(text, TEST_SYSTEMS, MULTI_WORD_SHIPS)).toEqual({
      system: K7_MDS,
      status: 'hostile',
      hostileCount: 1,
      pilots: ['Vex Arden'],
      ships: ['Stratios Emergency Responder'],
      pilotShips: [{ pilot: 'Vex Arden', ships: ['Stratios Emergency Responder'] }],
      text,
    })
  })

  it('matches multi-word ship names case-insensitively and keeps the words as written', () => {
    expect(parseIntelText('K7-MDS STRATIOS emergency RESPONDER', TEST_SYSTEMS, MULTI_WORD_SHIPS)).toMatchObject({
      pilots: [],
      ships: ['STRATIOS emergency RESPONDER'],
    })
  })

  it('prefers the longest ship name when a single-word ship name starts a longer one', () => {
    expect(parseIntelText('K7-MDS Stratios Emergency Responder', TEST_SYSTEMS, MULTI_WORD_SHIPS)).toMatchObject({
      pilots: [],
      ships: ['Stratios Emergency Responder'],
    })
  })

  it('still reads the single-word ship alone when the following words do not complete a longer ship', () => {
    expect(parseIntelText('K7-MDS Stratios Vex Arden', TEST_SYSTEMS, MULTI_WORD_SHIPS)).toMatchObject({
      hostileCount: 1,
      pilots: ['Vex Arden'],
      ships: ['Stratios'],
    })
  })

  it('does not join words across a comma into a multi-word ship name', () => {
    expect(parseIntelText('K7-MDS Stratios, Emergency Responder', TEST_SYSTEMS, MULTI_WORD_SHIPS)).toMatchObject({
      ships: ['Stratios'],
      pilots: ['Emergency Responder'],
    })
  })

  it('does not let a multi-word ship swallow the system word', () => {
    expect(parseIntelText('Stratios K7-MDS Emergency Responder', TEST_SYSTEMS, MULTI_WORD_SHIPS)).toMatchObject({
      system: K7_MDS,
      ships: ['Stratios'],
    })
  })

  it('reports each distinct multi-word ship once', () => {
    expect(
      parseIntelText('K7-MDS Stratios Emergency Responder stratios emergency responder loki', TEST_SYSTEMS, MULTI_WORD_SHIPS),
    ).toMatchObject({ ships: ['Stratios Emergency Responder', 'loki'] })
  })

  it('never returns a pilot name longer than the pilot resolution limit', () => {
    const overlongName = 'Aaaa '.repeat(30).trim()

    const report = parseIntelText(`K7-MDS ${overlongName}, Vex Arden`, TEST_SYSTEMS, TEST_SHIPS)

    expect(report?.pilots).toEqual(['Vex Arden'])
  })

  it('ignores lines without a known system and splits pilots on commas while skipping noise words', () => {
    expect(parseIntelText('anyone up for roams later?', TEST_SYSTEMS, TEST_SHIPS)).toBeNull()
    expect(parseIntelText('K7-MDSX Vex Arden', TEST_SYSTEMS, TEST_SHIPS)).toBeNull()

    expect(parseIntelText('k7-mds Vex Arden, Moru Tal', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      system: K7_MDS,
      hostileCount: 2,
      pilots: ['Vex Arden', 'Moru Tal'],
    })
    expect(parseIntelText('K7-MDS Vex Arden Moru gang camp dscan', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      hostileCount: 2,
      pilots: ['Vex Arden', 'Moru'],
    })
  })

  describe('pairing of ships with pilots', () => {
    const PAIRING_SHIPS = createShipLookup(['Sabre', 'Loki', 'Rifter'])

    function pilotShipsOf(text: string) {
      return parseIntelText(text, TEST_SYSTEMS, PAIRING_SHIPS)?.pilotShips
    }

    it('pairs each ship with the pilot written right before it when the report alternates pilot and ship', () => {
      expect(pilotShipsOf('K7-MDS Vex Arden Loki Moru Tal Sabre')).toEqual([
        { pilot: 'Vex Arden', ships: ['Loki'] },
        { pilot: 'Moru Tal', ships: ['Sabre'] },
      ])
    })

    it('gives a pilot every ship that follows their name until the next pilot', () => {
      expect(pilotShipsOf('K7-MDS Vex Arden Loki Sabre Moru Tal Rifter')).toEqual([
        { pilot: 'Vex Arden', ships: ['Loki', 'Sabre'] },
        { pilot: 'Moru Tal', ships: ['Rifter'] },
      ])
      expect(pilotShipsOf('K7-MDS Vex Arden Loki Sabre')).toEqual([{ pilot: 'Vex Arden', ships: ['Loki', 'Sabre'] }])
    })

    it('keeps every ship unassigned when the ships are grouped after several pilots', () => {
      const report = parseIntelText('K7-MDS Vex Arden Moru Tal Loki Sabre', TEST_SYSTEMS, PAIRING_SHIPS)

      expect(report?.pilotShips).toEqual([])
      expect(report?.ships).toEqual(['Loki', 'Sabre'])
      expect(pilotShipsOf('K7-MDS Vex Arden, Moru Tal, Loki, Sabre')).toEqual([])
    })

    it('keeps every ship unassigned when a ship comes first or a pilot has no ship', () => {
      expect(pilotShipsOf('K7-MDS Loki Vex Arden Sabre')).toEqual([])
      expect(pilotShipsOf('K7-MDS Vex Arden Loki Moru Tal')).toEqual([])
    })

    it('merges the ships of a pilot named twice and drops a repeated ship whatever its case', () => {
      expect(pilotShipsOf('K7-MDS Vex Arden Loki Moru Tal Sabre Vex Arden LOKI')).toEqual([
        { pilot: 'Vex Arden', ships: ['Loki'] },
        { pilot: 'Moru Tal', ships: ['Sabre'] },
      ])
    })

    it('has no pairing without ship or without pilot', () => {
      expect(pilotShipsOf('K7-MDS Vex Arden')).toEqual([])
      expect(pilotShipsOf('K7-MDS Loki')).toEqual([])
      expect(pilotShipsOf('K7-MDS clr')).toEqual([])
      expect(parseIntelText('K7-MDS Vex Arden Loki', TEST_SYSTEMS)?.pilotShips).toEqual([])
    })

    it('pairs nothing when the pilot name is too long to be kept', () => {
      const overlongName = 'A'.repeat(101)

      expect(pilotShipsOf(`K7-MDS ${overlongName} Loki`)).toEqual([])
    })
  })
})
