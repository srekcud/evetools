import type { IntelReportStatus } from '@/intel/intelReportParser'

export type ReportAgeBand = 'fresh' | 'recent' | 'aging' | 'old' | 'clear'

const SECONDS_PER_MINUTE = 60
const FRESH_MAX_SECONDS = 2 * SECONDS_PER_MINUTE
const RECENT_MAX_SECONDS = 5 * SECONDS_PER_MINUTE
const AGING_MAX_SECONDS = 15 * SECONDS_PER_MINUTE

export function reportAgeBand(ageSeconds: number, status: IntelReportStatus): ReportAgeBand {
  if (status === 'clear') {
    return 'clear'
  }
  if (ageSeconds < FRESH_MAX_SECONDS) {
    return 'fresh'
  }
  if (ageSeconds < RECENT_MAX_SECONDS) {
    return 'recent'
  }
  if (ageSeconds < AGING_MAX_SECONDS) {
    return 'aging'
  }
  return 'old'
}

export function formatReportAge(seconds: number): string | null {
  if (!Number.isFinite(seconds) || seconds < 0) {
    return null
  }
  const wholeSeconds = Math.floor(seconds)
  const minutes = Math.floor(wholeSeconds / SECONDS_PER_MINUTE)
  const remainder = wholeSeconds % SECONDS_PER_MINUTE
  return `${minutes}:${String(remainder).padStart(2, '0')}`
}

const MILLISECONDS_PER_SECOND = 1000

export function reportAgeSeconds(reportAtMs: number, nowMs: number): number {
  return Math.floor((nowMs - reportAtMs) / MILLISECONDS_PER_SECOND)
}
