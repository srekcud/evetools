import type { AlertSettings } from '@/intel/alertRules'

export type StoredAlertSettings = AlertSettings & { countBridges: boolean; soundVolume: number }

export const ALERT_SETTINGS_STORAGE_KEY = 'intel.alerts'
export const ALERT_THRESHOLD_OPTIONS: readonly number[] = [1, 2, 3, 5, 8]
export const DEFAULT_ALERT_VOLUME = 0.8

export const DEFAULT_ALERT_SETTINGS: StoredAlertSettings = {
  soundEnabled: true,
  notificationEnabled: false,
  soundThresholdJumps: 3,
  notificationThresholdJumps: 1,
  countBridges: true,
  soundVolume: DEFAULT_ALERT_VOLUME,
}

function isVolume(value: unknown): value is number {
  return typeof value === 'number' && value >= 0 && value <= 1
}

type LegacyStoredAlertSettings = Omit<StoredAlertSettings, 'soundVolume'> & { soundVolume?: unknown }

function isStoredAlertSettings(value: unknown): value is LegacyStoredAlertSettings {
  if (typeof value !== 'object' || value === null) return false
  const candidate = value as Record<keyof LegacyStoredAlertSettings, unknown>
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
    if (!isStoredAlertSettings(parsed)) return { ...DEFAULT_ALERT_SETTINGS }
    return { ...parsed, soundVolume: isVolume(parsed.soundVolume) ? parsed.soundVolume : DEFAULT_ALERT_VOLUME }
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
