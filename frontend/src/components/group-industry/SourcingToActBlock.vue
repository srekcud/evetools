<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useSourcingToAct } from '@/composables/useSourcingToAct'
import { useGroupContainerStationsStore } from '@/stores/group-industry/containerStations'
import { useGroupProjectStore } from '@/stores/group-industry/project'

const props = defineProps<{
  projectId: string
  canPlace: boolean
}>()

const emit = defineEmits<{
  showMaterials: []
  showContainers: []
}>()

const { t } = useI18n()
const containerStationsStore = useGroupContainerStationsStore()
const projectStore = useGroupProjectStore()
const { awaitingStations, missingContainerNames, containerProblem, notAtJobStationIds, rowCount } = useSourcingToAct()

async function placeContainer(locationId: number | null | undefined): Promise<void> {
  if (locationId === null || locationId === undefined) return
  const placed = await containerStationsStore.placeContainer(props.projectId, locationId, t('groupIndustry.container.placeFailed'))
  if (placed) await projectStore.fetchProjectDetail(props.projectId)
}

const ROW_CLASS = 'flex items-center justify-between gap-3 border-t border-slate-800/70 px-3 py-1.5 text-xs text-slate-300 first:border-t-0'
const SHOW_BUTTON_CLASS = 'flex-shrink-0 whitespace-nowrap rounded-lg border border-slate-600 px-3 py-1 text-xs text-slate-300 transition-colors hover:bg-slate-700/40'
</script>

<template>
  <section
    v-if="rowCount > 0 || containerStationsStore.error !== null"
    id="sourcing-to-act"
    data-testid="sourcing-to-act"
    class="mb-4 rounded-xl border border-amber-500/25 bg-amber-500/5"
  >
    <header class="flex items-center justify-between gap-3 border-b border-amber-500/20 px-3 py-2">
      <h3 class="font-display text-xs font-semibold uppercase tracking-widest text-amber-400">{{ t('groupIndustry.sourcingToAct.title') }}</h3>
    </header>
    <ul>
      <li
        v-for="(station, index) in awaitingStations"
        :key="station.structureId"
        :data-testid="`missing-container-station-${station.locationId}`"
        :class="ROW_CLASS"
      >
        <span class="min-w-0 truncate" :title="station.structureName">
          <template v-if="index === 0">{{ `${t('groupIndustry.container.awaitingTitle')}: ` }}</template>
          <span class="font-medium text-amber-300">{{ station.structureName }}</span>
          <template v-if="station.proposedNames.length > 0">{{ `: ${t('groupIndustry.container.awaitingCreate', { name: station.proposedNames.join(', ') })}` }}</template>
        </span>
        <button
          v-if="canPlace && station.proposedNames.length === 1"
          data-testid="missing-container-place"
          :disabled="containerStationsStore.placingLocationId !== null"
          class="flex-shrink-0 whitespace-nowrap rounded-lg border border-amber-500/25 bg-amber-600/20 px-3 py-1 text-xs font-medium text-amber-300 transition-colors hover:bg-amber-600/30 disabled:opacity-50"
          @click="placeContainer(station.locationId)"
        >
          {{ containerStationsStore.placingLocationId === station.locationId ? t('groupIndustry.container.placing') : t('groupIndustry.container.place') }}
        </button>
      </li>
      <li v-for="name in missingContainerNames" :key="name" data-testid="sourcing-to-act-container-missing" :class="ROW_CLASS">
        <span class="min-w-0 truncate" :title="name">{{ t('groupIndustry.container.missingNames', { names: `"${name}"` }) }}</span>
        <button type="button" :class="SHOW_BUTTON_CLASS" @click="emit('showContainers')">{{ t('groupIndustry.sourcingToAct.show') }}</button>
      </li>
      <li v-if="containerProblem !== undefined" data-testid="sourcing-to-act-container-problem" :class="ROW_CLASS">
        <span class="min-w-0 truncate">
          <template v-if="containerProblem.status === 'unknown' && containerProblem.unknownReason !== null">{{ t('groupIndustry.container.statuses.unknown') }}: {{ t(`groupIndustry.container.unknownReasons.${containerProblem.unknownReason}`) }}</template>
          <template v-else>{{ t(`groupIndustry.container.statuses.${containerProblem.status}`) }}</template>
        </span>
        <button type="button" :class="SHOW_BUTTON_CLASS" @click="emit('showContainers')">{{ t('groupIndustry.sourcingToAct.show') }}</button>
      </li>
      <li v-if="notAtJobStationIds.size > 0" data-testid="sourcing-to-act-not-at-job" :class="ROW_CLASS">
        <span class="min-w-0 truncate">{{ t('groupIndustry.sourcingToAct.notAtJobStation', { count: notAtJobStationIds.size }, notAtJobStationIds.size) }}</span>
        <button type="button" data-testid="sourcing-to-act-show-materials" :class="SHOW_BUTTON_CLASS" @click="emit('showMaterials')">{{ t('groupIndustry.sourcingToAct.showThem') }}</button>
      </li>
    </ul>
    <p v-if="containerStationsStore.error !== null" data-testid="missing-container-error" class="px-3 pb-2 text-xs text-red-400">
      {{ containerStationsStore.error }}
    </p>
  </section>
</template>
