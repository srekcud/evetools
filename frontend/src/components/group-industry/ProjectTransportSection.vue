<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCompanionCountdown } from '@/composables/useCompanionCountdown'
import { useFormatters } from '@/composables/useFormatters'
import type { ProjectTransportLegLine, ProjectTransportLegs } from '@/stores/group-industry/types'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import ProjectSection from './ProjectSection.vue'
import { legsViewOf } from './companionLegs'
import type { CompanionLeg } from './companionTasks'

const CONTAINER_LOCATION_UNKNOWN_REASON = 'container_location_unknown'
const NUMBER_DECIMALS = 0
const VOLUME_DECIMALS = 2

const props = defineProps<{
  legs: ProjectTransportLegs | null
  loading: boolean
  now: number
  collapsed: boolean
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const { countdownText } = useCompanionCountdown()
const { formatNumber } = useFormatters()

const view = computed(() => legsViewOf({
  placedActions: null,
  positions: null,
  transfers: null,
  transportLegs: props.legs,
  stockProposal: null,
  myEveCharacterIds: [],
}))

const containerCopyUnknown = computed(() => props.legs?.unreadable.some(entry => entry.reason === CONTAINER_LOCATION_UNKNOWN_REASON) ?? false)

function systemsText(leg: CompanionLeg): string | null {
  const systems = [leg.fromSystem, leg.toSystem].filter((system): system is string => system !== null)
  return systems.length > 0 && (leg.fromSystem !== leg.from || leg.toSystem !== leg.to) ? systems.join(' → ') : null
}

function productionText(line: ProjectTransportLegLine): string | null {
  if (line.readyAt === null) return null
  const readyAt = Date.parse(line.readyAt)
  if (Number.isNaN(readyAt)) return null
  const remainingMs = readyAt - props.now
  return remainingMs <= 0 ? t('groupIndustry.transportSection.readyNow') : countdownText(remainingMs)
}
</script>

<template>
  <ProjectSection section-key="transport" :open="!collapsed" @toggle="$emit('toggle')">
    <template #title>{{ t('groupIndustry.transportSection.title') }}</template>
    <template v-if="view.legs.length > 0" #badge>
      <span data-testid="transport-section-count" class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ view.legs.length }}</span>
    </template>
    <div data-testid="transport-section-body" class="flex flex-col gap-2">
      <div v-if="loading && legs === null" class="flex items-center gap-3 text-sm text-slate-400">
        <LoadingSpinner size="sm" />
        <span>{{ t('common.status.loading') }}</span>
      </div>
      <p
        v-else-if="view.legsUnknown"
        data-testid="transport-legs-unknown"
        data-unknown="true"
        class="text-xs italic text-slate-500"
      >{{ t('groupIndustry.transportSection.unknown') }}</p>
      <p v-else-if="view.legs.length === 0" data-testid="transport-legs-empty" class="text-xs text-slate-500">{{ t('groupIndustry.transportSection.empty') }}</p>
      <p
        v-if="view.legsUnreadableCount > 0"
        data-testid="transport-legs-unreadable"
        class="text-xs text-amber-300"
      >{{ t('groupIndustry.transportSection.unreadable', { count: view.legsUnreadableCount }, view.legsUnreadableCount) }}</p>
      <p
        v-if="containerCopyUnknown"
        data-testid="transport-legs-container-copy-unknown"
        class="text-xs text-amber-300"
      >{{ t('groupIndustry.transportSection.containerCopyUnknown') }}</p>
      <ul v-if="view.legs.length > 0" class="flex flex-col gap-1">
        <li
          v-for="leg in view.legs"
          :key="leg.key"
          data-testid="transport-leg"
          :data-access="leg.accessUnknown ? 'unknown' : 'granted'"
          class="flex flex-col gap-1 border-l-2 border-cyan-400 bg-gradient-to-r from-cyan-400/10 to-white/[0.02] py-1 pr-1.5 pl-2"
        >
          <p data-testid="transport-leg-route" class="flex items-center gap-1 text-sm font-semibold text-slate-100">
            <span v-if="leg.from !== null" class="min-w-0 truncate" :title="leg.from">{{ leg.from }}</span>
            <span v-else data-unknown="true" class="font-sans text-xs font-normal italic text-slate-500">{{ t('common.unknownValue') }}</span>
            <span class="flex-shrink-0">&rarr;</span>
            <span v-if="leg.to !== null" class="min-w-0 truncate" :title="leg.to">{{ leg.to }}</span>
            <span v-else data-unknown="true" class="font-sans text-xs font-normal italic text-slate-500">{{ t('common.unknownValue') }}</span>
          </p>
          <p v-if="systemsText(leg) !== null" class="truncate text-xs text-slate-400" :title="systemsText(leg) ?? undefined">{{ systemsText(leg) }}</p>
          <p class="flex items-center gap-1.5 truncate font-mono text-xs text-slate-400" style="font-variant-numeric: tabular-nums;">
            <span v-if="leg.volume !== null">{{ formatNumber(leg.volume, VOLUME_DECIMALS) }} m&sup3;</span>
            <span v-else data-unknown="true" class="font-sans italic text-slate-500">{{ t('common.unknownValue') }}</span>
            <span v-if="leg.accessUnknown" class="font-sans italic text-amber-300">{{ t('groupIndustry.transportSection.accessUnknown') }}</span>
          </p>
          <ul class="flex flex-col gap-0.5">
            <li
              v-for="(line, index) in leg.lines"
              :key="`${line.typeId}-${line.state}-${line.source}-${index}`"
              data-testid="transport-leg-line"
              :data-state="line.state"
              class="flex items-center gap-2 text-xs text-slate-300"
            >
              <span class="min-w-0 flex-1 truncate font-semibold text-slate-100" :title="line.typeName">{{ line.typeName }}</span>
              <span class="flex-shrink-0 font-mono" style="font-variant-numeric: tabular-nums;">
                <template v-if="line.quantity !== null">&times;{{ formatNumber(line.quantity, NUMBER_DECIMALS) }}</template>
                <span v-else data-unknown="true" class="font-sans italic text-slate-500">{{ t('common.unknownValue') }}</span>
              </span>
              <span class="flex flex-shrink-0 items-center gap-1 uppercase tracking-wider text-slate-400">
                <span data-testid="transport-leg-line-source">{{ t(`groupIndustry.transportSection.sources.${line.source}`) }}</span>
                <span aria-hidden="true">&middot;</span>
                {{ t(`groupIndustry.companion.transport.states.${line.state}`) }}
                <template v-if="line.state === 'in_production'">
                  <span v-if="productionText(line) !== null" class="font-mono normal-case">&middot; {{ productionText(line) }}</span>
                  <span v-else data-unknown="true" class="font-sans normal-case italic text-slate-500">{{ t('common.unknownValue') }}</span>
                </template>
              </span>
              <span class="flex-shrink-0 font-mono text-slate-400" style="font-variant-numeric: tabular-nums;">
                <template v-if="line.volume !== null">{{ formatNumber(line.volume, VOLUME_DECIMALS) }} m&sup3;</template>
                <span v-else data-unknown="true" class="font-sans italic text-slate-500">{{ t('common.unknownValue') }}</span>
              </span>
            </li>
          </ul>
        </li>
      </ul>
    </div>
  </ProjectSection>
</template>
