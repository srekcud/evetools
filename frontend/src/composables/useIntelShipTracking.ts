import { computed, ref, watch, type Ref } from 'vue'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { shipKey, shipTrail, systemFleet, trackedShips, type ShipPresence } from '@/intel/shipSightings'
import { activeHostiles } from '@/intel/threats'

export function useIntelShipTracking(reports: Readonly<Ref<ChannelReport[]>>, now: Readonly<Ref<number>>) {
  const selectedShipKey = ref<string | null>(null)

  const tracked = computed(() => trackedShips(reports.value, now.value))

  const fleetBySystem = computed(() => {
    const fleets = new Map<number, ShipPresence[]>()
    const systemIds = new Set(activeHostiles(reports.value, now.value).map(report => report.system.id))
    for (const systemId of systemIds) {
      const fleet = systemFleet(reports.value, systemId, now.value)
      if (fleet.length > 0) fleets.set(systemId, fleet)
    }
    return fleets
  })

  const selectedShip = computed(() => {
    const key = selectedShipKey.value
    return key === null ? null : (tracked.value.find(entry => shipKey(entry.ship) === key) ?? null)
  })

  watch(selectedShip, ship => {
    if (ship === null) selectedShipKey.value = null
  })

  const trail = computed(() => (selectedShip.value === null ? [] : shipTrail(selectedShip.value)))

  function selectShip(ship: string | null): void {
    selectedShipKey.value = ship === null ? null : shipKey(ship)
  }

  return { trackedShips: tracked, fleetBySystem, selectedShipKey, selectedShip, trail, selectShip }
}
