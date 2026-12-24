import type { ChannelReport } from '@/intel/chatLogWatcher'

export const ALERT_COOLDOWN_MS = 60 * 1000

export type AlertSettings = {
  soundEnabled: boolean
  notificationEnabled: boolean
  soundThresholdJumps: number
  notificationThresholdJumps: number
}

export type AlertDecision = { sound: boolean; notification: boolean }

const NO_ALERT: AlertDecision = { sound: false, notification: false }

export function shouldAlert(
  report: ChannelReport,
  ownCharacterJumps: readonly (number | null)[],
  settings: AlertSettings,
  lastAlertAtBySystem: ReadonlyMap<number, number>,
  nowMs: number,
): AlertDecision {
  if (report.status !== 'hostile') {
    return NO_ALERT
  }
  const lastAlertAt = lastAlertAtBySystem.get(report.system.id)
  if (lastAlertAt !== undefined && nowMs - lastAlertAt < ALERT_COOLDOWN_MS) {
    return NO_ALERT
  }
  const knownJumps = ownCharacterJumps.filter((jumps): jumps is number => jumps !== null)
  if (knownJumps.length === 0) {
    return NO_ALERT
  }
  const nearest = Math.min(...knownJumps)
  return {
    sound: settings.soundEnabled && nearest <= settings.soundThresholdJumps,
    notification: settings.notificationEnabled && nearest <= settings.notificationThresholdJumps,
  }
}
