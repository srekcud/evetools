import type { IntelReportStatus } from '@/intel/intelReportParser'

export type ReportAgeBand = 'fresh' | 'recent' | 'aging' | 'old' | 'clear'

export function reportAgeBand(_ageSeconds: number, _status: IntelReportStatus): ReportAgeBand {
  return 'old'
}

export function formatReportAge(_seconds: number): string | null {
  return null
}
