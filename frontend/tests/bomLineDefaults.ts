import type { BomItem, JobMatch } from '@/stores/group-industry/types'

export const BOM_LINE_DEFAULTS = {
  blueprintName: null,
  containerQuantity: null,
  containerStockState: 'none',
  estimatedPriceSource: null,
  launchPrice: null,
  unclaimedQuantity: null,
  unclaimedValue: null,
  expectedBlueprintCopies: null,
  inventionConfidence: null,
  deliveredRuns: 0,
  safetyMarginQuantity: 0,
} as const satisfies Partial<BomItem>

export const JOB_MATCH_DEFAULTS = {
  startDate: null,
  successfulRuns: null,
  matchSignals: null,
  locations: null,
} as const satisfies Partial<JobMatch>
