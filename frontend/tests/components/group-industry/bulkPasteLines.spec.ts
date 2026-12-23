import { MAXIMUM_BLUEPRINT_COPIES, parseBulkLine, splitBulkLineFields } from '@/components/group-industry/bulkPasteLines'

describe('parseBulkLine blueprint copies', () => {
  it('reads the repeat suffix as the number of identical blueprint copies', () => {
    expect(parseBulkLine('Ogre II 2 4 x10 *5')).toEqual({
      request: { typeName: 'Ogre II', meLevel: 2, teLevel: 4, runs: 10, copies: 5 },
    })
  })

  it('reads one copy when the line has no repeat suffix', () => {
    expect(parseBulkLine('Ferox 2 4 x100')).toEqual({
      request: { typeName: 'Ferox', meLevel: 2, teLevel: 4, runs: 100, copies: 1 },
    })
  })

  it('accepts the repeat suffix on a line whose runs have no x prefix', () => {
    expect(parseBulkLine('Ogre II 2 4 10 *3')).toEqual({
      request: { typeName: 'Ogre II', meLevel: 2, teLevel: 4, runs: 10, copies: 3 },
    })
  })

  it('accepts the maximum number of copies', () => {
    expect(parseBulkLine(`Ogre II 2 4 x10 *${MAXIMUM_BLUEPRINT_COPIES}`)).toHaveProperty('request.copies', MAXIMUM_BLUEPRINT_COPIES)
  })

  it.each([
    ['zero copies', 'Ogre II 2 4 x10 *0'],
    ['more copies than the maximum', `Ogre II 2 4 x10 *${MAXIMUM_BLUEPRINT_COPIES + 1}`],
  ])('rejects %s with the copies reason', (_label, line) => {
    expect(parseBulkLine(line)).toEqual({ rejection: 'copies', faultyField: 'copies' })
  })

  it.each([
    ['a repeat suffix without a number', 'Ogre II 2 4 x10 *'],
    ['a repeat suffix detached from its number', 'Ogre II 2 4 x10 * 5'],
    ['a repeat suffix glued to the runs', 'Ogre II 2 4 x10*5'],
  ])('rejects %s as a format error', (_label, line) => {
    expect(parseBulkLine(line)).toEqual({ rejection: 'format' })
  })

  it('keeps the other rejections ahead of the copies when several fields are wrong', () => {
    expect(parseBulkLine('Ogre II 11 4 x10 *0')).toEqual({ rejection: 'materialEfficiency', faultyField: 'materialEfficiency' })
  })
})

describe('parseBulkLine misspelled blueprint copies', () => {
  it.each([
    ['square brackets', 'Nomad 5 10 1 [3]', '[3]', 'Nomad 5 10 1 *3'],
    ['parentheses, keeping the x of the runs', 'Nomad 5 10 x1 (3)', '(3)', 'Nomad 5 10 x1 *3'],
    ['spaces inside the brackets, on an item name with digits', 'Ogre II 2 4 x10 [ 5 ]', '[ 5 ]', 'Ogre II 2 4 x10 *5'],
  ])('rejects copies written with %s and proposes the line with a star', (_label, line, faultyToken, correctedLine) => {
    expect(parseBulkLine(line)).toEqual({ rejection: 'copiesSyntax', faultyField: 'copiesSyntax', faultyToken, correctedLine })
  })

  it('rejects the efficiency before the copies syntax when both are wrong', () => {
    expect(parseBulkLine('Ishtar 12 8 x50 [3]')).toEqual({ rejection: 'materialEfficiency', faultyField: 'materialEfficiency' })
  })
})

describe('parseBulkLine faulty field', () => {
  it.each([
    ['Ishtar 12 8 x50', 'materialEfficiency'],
    ['Ferox 2 21 x100', 'timeEfficiency'],
    ['Ferox 2 4 x0', 'runs'],
    ['Ferox 2 4 x10 *101', 'copies'],
  ])('points the field of the rejected line %s', (line, faultyField) => {
    expect(parseBulkLine(line)).toEqual({ rejection: faultyField, faultyField })
  })

  it('points no field for a line that does not follow the format', () => {
    expect(parseBulkLine('Ferox lots of runs')).toEqual({ rejection: 'format' })
  })
})

describe('parseBulkLine bounds ahead of the copies syntax', () => {
  it.each([
    ['Ferox 2 21 x100 [3]', 'timeEfficiency'],
    ['Ferox 2 4 x0 (3)', 'runs'],
  ])('rejects %s for its %s before the misspelled copies', (line, faultyField) => {
    expect(parseBulkLine(line)).toEqual({ rejection: faultyField, faultyField })
  })
})

describe('splitBulkLineFields', () => {
  it('cuts a line with copies into its fields and gaps', () => {
    expect(splitBulkLineFields('Ogre II 2 4 x10 *5')).toEqual([
      { field: 'item', text: 'Ogre II' },
      { field: null, text: ' ' },
      { field: 'materialEfficiency', text: '2' },
      { field: null, text: ' ' },
      { field: 'timeEfficiency', text: '4' },
      { field: null, text: ' ' },
      { field: 'runs', text: 'x10' },
      { field: null, text: ' ' },
      { field: 'copies', text: '*5' },
    ])
  })

  it('names the bracketed copies token copiesSyntax', () => {
    expect(splitBulkLineFields('Ogre II 2 4 x10 [ 5 ]')?.slice(-2)).toEqual([
      { field: null, text: ' ' },
      { field: 'copiesSyntax', text: '[ 5 ]' },
    ])
  })

  it('stops at the runs when the line has no copies', () => {
    expect(splitBulkLineFields('Ferox 2 4 x100')).toEqual([
      { field: 'item', text: 'Ferox' },
      { field: null, text: ' ' },
      { field: 'materialEfficiency', text: '2' },
      { field: null, text: ' ' },
      { field: 'timeEfficiency', text: '4' },
      { field: null, text: ' ' },
      { field: 'runs', text: 'x100' },
    ])
  })

  it('returns null for a line that does not follow the format', () => {
    expect(splitBulkLineFields('Ferox lots of runs')).toBeNull()
  })
})
