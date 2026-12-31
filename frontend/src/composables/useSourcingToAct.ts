import { computed } from 'vue'
import {
  containerProblemOf,
  itemIdsNotAtJobStation,
  missingContainerNamesOf,
} from '@/components/group-industry/sourcingToAct'
import { useGroupContainerStationsStore } from '@/stores/group-industry/containerStations'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'

export function useSourcingToAct() {
  const containerStationsStore = useGroupContainerStationsStore()
  const projectStore = useGroupProjectStore()
  const stationQuantitiesStore = useGroupStationQuantitiesStore()

  const awaitingStations = computed(() => containerStationsStore.stations.filter(station => station.awaitsContainer))
  const missingContainerNames = computed(() => missingContainerNamesOf(projectStore.containerVerification))
  const containerProblem = computed(() => (missingContainerNames.value.length > 0 ? undefined : containerProblemOf(projectStore.containerVerification)))
  const notAtJobStationIds = computed(() => itemIdsNotAtJobStation(
    projectStore.materials,
    projectStore.containerVerification,
    stationQuantitiesStore.error === null ? stationQuantitiesStore.quantities : null,
  ))
  const containerRowCount = computed(() => missingContainerNames.value.length + (containerProblem.value === undefined ? 0 : 1))
  const rowCount = computed(() => awaitingStations.value.length + containerRowCount.value + (notAtJobStationIds.value.size > 0 ? 1 : 0))
  const containersToActCount = computed(() => awaitingStations.value.length + containerRowCount.value)

  return { awaitingStations, missingContainerNames, containerProblem, notAtJobStationIds, rowCount, containersToActCount }
}
