import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { SolarSystemRef } from '@/intel/intelReportParser'

export const SHIP_TRACKING_WINDOW_MS = 2 * 60 * 60 * 1000
export const MAX_SHIP_LEGS = 10

export type ShipCount = { ship: string; count: number }

export type ShipPresence = { ship: string; count: number; at: number }

export type ShipLeg = {
  system: SolarSystemRef
  firstAt: number
  lastAt: number
  count: number
  pilots: string[]
  gapSeconds: number | null
}

export type TrackedShip = {
  ship: string
  count: number
  lastAt: number
  lastSystem: SolarSystemRef
  legs: ShipLeg[]
}

export type TrailStep = { order: number; system: SolarSystemRef }

export function reportFleet(_report: ChannelReport): ShipCount[] {
  return []
}

export function systemFleet(_reports: ChannelReport[], _systemId: number, _nowMs: number): ShipPresence[] {
  return []
}

export function trackedShips(_reports: ChannelReport[], _nowMs: number): TrackedShip[] {
  return []
}

export function shipTrail(_tracked: TrackedShip): TrailStep[] {
  return []
}
