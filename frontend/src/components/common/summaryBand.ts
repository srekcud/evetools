import type { RouteLocationRaw } from 'vue-router'

export type SummaryBandUnit = 'isk' | 'count'

export type SummaryBandTone = 'neutral' | 'signed'

export interface SummaryBandCell {
  key: string
  label: string
  value: number | null
  unit?: SummaryBandUnit
  note?: string
  tone?: SummaryBandTone
  estimate?: boolean
  loading?: boolean
  unknownReason?: string
  missingCount?: number
  to?: RouteLocationRaw
  pressed?: boolean
}
