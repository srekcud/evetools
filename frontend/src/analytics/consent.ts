export type AnalyticsConsent = 'granted' | 'denied'

const ANALYTICS_CONSENT_STORAGE_PREFIX = 'evetools.analyticsConsent'

export function analyticsConsentStorageKey(userId: string): string {
  return `${ANALYTICS_CONSENT_STORAGE_PREFIX}.${userId}`
}

export function readAnalyticsConsent(userId: string): AnalyticsConsent | null {
  try {
    const stored = localStorage.getItem(analyticsConsentStorageKey(userId))
    return stored === 'granted' || stored === 'denied' ? stored : null
  } catch {
    return null
  }
}

export function writeAnalyticsConsent(userId: string, consent: AnalyticsConsent): void {
  try {
    localStorage.setItem(analyticsConsentStorageKey(userId), consent)
  } catch {
    return
  }
}
