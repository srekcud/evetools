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
  if (isCoolingDown(report, lastAlertAtBySystem, nowMs)) {
    return NO_ALERT
  }
  const nearest = nearestJumps(ownCharacterJumps)
  if (nearest === null) {
    return NO_ALERT
  }
  return {
    sound: settings.soundEnabled && nearest <= settings.soundThresholdJumps,
    notification: settings.notificationEnabled && nearest <= settings.notificationThresholdJumps,
  }
}

export function shouldRelayAlert(
  report: ChannelReport,
  ownCharacterJumps: readonly (number | null)[],
  settings: AlertSettings,
  lastRelayAtBySystem: ReadonlyMap<number, number>,
  nowMs: number,
): boolean {
  if (report.status !== 'hostile' || isCoolingDown(report, lastRelayAtBySystem, nowMs)) {
    return false
  }
  const nearest = nearestJumps(ownCharacterJumps)
  return nearest !== null && nearest <= settings.notificationThresholdJumps
}

function isCoolingDown(report: ChannelReport, lastAlertAtBySystem: ReadonlyMap<number, number>, nowMs: number): boolean {
  const lastAlertAt = lastAlertAtBySystem.get(report.system.id)
  return lastAlertAt !== undefined && nowMs - lastAlertAt < ALERT_COOLDOWN_MS
}

function nearestJumps(ownCharacterJumps: readonly (number | null)[]): number | null {
  const knownJumps = ownCharacterJumps.filter((jumps): jumps is number => jumps !== null)
  return knownJumps.length === 0 ? null : Math.min(...knownJumps)
}
