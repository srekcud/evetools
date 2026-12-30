import { computed, watch, type Ref } from 'vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupSellForecastStore } from '@/stores/group-industry/sellForecast'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import type { GroupProject } from '@/stores/group-industry/types'
import { buildIskBand } from '@/components/group-industry/projectIskBand'

const FLOW_LOADED_INDEX = 5
const DISTRIBUTION_INDEX = 2

interface DetailIskBandOptions {
  projectId: Readonly<Ref<string>>
  project: Readonly<Ref<GroupProject | null>>
  flowLoaded: Readonly<Ref<boolean>>
}

export function useGroupIndustryDetailIskBand({ projectId, project, flowLoaded }: DetailIskBandOptions) {
  const projectStore = useGroupProjectStore()
  const distributionStore = useGroupDistributionStore()
  const stationQuantitiesStore = useGroupStationQuantitiesStore()
  const sellForecastStore = useGroupSellForecastStore()

  const iskBand = computed(() => buildIskBand({
    distribution: distributionStore.distribution,
    quantities: stationQuantitiesStore.error === null ? stationQuantitiesStore.quantities : null,
    bomItems: projectStore.bomItems,
    forecast: sellForecastStore.forecast?.projectId === projectId.value ? sellForecastStore.forecast : null,
    personalUse: project.value?.personalUse === true,
  }))

  watch(
    [projectId, () => project.value?.id, () => distributionStore.distribution, () => project.value?.sellStructureId, () => project.value?.personalUse, flowLoaded],
    (_, previous) => {
      if (!flowLoaded.value || project.value === null || project.value.personalUse === true) return
      const batchJustEnded = previous !== undefined && previous[FLOW_LOADED_INDEX] === false && previous[DISTRIBUTION_INDEX] === distributionStore.distribution
      const forecastAlreadyRead = sellForecastStore.forecast?.projectId === projectId.value || sellForecastStore.error !== null
      if (batchJustEnded && forecastAlreadyRead) return
      void sellForecastStore.fetchForProject(projectId.value)
    },
    { immediate: true },
  )

  return { iskBand }
}
