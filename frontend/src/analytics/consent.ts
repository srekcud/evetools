export type AnalyticsConsent = 'granted' | 'denied'

export const ANALYTICS_CONSENT_STORAGE_KEY = 'evetools.analyticsConsent'

export function readAnalyticsConsent(): AnalyticsConsent | null {
  try {
    const stored = localStorage.getItem(ANALYTICS_CONSENT_STORAGE_KEY)
    return stored === 'granted' || stored === 'denied' ? stored : null
  } catch {
    return null
  }
}

export function writeAnalyticsConsent(consent: AnalyticsConsent): void {
  try {
    localStorage.setItem(ANALYTICS_CONSENT_STORAGE_KEY, consent)
  } catch {
    return
  }
}
