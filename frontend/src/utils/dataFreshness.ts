export type PriceFreshnessSource = 'market-jita' | 'cost-indices' | 'adjusted-prices'

export type ModuleFreshnessSource = 'pi-colonies' | 'mining' | 'pve' | 'assets' | 'character'

export type DataFreshnessSource = PriceFreshnessSource | ModuleFreshnessSource

export type DataFreshnessLevel = 'fresh' | 'aging' | 'stale' | 'manual' | 'unknown'

export interface DataFreshnessState {
  lastSuccessAt: string | null
  expectedInterval: number | null
  lastRunFailed: boolean
}

const FRESH_INTERVAL_RATIO = 1.5
const AGING_INTERVAL_RATIO = 3
const MS_PER_SECOND = 1000

export function readableLastSuccessAt(state: DataFreshnessState | null): string | null {
  if (state === null || state.lastSuccessAt === null) return null
  return Number.isNaN(new Date(state.lastSuccessAt).getTime()) ? null : state.lastSuccessAt
}

export function dataFreshnessLevel(state: DataFreshnessState | null, now: Date): DataFreshnessLevel {
  const lastSuccessAt = readableLastSuccessAt(state)
  if (state === null || lastSuccessAt === null) return 'unknown'
  if (state.expectedInterval === null) return 'manual'

  const ageSeconds = Math.max(0, now.getTime() - new Date(lastSuccessAt).getTime()) / MS_PER_SECOND

  if (ageSeconds > AGING_INTERVAL_RATIO * state.expectedInterval) return 'stale'
  if (ageSeconds > FRESH_INTERVAL_RATIO * state.expectedInterval || state.lastRunFailed) return 'aging'
  return 'fresh'
}

export const PI_SYNC_INTERVAL_SECONDS = 1_800
export const MINING_SYNC_INTERVAL_SECONDS = 3_600
export const PVE_SYNC_INTERVAL_SECONDS = 3_600

export function syncedAtFreshness(lastSuccessAt: string | null | undefined, expectedInterval: number | null): DataFreshnessState {
  return { lastSuccessAt: lastSuccessAt ?? null, expectedInterval, lastRunFailed: false }
}
