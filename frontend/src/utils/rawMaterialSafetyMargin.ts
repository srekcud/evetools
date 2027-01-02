export const MINIMUM_SAFETY_MARGIN_PERCENT = 0
export const MAXIMUM_SAFETY_MARGIN_PERCENT = 50

export function boundedSafetyMarginPercent(typed: string): number | null {
  const percent = parseInt(typed, 10)
  if (Number.isNaN(percent)) return null
  return Math.min(Math.max(percent, MINIMUM_SAFETY_MARGIN_PERCENT), MAXIMUM_SAFETY_MARGIN_PERCENT)
}
