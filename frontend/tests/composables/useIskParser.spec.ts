import { parseIskValue } from '@/composables/useIskParser'

describe('parseIskValue', () => {
  it.each([
    ['1k', 1_000],
    ['1K', 1_000],
    ['1m', 1_000_000],
    ['1M', 1_000_000],
    ['1b', 1_000_000_000],
    ['1B', 1_000_000_000],
    ['2b', 2_000_000_000],
    ['1.5b', 1_500_000_000],
    ['250.5m', 250_500_000],
    ['.5k', 500],
    ['1 500 000', 1_500_000],
    ['1,500,000', 1_500_000],
    ['1500000', 1_500_000],
    ['250.55', 250.55],
    ['-5k', -5_000],
  ])('reads %j as %d', (text, expected) => {
    expect(parseIskValue(text)).toBe(expected)
  })

  it.each(['', '   ', 'abc', '1x', '1bb', '1k2', 'k', '--5', '1e9'])('reads %j as null', (text) => {
    expect(parseIskValue(text)).toBeNull()
  })
})
