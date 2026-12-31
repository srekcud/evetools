<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { readPlanParts, SETUP_PLAN_PARTS, type PlanReads } from '@/stores/group-industry/planReads'
import type { ProjectWorkStations, SourcingDecisions, WorkStationType } from '@/stores/group-industry/types'
import { ACTIVITY_STYLES } from './companionActivityStyles'
import { canEditStations, sourcingChoiceSummary, stationChoiceLines } from './projectStartupChoices'

const props = defineProps<{ projectId: string; status: string; canEdit: boolean; folded?: boolean; foldable?: boolean }>()

const emit = defineEmits<{ expand: []; fold: [] }>()

const { t } = useI18n()
const { formatIsk } = useFormatters()

const workStations = ref<ProjectWorkStations | null>(null)
const decisions = ref<SourcingDecisions | null>(null)
const stationsError = ref<string | null>(null)
const sourcingError = ref<string | null>(null)
let latestLoad = 0

const lines = computed(() => (workStations.value === null ? [] : stationChoiceLines(workStations.value)))
const sourcing = computed(() => (decisions.value === null ? null : sourcingChoiceSummary(decisions.value.rows)))
const canEditNow = computed(() => props.canEdit && props.status !== 'completed' && workStations.value !== null && canEditStations(workStations.value))

function typeOf(workType: string): WorkStationType | undefined {
  return workStations.value?.workTypes.find(type => type.workType === workType)
}

function gapText(gap: number | null): string {
  if (gap === null) return t('groupIndustry.startupChoices.gapUnknown')
  return gap > 0 ? `+ ${formatIsk(gap)}` : formatIsk(gap)
}

async function load(): Promise<void> {
  const load = ++latestLoad
  stationsError.value = null
  sourcingError.value = null
  let reads: PlanReads | null = null
  let readFailure: string | null = null
  try {
    reads = await readPlanParts(props.projectId, SETUP_PLAN_PARTS)
  } catch (e) {
    readFailure = e instanceof Error ? e.message : t('groupIndustry.startupChoices.loadFailed')
  }
  if (load !== latestLoad) return
  const stationsRead = reads?.workStations
  if (Array.isArray(stationsRead?.workTypes)) {
    workStations.value = stationsRead
  } else {
    workStations.value = null
    stationsError.value = readFailure ?? reads?.errors?.workStations ?? t('groupIndustry.startupChoices.unexpectedAnswer')
  }
  const sourcingRead = reads?.sourcingDecisions
  if (Array.isArray(sourcingRead?.rows)) {
    decisions.value = sourcingRead
  } else {
    decisions.value = null
    sourcingError.value = readFailure ?? reads?.errors?.sourcingDecisions ?? t('groupIndustry.startupChoices.unexpectedAnswer')
  }
}

watch(() => [props.projectId, props.status], load, { immediate: true })
</script>

<template>
  <div
    v-if="folded"
    data-testid="startup-choices-folded"
    class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-slate-800 px-3 py-1.5 text-xs text-slate-400"
  >
    <span class="min-w-0 truncate">
      <b class="mr-2 font-semibold uppercase tracking-wider text-slate-300">{{ t('groupIndustry.prepare.title') }}</b>
      <span v-if="sourcingError" data-testid="startup-sourcing-error" class="text-red-300">{{ t('groupIndustry.startupChoices.sourcingFailed', { message: sourcingError }) }}</span>
      <template v-else-if="sourcing">
        <span data-testid="startup-sourcing-counts">{{ t('groupIndustry.startupChoices.sourcingCounts', { build: sourcing.build, jita: sourcing.jita, structure: sourcing.structure }) }}</span>
        <span v-if="sourcing.offRecommended > 0" data-testid="startup-sourcing-off" class="ml-2 text-amber-300">{{ t('groupIndustry.startupChoices.sourcingOff', { count: sourcing.offRecommended, amount: gapText(sourcing.gap) }) }}</span>
        <span v-else data-testid="startup-sourcing-on-recommended" class="ml-2 text-emerald-300">{{ t('groupIndustry.startupChoices.sourcingOnRecommended') }}</span>
      </template>
    </span>
    <button
      type="button"
      data-testid="startup-choices-expand"
      class="flex-shrink-0 whitespace-nowrap rounded-lg border border-slate-600 px-3 py-1 text-xs text-slate-300 transition-colors hover:bg-slate-700/40"
      @click="emit('expand')"
    >{{ t('groupIndustry.prepare.edit') }}</button>
  </div>
  <section v-else data-testid="startup-choices" class="mb-4 rounded-lg border border-slate-700 bg-slate-900/50 p-3">
    <div class="mb-2 flex flex-wrap items-center gap-2">
      <h3 class="font-display text-xs font-semibold uppercase tracking-widest text-cyan-400">
        {{ t('groupIndustry.startupChoices.title') }}
      </h3>
      <span class="flex-1" />
      <router-link
        v-if="canEditNow"
        data-testid="startup-edit-stations"
        :to="{ name: 'industry-project-setup', params: { id: projectId }, query: { edit: 'stations' } }"
        class="rounded-lg border border-cyan-500/40 px-3 py-1 text-xs text-cyan-300 transition-colors hover:bg-cyan-500/10"
      >
        {{ t('groupIndustry.startupChoices.editStations') }}
      </router-link>
      <button
        v-if="foldable"
        type="button"
        data-testid="startup-choices-fold"
        class="rounded-lg border border-slate-600 px-3 py-1 text-xs text-slate-300 transition-colors hover:bg-slate-700/40"
        @click="emit('fold')"
      >{{ t('groupIndustry.prepare.fold') }}</button>
    </div>

    <p v-if="stationsError" data-testid="startup-choices-error" class="text-sm text-red-300">
      {{ t('groupIndustry.startupChoices.stationsFailed', { message: stationsError }) }}
    </p>
    <ul v-else class="space-y-1 text-sm">
      <li
        v-for="line in lines"
        :key="line.workType"
        class="flex flex-wrap items-baseline gap-x-2 border-l-2 pl-2"
        :class="ACTIVITY_STYLES[typeOf(line.workType)?.activity ?? 'unknown'].stripe"
      >
        <span class="text-slate-400">{{ t(`groupIndustry.setup.stations.workTypes.${line.workType}`) }}</span>
        <span :data-testid="`startup-station-${line.workType}`" class="text-slate-100">
          {{ line.stationName ?? t('groupIndustry.setup.stations.unknownStation') }}
        </span>
        <template v-if="line.differs">
          <span :data-testid="`startup-station-recommended-${line.workType}`" class="text-amber-300">
            {{ t('groupIndustry.startupChoices.recommended', { station: line.recommendedStationName ?? t('groupIndustry.setup.stations.unknownStation') }) }}
          </span>
          <span :data-testid="`startup-station-gap-${line.workType}`" class="text-amber-300">
            {{ t('groupIndustry.startupChoices.gap', { amount: gapText(line.gap) }) }}
          </span>
        </template>
      </li>
    </ul>

    <p v-if="sourcingError" data-testid="startup-sourcing-error" class="mt-2 text-sm text-red-300">
      {{ t('groupIndustry.startupChoices.sourcingFailed', { message: sourcingError }) }}
    </p>
    <div v-else-if="sourcing" class="mt-2 text-sm text-slate-300">
      <span data-testid="startup-sourcing-counts">
        {{ t('groupIndustry.startupChoices.sourcingCounts', { build: sourcing.build, jita: sourcing.jita, structure: sourcing.structure }) }}
      </span>
      <span v-if="sourcing.offRecommended > 0" data-testid="startup-sourcing-off" class="ml-2 text-amber-300">
        {{ t('groupIndustry.startupChoices.sourcingOff', { count: sourcing.offRecommended, amount: gapText(sourcing.gap) }) }}
      </span>
      <span v-else data-testid="startup-sourcing-on-recommended" class="ml-2 text-emerald-300">
        {{ t('groupIndustry.startupChoices.sourcingOnRecommended') }}
      </span>
    </div>
  </section>
</template>
