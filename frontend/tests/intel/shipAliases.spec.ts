import { parseIntelText } from '@/intel/intelReportParser'
import { SHIP_ALIASES, shipAliasLabel } from '@/intel/shipAliases'
import { createShipLookup, createSystemLookup, K7_MDS, TEST_SHIPS, TEST_SYSTEMS } from './chatLogFixtures'

describe('ship alias label', () => {
  it('shows the word as written followed by its meaning', () => {
    expect(shipAliasLabel('dic')).toBe('dic (Interdictor)')
    expect(shipAliasLabel('HIC')).toBe('HIC (Heavy Interdiction Cruiser)')
    expect(shipAliasLabel('Inty')).toBe('Inty (Interceptor)')
  })

  it('reads a plural of an alias as the same alias', () => {
    expect(shipAliasLabel('dics')).toBe('dics (Interdictor)')
    expect(shipAliasLabel('intys')).toBe('intys (Interceptor)')
  })

  it('never guesses a word that is not in the list', () => {
    expect(shipAliasLabel('dicx')).toBeNull()
    expect(shipAliasLabel('d')).toBeNull()
    expect(shipAliasLabel('s')).toBeNull()
    expect(shipAliasLabel('')).toBeNull()
  })

  it('keeps every alias lower-cased so that the lookup can ignore the case of the word', () => {
    for (const alias of Object.keys(SHIP_ALIASES)) {
      expect(alias).toBe(alias.toLowerCase())
    }
  })
})

describe('intel report parser with ship abbreviations', () => {
  it('reads an abbreviation alone as a ship shown with its meaning', () => {
    expect(parseIntelText('K7-MDS dic', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      system: K7_MDS,
      status: 'hostile',
      hostileCount: null,
      pilots: [],
      ships: ['dic (Interdictor)'],
    })
  })

  it('reads an abbreviation next to a full ship name and a count', () => {
    expect(parseIntelText('K7-MDS 3 Sabre hic recon', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      hostileCount: 3,
      pilots: [],
      ships: ['Sabre', 'hic (Heavy Interdiction Cruiser)', 'recon (Recon Ship)'],
    })
  })

  it('does not read the abbreviation as a pilot name or merge it with a neighbouring pilot', () => {
    expect(parseIntelText('K7-MDS Vex Arden inty Moru Tal', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      pilots: ['Vex Arden', 'Moru Tal'],
      ships: ['inty (Interceptor)'],
    })
  })

  it('reports an abbreviation once whatever its case', () => {
    expect(parseIntelText('K7-MDS dic DIC Dic', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      ships: ['dic (Interdictor)'],
    })
  })

  it('leaves a word that is not an abbreviation unrecognised', () => {
    expect(parseIntelText('K7-MDS dicx zzz', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({ ships: [] })
  })

  it('lets a full ship name win over an abbreviation that spells the same word', () => {
    const shipNamedLikeAnAlias = createShipLookup(['Dic'])

    expect(parseIntelText('K7-MDS dic', TEST_SYSTEMS, shipNamedLikeAnAlias)).toMatchObject({ ships: ['dic'] })
  })

  it('lets a system win over an abbreviation that spells its name', () => {
    const systems = createSystemLookup([K7_MDS, { id: 30010, name: 'Hic' }])

    expect(parseIntelText('Hic dic', systems, TEST_SHIPS)).toMatchObject({
      system: { id: 30010, name: 'Hic' },
      ships: ['dic (Interdictor)'],
    })
  })

  it('reads a clear keyword before an abbreviation and keeps the abbreviation out of the pilots', () => {
    expect(parseIntelText('K7-MDS clr dic', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      status: 'clear',
      pilots: [],
      ships: ['dic (Interdictor)'],
    })
  })

  it('does not join an abbreviation across a comma with the next word', () => {
    expect(parseIntelText('K7-MDS hic, Vex Arden', TEST_SYSTEMS, TEST_SHIPS)).toMatchObject({
      pilots: ['Vex Arden'],
      ships: ['hic (Heavy Interdiction Cruiser)'],
    })
  })
})
