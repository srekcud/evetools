<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useGroupContainerStationsStore } from '@/stores/group-industry/containerStations'
import { useGroupProjectStore } from '@/stores/group-industry/project'

const props = defineProps<{
  projectId: string
  containerNames: string[]
  canPlace: boolean
}>()

const { t } = useI18n()
const containerStationsStore = useGroupContainerStationsStore()
const projectStore = useGroupProjectStore()

const awaitingStations = computed(() => containerStationsStore.stations.filter(station => station.awaitsContainer))

watch(
  () => [props.projectId, props.containerNames.join('\n')],
  () => containerStationsStore.fetchStations(props.projectId),
  { immediate: true },
)

useCoalescedGroupProjectEvents(
  () => props.projectId,
  () => {
    containerStationsStore.fetchStations(props.projectId)
  },
)

useRefetchOnReconnect(() => containerStationsStore.fetchStations(props.projectId))

async function placeContainer(locationId: number | null | undefined): Promise<void> {
  if (locationId === null || locationId === undefined) return
  const placed = await containerStationsStore.placeContainer(props.projectId, locationId, t('groupIndustry.container.placeFailed'))
  if (placed) await projectStore.fetchProjectDetail(props.projectId)
}
</script>

<template>
  <div
    v-if="awaitingStations.length > 0 || containerStationsStore.error !== null"
    data-testid="missing-container-stations"
    class="bg-amber-500/5 rounded-xl border border-amber-500/25 p-3 mb-4"
  >
    <template v-if="awaitingStations.length > 0">
      <p class="text-sm text-amber-400 font-medium">{{ t('groupIndustry.container.awaitingTitle') }}</p>
      <ul class="mt-2 space-y-1.5">
        <li
          v-for="station in awaitingStations"
          :key="station.structureId"
          :data-testid="`missing-container-station-${station.locationId}`"
          class="flex items-center justify-between gap-3 text-xs text-slate-300"
        >
          <span>
            <span class="font-medium text-amber-300">{{ station.structureName }}</span>
            <template v-if="station.proposedName">{{ `: ${t('groupIndustry.container.awaitingCreate', { name: station.proposedName })}` }}</template>
          </span>
          <button
            v-if="canPlace"
            data-testid="missing-container-place"
            :disabled="containerStationsStore.placingLocationId !== null"
            class="px-3 py-1.5 bg-amber-600/20 hover:bg-amber-600/30 rounded-lg text-amber-300 text-xs font-medium border border-amber-500/25 transition-colors disabled:opacity-50 flex-shrink-0"
            @click="placeContainer(station.locationId)"
          >
            {{ containerStationsStore.placingLocationId === station.locationId ? t('groupIndustry.container.placing') : t('groupIndustry.container.place') }}
          </button>
        </li>
      </ul>
    </template>
    <p v-if="containerStationsStore.error !== null" data-testid="missing-container-error" class="text-xs text-red-400 mt-1">
      {{ containerStationsStore.error }}
    </p>
  </div>
</template>
