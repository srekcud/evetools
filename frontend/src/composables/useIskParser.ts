/**
 * Parse ISK values with shortcuts:
 * - k or K = thousands (1k = 1,000)
 * - m or M = millions (1M = 1,000,000)
 * - b or B = billions (1B = 1,000,000,000)
 *
 * Supports formats like: 10k, 1.5M, 2.5B, 500, 1,234,567
 */
const ISK_SHORTCUT_PATTERN = /^-?(\d+\.?\d*|\.\d+)[kmb]?$/i
const ISK_SHORTCUT_MULTIPLIERS: Record<string, number> = {
  k: 1_000,
  m: 1_000_000,
  b: 1_000_000_000,
}
const ISK_DECIMAL_SCALE = 100

export function parseIskValue(input: string): number | null {
  const compact = input.replace(/[\s,]/g, '')

  if (!ISK_SHORTCUT_PATTERN.test(compact)) {
    return null
  }

  const multiplier = ISK_SHORTCUT_MULTIPLIERS[compact.slice(-1).toLowerCase()]
  const digits = multiplier === undefined ? compact : compact.slice(0, -1)

  return Math.round(parseFloat(digits) * (multiplier ?? 1) * ISK_DECIMAL_SCALE) / ISK_DECIMAL_SCALE
}

/**
 * Format a number with ISK suffix for display in input placeholder
 */
export function formatIskShort(value: number | null): string {
  if (value === null || value === undefined) {
    return ''
  }

  if (value >= 1_000_000_000) {
    return `${(value / 1_000_000_000).toFixed(2)}B`
  }
  if (value >= 1_000_000) {
    return `${(value / 1_000_000).toFixed(2)}M`
  }
  if (value >= 1_000) {
    return `${(value / 1_000).toFixed(1)}k`
  }
  return value.toString()
}

export function useIskParser() {
  return {
    parseIskValue,
    formatIskShort,
  }
}
