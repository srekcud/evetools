import type { GroupProjectStatus, TypeStationQuantities } from '@/stores/group-industry/types'

const MIN_STATIONS_FOR_TRANSPORT = 2
const STATUSES_SHOWING_TRANSPORT: readonly GroupProjectStatus[] = ['draft', 'published', 'in_progress']

export function isMultiStation(quantities: TypeStationQuantities[]): boolean {
  const locationIds = new Set<number>()
  for (const type of quantities) {
    for (const station of type.stations ?? []) {
      if (station.locationId !== null) locationIds.add(station.locationId)
    }
  }
  return locationIds.size >= MIN_STATIONS_FOR_TRANSPORT
}

export function showsTransportSection(status: GroupProjectStatus): boolean {
  return STATUSES_SHOWING_TRANSPORT.includes(status)
}
