export type RelaySettings = { share: boolean; receive: boolean }

export const RELAY_SETTINGS_STORAGE_KEY = 'intel.relay'

export const DEFAULT_RELAY_SETTINGS: RelaySettings = { share: false, receive: true }

function isRelaySettings(value: unknown): value is RelaySettings {
  if (typeof value !== 'object' || value === null) return false
  const candidate = value as Record<keyof RelaySettings, unknown>
  return typeof candidate.share === 'boolean' && typeof candidate.receive === 'boolean'
}

export function loadRelaySettings(): RelaySettings {
  try {
    const stored = localStorage.getItem(RELAY_SETTINGS_STORAGE_KEY)
    if (stored === null) return { ...DEFAULT_RELAY_SETTINGS }
    const parsed: unknown = JSON.parse(stored)
    return isRelaySettings(parsed) ? { share: parsed.share, receive: parsed.receive } : { ...DEFAULT_RELAY_SETTINGS }
  } catch {
    return { ...DEFAULT_RELAY_SETTINGS }
  }
}

export function saveRelaySettings(settings: RelaySettings): void {
  try {
    localStorage.setItem(RELAY_SETTINGS_STORAGE_KEY, JSON.stringify({ share: settings.share, receive: settings.receive }))
  } catch {
    return
  }
}
