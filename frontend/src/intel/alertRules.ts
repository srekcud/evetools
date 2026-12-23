import type { ChannelReport } from '@/intel/chatLogWatcher'

export const ALERT_COOLDOWN_MS = 60 * 1000

export type AlertSettings = {
  soundEnabled: boolean
  notificationEnabled: boolean
  soundThresholdJumps: number
  notificationThresholdJumps: number
}

export type AlertDecision = { sound: boolean; notification: boolean }

export function shouldAlert(
  _report: ChannelReport,
  _ownCharacterJumps: readonly (number | null)[],
  _settings: AlertSettings,
  _lastAlertAtBySystem: ReadonlyMap<number, number>,
  _nowMs: number,
): AlertDecision {
  return { sound: false, notification: false }
}
