export type PilotProfile = {
  ageDays: number | null
  securityStatus: number | null
  recentCorporationCount: number | null
}

export type SecurityTone = 'negative' | 'neutral' | 'positive'

const SECURITY_STATUS_DECIMALS = 1

export function formatSecurityStatus(value: number | null): string | null {
  return value === null ? null : value.toFixed(SECURITY_STATUS_DECIMALS)
}

export function securityTone(value: number): SecurityTone {
  if (value < 0) return 'negative'
  return value > 0 ? 'positive' : 'neutral'
}
