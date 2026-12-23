import type { AlertSettings } from '@/intel/alertRules'

export type StoredAlertSettings = AlertSettings & { countBridges: boolean }

export const ALERT_SETTINGS_STORAGE_KEY = 'intel.alerts'
export const ALERT_THRESHOLD_OPTIONS: readonly number[] = [1, 2, 3, 5, 8]

export const DEFAULT_ALERT_SETTINGS: StoredAlertSettings = {
  soundEnabled: true,
  notificationEnabled: false,
  soundThresholdJumps: 3,
  notificationThresholdJumps: 1,
  countBridges: true,
}

function isStoredAlertSettings(value: unknown): value is StoredAlertSettings {
  if (typeof value !== 'object' || value === null) return false
  const candidate = value as Record<keyof StoredAlertSettings, unknown>
  return (
    typeof candidate.soundEnabled === 'boolean' &&
    typeof candidate.notificationEnabled === 'boolean' &&
    typeof candidate.countBridges === 'boolean' &&
    typeof candidate.soundThresholdJumps === 'number' &&
    typeof candidate.notificationThresholdJumps === 'number'
  )
}

export function loadAlertSettings(): StoredAlertSettings {
  try {
    const stored = localStorage.getItem(ALERT_SETTINGS_STORAGE_KEY)
    if (stored === null) return { ...DEFAULT_ALERT_SETTINGS }
    const parsed: unknown = JSON.parse(stored)
    return isStoredAlertSettings(parsed) ? { ...parsed } : { ...DEFAULT_ALERT_SETTINGS }
  } catch {
    return { ...DEFAULT_ALERT_SETTINGS }
  }
}

export function saveAlertSettings(settings: StoredAlertSettings): void {
  try {
    localStorage.setItem(ALERT_SETTINGS_STORAGE_KEY, JSON.stringify(settings))
  } catch {
    return
  }
}
