import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { IntelReportStatus, PilotShips, SolarSystemRef } from '@/intel/intelReportParser'

export const NOW_MS = Date.UTC(2026, 11, 24, 12, 0, 0)

export const SECOND_MS = 1000
export const MINUTE_MS = 60 * SECOND_MS
export const HOUR_MS = 60 * MINUTE_MS
export const DAY_MS = 24 * HOUR_MS

type ReportOverrides = {
  status?: IntelReportStatus
  hostileCount?: number | null
  pilots?: string[]
  ships?: string[]
  pilotShips?: PilotShips[]
}

export function reportOf(system: SolarSystemRef, ageMs: number, overrides: ReportOverrides = {}): ChannelReport {
  return {
    system,
    status: overrides.status ?? 'hostile',
    hostileCount: overrides.hostileCount === undefined ? 1 : overrides.hostileCount,
    pilots: overrides.pilots ?? [],
    ships: overrides.ships ?? [],
    pilotShips: overrides.pilotShips ?? [],
    text: `${system.name} ${ageMs}`,
    channel: 'aldarin.intel',
    reporter: 'Dras Okoye',
    at: NOW_MS - ageMs,
  }
}
