import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { SolarSystemRef } from '@/intel/intelReportParser'
import { ownShipsIn } from '@/intel/pilotRows'
import { activeHostiles } from '@/intel/threats'

export const SHIP_TRACKING_WINDOW_MS = 2 * 60 * 60 * 1000
export const MAX_SHIP_LEGS = 10

const MILLISECONDS_PER_SECOND = 1000
const MINIMUM_SHIP_COUNT = 1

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

type Sighting = { ship: string; key: string; count: number; pilots: string[] }

export function shipKey(ship: string): string {
  return ship.toLowerCase()
}

function byCountThenName(left: { ship: string; count: number }, right: { ship: string; count: number }): number {
  return right.count - left.count || left.ship.localeCompare(right.ship)
}

function sightingsOf(report: ChannelReport): Sighting[] {
  if (report.status === 'clear') return []
  const sightings = new Map<string, Sighting>()
  for (const ship of report.ships) {
    const key = shipKey(ship)
    if (sightings.has(key)) continue
    const pilots = [...new Set(report.pilotShips.map(pair => pair.pilot))].filter(pilot =>
      ownShipsIn(report, pilot).some(owned => shipKey(owned) === key),
    )
    sightings.set(key, { ship, key, count: Math.max(pilots.length, MINIMUM_SHIP_COUNT), pilots })
  }
  return [...sightings.values()]
}

export function reportFleet(report: ChannelReport): ShipCount[] {
  return sightingsOf(report)
    .map(({ ship, count }) => ({ ship, count }))
    .sort(byCountThenName)
}

export function systemFleet(reports: ChannelReport[], systemId: number, nowMs: number): ShipPresence[] {
  const presences = new Map<string, ShipPresence>()
  const reportsHere = activeHostiles(reports, nowMs)
    .filter(report => report.system.id === systemId)
    .sort((left, right) => left.at - right.at)
  for (const report of reportsHere) {
    for (const sighting of sightingsOf(report)) {
      const known = presences.get(sighting.key)
      presences.set(sighting.key, { ship: sighting.ship, count: known === undefined ? sighting.count : Math.max(known.count, sighting.count), at: report.at })
    }
  }
  return [...presences.values()].sort((left, right) => right.count - left.count || right.at - left.at || left.ship.localeCompare(right.ship))
}

function appendSighting(legs: ShipLeg[], sighting: Sighting, system: SolarSystemRef, at: number): void {
  const current = legs.at(-1)
  if (current !== undefined && current.system.id === system.id) {
    current.lastAt = at
    current.count = Math.max(current.count, sighting.count)
    current.pilots = [...new Set([...current.pilots, ...sighting.pilots])]
    return
  }
  const gapSeconds = current === undefined ? null : Math.floor((at - current.lastAt) / MILLISECONDS_PER_SECOND)
  legs.push({ system, firstAt: at, lastAt: at, count: sighting.count, pilots: [...new Set(sighting.pilots)], gapSeconds })
}

export function trackedShips(reports: ChannelReport[], nowMs: number): TrackedShip[] {
  const journeys = new Map<string, { ship: string; legs: ShipLeg[] }>()
  const chronological = reports
    .filter(report => report.status === 'hostile' && nowMs - report.at < SHIP_TRACKING_WINDOW_MS)
    .sort((left, right) => left.at - right.at)
  for (const report of chronological) {
    for (const sighting of sightingsOf(report)) {
      const journey = journeys.get(sighting.key) ?? { ship: sighting.ship, legs: [] }
      journey.ship = sighting.ship
      appendSighting(journey.legs, sighting, report.system, report.at)
      journeys.set(sighting.key, journey)
    }
  }
  const tracked: TrackedShip[] = []
  for (const { ship, legs } of journeys.values()) {
    const last = legs[legs.length - 1]
    tracked.push({ ship, count: last.count, lastAt: last.lastAt, lastSystem: last.system, legs: legs.slice(-MAX_SHIP_LEGS) })
  }
  return tracked.sort((left, right) => right.lastAt - left.lastAt || left.ship.localeCompare(right.ship))
}

export function shipTrail(tracked: TrackedShip): TrailStep[] {
  return tracked.legs.map((leg, index) => ({ order: index + 1, system: leg.system }))
}
