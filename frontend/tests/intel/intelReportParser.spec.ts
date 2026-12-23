import { parseIntelText } from '@/intel/intelReportParser'
import { K7_MDS, MJ_5F9, TEST_SHIPS, TEST_SYSTEMS, ZERO_P_F3K } from './chatLogFixtures'

describe('intel report parser', () => {
  it('reads system, named pilots, known ships and the extra hostile count from a report', () => {
    const text = 'K7-MDS Vex Arden Moru Tal +1 sabre loki'

    expect(parseIntelText(text, TEST_SYSTEMS, TEST_SHIPS)).toEqual({
      system: K7_MDS,
      status: 'hostile',
      hostileCount: 3,
      pilots: ['Vex Arden', 'Moru Tal'],
      ships: ['sabre', 'loki'],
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
})
