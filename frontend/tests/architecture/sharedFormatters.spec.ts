const sources = import.meta.glob('../../src/**/*.{vue,ts}', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const SHARED_FORMATTERS = '../../src/composables/useFormatters.ts'
const SHARED_DURATION_FORMATTER = '../../src/utils/formatDuration.ts'

function productionSources(): Array<{ file: string; content: string }> {
  return Object.entries(sources)
    .filter(([file]) => file !== SHARED_FORMATTERS && file !== SHARED_DURATION_FORMATTER)
    .map(([file, content]) => ({ file: file.replace('../../', ''), content }))
}

function filesMatching(pattern: RegExp): string[] {
  return productionSources().filter(({ content }) => pattern.test(content)).map(({ file }) => file)
}

describe('shared formatters', () => {
  it('leaves no bare toLocaleString() that follows the browser locale', () => {
    expect(filesMatching(/\.toLocaleString\(\)/)).toEqual([])
  })

  it('writes the cubic metre unit once, never as m3 or m<sup>3</sup>', () => {
    expect(filesMatching(/ISK\/m3|\} m3|' m3'|m<sup>3<\/sup>|>m3</)).toEqual([])
  })

  it('keeps the market on formatIsk instead of its own B/M/K abbreviations', () => {
    expect(filesMatching(/\+ '[BMK]'/).filter(file => file.includes('components/market/'))).toEqual([])
  })

  it('writes the ISK per day column header through the shared label', () => {
    expect(filesMatching(/>ISK\/j</)).toEqual([])
  })

  it('keeps one definition of the duration, cost, margin and date formatters', () => {
    expect(filesMatching(/function (formatDuration|formatCost|formatMargin|formatDate|formatKnownIsk)\(/)).toEqual([])
  })
})
