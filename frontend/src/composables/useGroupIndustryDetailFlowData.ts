import { computed, onScopeDispose, ref, watch, type Ref } from 'vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useGroupSellForecastStore } from '@/stores/group-industry/sellForecast'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import { useGroupTransportLegsStore } from '@/stores/group-industry/transportLegs'
import { readPlanParts, stationQuantitiesOf } from '@/stores/group-industry/planReads'
import type { GroupProject } from '@/stores/group-industry/types'
import { useNow } from '@/composables/useNow'
import { EVERY_FLOW_READ, type FlowRead } from '@/views/GroupIndustry/groupProjectRefreshes'
import { isMultiStation, showsTransportSection } from '@/views/GroupIndustry/transportSection'
import { readTransportCollapsed, writeTransportCollapsed } from '@/views/GroupIndustry/transportCollapse'

const MS_PER_MINUTE = 60_000

interface DetailFlowDataOptions {
  projectId: Readonly<Ref<string>>
  project: Readonly<Ref<GroupProject | null>>
  refreshCardDetail: () => Promise<void>[]
  financesOpenAtMount: boolean
}

export function useGroupIndustryDetailFlowData({ projectId, project, refreshCardDetail, financesOpenAtMount }: DetailFlowDataOptions) {
  const distributionStore = useGroupDistributionStore()
  const placeActionsStore = useGroupPlaceActionsStore()
  const sellForecastStore = useGroupSellForecastStore()
  const stationQuantitiesStore = useGroupStationQuantitiesStore()
  const transportLegsStore = useGroupTransportLegsStore()

  const flowLoaded = ref(false)
  let secondaryReadsStarted = false
  let pageLeft = false
  onScopeDispose(() => { pageLeft = true })
  const clock = useNow()
  const flowNow = computed(() => Math.floor(clock.value / MS_PER_MINUTE) * MS_PER_MINUTE)

  const transportShown = computed(() => (
    project.value !== null
    && showsTransportSection(project.value.status)
    && stationQuantitiesStore.error === null
    && isMultiStation(stationQuantitiesStore.quantities)
  ))

  function refreshFlow(id: string, reads: FlowRead[] = EVERY_FLOW_READ): Promise<void>[] {
    if (!secondaryReadsStarted) return []
    return readFlow(id, reads)
  }

  function startSecondaryReads(id: string): void {
    if (secondaryReadsStarted || pageLeft) return
    secondaryReadsStarted = true
    const reads = financesOpenAtMount ? EVERY_FLOW_READ.filter(read => read !== 'sales' && read !== 'distribution') : EVERY_FLOW_READ
    const forecastNeeded = project.value !== null && project.value.personalUse !== true && sellForecastStore.forecast?.projectId !== id
    if (forecastNeeded) void sellForecastStore.fetchForProject(id)
    void Promise.all(readFlow(id, reads)).then(() => { flowLoaded.value = true })
  }

  function readFlow(id: string, reads: FlowRead[]): Promise<void>[] {
    const wanted = new Set(reads)
    return [
      ...readFlowStock(id, wanted),
      ...(wanted.has('placeActions') ? [placeActionsStore.fetchOfProject(id)] : []),
      ...(wanted.has('sales') ? [distributionStore.fetchSales(id)] : []),
      ...(wanted.has('distribution') ? [distributionStore.fetchDistribution(id)] : []),
      ...(reads.length === 0 ? [] : refreshCardDetail()),
    ]
  }

  function readFlowStock(id: string, wanted: Set<FlowRead>): Promise<void>[] {
    if (wanted.has('stationQuantities') && project.value !== null && showsTransportSection(project.value.status)) {
      const reads = readPlanParts(id, ['stationQuantities', 'transportLegs'])
      return [
        stationQuantitiesStore.fetchStationQuantities(id, () => stationQuantitiesOf(reads)),
        transportLegsStore.readForProject(id, async () => (await reads).transportLegs),
      ]
    }
    return [
      ...(wanted.has('stationQuantities') ? [stationQuantitiesStore.fetchStationQuantities(id)] : []),
      ...(wanted.has('transportLegs') && transportShown.value ? [transportLegsStore.fetchForProject(id)] : []),
    ]
  }

  const transportCollapsed = ref(false)

  watch(projectId, id => {
    transportCollapsed.value = readTransportCollapsed(localStorage, id)
  }, { immediate: true })

  watch(transportShown, (shown) => {
    if (shown) void transportLegsStore.fetchIfUnread(projectId.value)
  })

  function toggleTransport(): void {
    transportCollapsed.value = !transportCollapsed.value
    writeTransportCollapsed(localStorage, projectId.value, transportCollapsed.value)
  }

  return { flowLoaded, flowNow, transportShown, transportCollapsed, toggleTransport, refreshFlow, startSecondaryReads }
}
