<script setup lang="ts">
import DataTable from '@/components/common/DataTable.vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { computed } from 'vue'
import { DEFAULT_PI_EXPIRY_THRESHOLD_MINUTES, usePlanetaryTimers } from '@/composables/usePlanetaryTimers'
import { usePlanetaryHelpers, TIER_CONFIG } from '@/composables/usePlanetaryHelpers'
import { useTypeNames } from '@/composables/useTypeNames'
import type { Colony, PlanetaryInputNeedsLaunchpad } from '@/stores/planetary'
import { useUpdateFlash } from '@/composables/useUpdateFlash'
import PiExtractionBalance from '@/components/planetary/PiExtractionBalance.vue'
import PiExtractorYieldCurve from '@/components/planetary/PiExtractorYieldCurve.vue'
import PiLaunchpadStockCurve from '@/components/planetary/PiLaunchpadStockCurve.vue'
import PiFactoryProgress from '@/components/planetary/PiFactoryProgress.vue'
import PiPowerGauge from '@/components/planetary/PiPowerGauge.vue'
import PiTierBadge from '@/components/planetary/PiTierBadge.vue'
import PiTimerSoonMark from '@/components/planetary/PiTimerSoonMark.vue'
import { useColonyNextActionText } from '@/composables/useColonyNextActionText'
import type { NextAction } from '@/utils/colonyNextAction'

const props = withDefaults(defineProps<{
  colony: Colony
  expanded: boolean
  thresholdMinutes?: number
  showCharacterName?: boolean
  nextAction?: NextAction | null
  now?: number
  launchpads?: PlanetaryInputNeedsLaunchpad[]
}>(), {
  thresholdMinutes: DEFAULT_PI_EXPIRY_THRESHOLD_MINUTES,
  showCharacterName: false,
  nextAction: null,
  now: undefined,
  launchpads: () => [],
})

const { t } = useI18n()
const { formatIsk, formatNumber, formatTimeSince } = useFormatters()
const { typeNameLabel } = useTypeNames()
const {
  getTimerInfo,
  getTimerColorClasses,
  formatCycleTime,
  formatDailyOutput,
  isStaleData,
} = usePlanetaryTimers(computed(() => props.thresholdMinutes))
const {
  getSecurityColorClass,
  formatSecurity,
  getPlanetConfig,
  getPlanetIconUrl,
  getExtractorPins,
  getFactoryPins,
  getStoragePins,
  getColonyBorderClass,
  getNetFlowColorClass,
  formatNetFlow,
  getStorageFlowData,
  getColonyProduction,
} = usePlanetaryHelpers()


const { labelOf: nextActionLabelOf, isOverdue: isNextActionOverdue, whenOf: nextActionWhenOf } = useColonyNextActionText()

const nextActionNow = computed(() => props.now ?? Date.now())

const ROMAN_SKILL_LEVELS = ['0', 'I', 'II', 'III', 'IV', 'V']

const commandCenterSkillLabel = computed(() => {
  const level = props.colony.commandCenterSkillLevel
  if (level === null || level === undefined) return null
  return ROMAN_SKILL_LEVELS[level] ?? String(level)
})

const commandCenterUpgradable = computed(() => props.colony.commandCenterUpgradable === true)

const colonyUpdated = useUpdateFlash(() => JSON.stringify(props.colony))

defineEmits<{
  toggle: []
}>()
</script>

<template>
  <div
    data-testid="colony-card"
    class="relative colony-card bg-slate-900 rounded-xl overflow-hidden cursor-pointer"
    :class="[getColonyBorderClass(colony), expanded ? 'expanded' : '', { 'hud-updated': colonyUpdated }]"
    style="border-width: 1px;"
  >
    <!-- Colony Header Row -->
    <div
      role="button"
      tabindex="0"
      :aria-expanded="expanded"
      class="px-5 py-4"
      @click="$emit('toggle')"
      @keydown.enter.self.prevent="$emit('toggle')"
      @keydown.space.self.prevent="$emit('toggle')"
    >
      <div class="flex items-center gap-4">
        <!-- Planet info -->
        <div class="flex items-center gap-3 min-w-[240px]">
          <img
            loading="lazy"
            decoding="async"
            width="36"
            height="36"
            :src="getPlanetIconUrl(colony.planetType)"
            :alt="colony.planetType"
            class="w-9 h-9 rounded-full"
          />
          <div>
            <div class="flex items-center gap-2">
              <span class="text-white font-semibold text-[15px] truncate max-w-[180px]">
                {{ colony.planetName || `${colony.solarSystemName || t('pi.colony.unknown')} ${colony.planetId}` }}
              </span>
              <PiTierBadge :tier="colony.tier" />
              <span :class="['text-xs px-1.5 py-0.5 rounded-full font-medium uppercase tracking-wider border',
                getPlanetConfig(colony.planetType).badgeBg,
                getPlanetConfig(colony.planetType).badgeText,
                getPlanetConfig(colony.planetType).badgeBorder
              ]">
                {{ colony.planetType }}
              </span>
            </div>
            <div class="flex items-center gap-1.5 text-xs text-slate-500">
              <span>{{ colony.solarSystemName || t('pi.colony.unknown') }}</span>
              <span class="text-slate-500">|</span>
              <span :class="getSecurityColorClass(colony.solarSystemSecurity)" class="font-medium">{{ formatSecurity(colony.solarSystemSecurity) }}</span>
              <template v-if="showCharacterName">
                <span class="text-slate-500">|</span>
                <span data-testid="colony-character-name" class="text-cyan-400 truncate max-w-[160px]" :title="colony.characterName">{{ colony.characterName }}</span>
              </template>
            </div>
          </div>
        </div>

        <!-- Upgrade level -->
        <div class="flex items-center gap-1.5 min-w-[90px]">
          <span class="text-xs text-slate-500 mr-1">{{ t('pi.colony.commandCenterLevel') }}</span>
          <div class="flex gap-0.5">
            <div
              v-for="level in 5"
              :key="level"
              :class="['w-3.5 h-1.5 rounded-xs', level <= colony.upgradeLevel ? 'bg-cyan-400' : 'bg-slate-700']"
            ></div>
          </div>
          <span
            v-if="commandCenterUpgradable"
            data-testid="cc-upgrade-badge"
            :title="t('pi.power.upgradeTooltip')"
            class="ml-1 text-xs px-1.5 py-0.5 rounded-full border font-medium uppercase tracking-wider whitespace-nowrap text-amber-400 bg-amber-500/10 border-amber-500/40"
          >
            {{ t('pi.power.upgradeBadge') }}
          </span>
        </div>

        <!-- CPU and powergrid -->
        <div class="grid grid-cols-2 gap-3 w-[260px] shrink-0">
          <PiPowerGauge kind="cpu" :used="colony.cpuUsed" :max="colony.cpuMax" />
          <PiPowerGauge kind="pg" :used="colony.powergridUsed" :max="colony.powergridMax" />
        </div>

        <!-- Installations -->
        <div class="min-w-[60px] text-center">
          <span class="text-white font-medium">{{ colony.numPins }}</span>
          <span class="text-slate-500 text-xs ml-1">{{ t('pi.colony.installationUnit', colony.numPins) }}</span>
        </div>

        <!-- Extractor timers -->
        <div class="flex items-center gap-3 flex-1">
          <!-- Detail loaded: show individual extractor timers -->
          <template v-if="colony.pins.length > 0">
            <template v-for="pin in getExtractorPins(colony)" :key="pin.pinId">
              <div class="flex items-center gap-1.5">
                <div :class="['w-2 h-2 rounded-full', getTimerColorClasses(getTimerInfo(pin.expiryTime).status).dot, getTimerColorClasses(getTimerInfo(pin.expiryTime).status).pulse]"></div>
                <span :class="['font-mono-tech text-sm', getTimerColorClasses(getTimerInfo(pin.expiryTime).status).text, getTimerInfo(pin.expiryTime).status === 'expired' ? 'font-bold' : '']">
                  {{ getTimerInfo(pin.expiryTime).formatted }}
                </span>
                <PiTimerSoonMark :label="getTimerInfo(pin.expiryTime).statusLabel" />
              </div>
            </template>
            <template v-if="getExtractorPins(colony).length === 0">
              <PiFactoryProgress v-if="colony.factoryProgress" :progress="colony.factoryProgress" :threshold-minutes="thresholdMinutes" :autonomy-days="colony.factoryAutonomyDays ?? null" :refill-by="colony.factoryRefillBy ?? null" />
              <span v-else class="text-slate-500 text-xs italic">
                {{ t('pi.colony.noExtractors') }}
              </span>
            </template>
          </template>
          <!-- Collection mode: show summary from colony-level metadata -->
          <template v-else-if="colony.extractorCount > 0">
            <div class="flex items-center gap-1.5">
              <div :class="['w-2 h-2 rounded-full', getTimerColorClasses(getTimerInfo(colony.nearestExpiry).status).dot, getTimerColorClasses(getTimerInfo(colony.nearestExpiry).status).pulse]"></div>
              <span :class="['font-mono-tech text-sm', getTimerColorClasses(getTimerInfo(colony.nearestExpiry).status).text, getTimerInfo(colony.nearestExpiry).status === 'expired' ? 'font-bold' : '']">
                {{ getTimerInfo(colony.nearestExpiry).formatted }}
              </span>
              <PiTimerSoonMark :label="getTimerInfo(colony.nearestExpiry).statusLabel" />
            </div>
            <span class="text-slate-500 text-xs">
              &middot; {{ t('common.units.extractor', colony.extractorCount) }}
            </span>
          </template>
          <!-- No extractors at all -->
          <PiFactoryProgress v-else-if="colony.factoryProgress" :progress="colony.factoryProgress" :threshold-minutes="thresholdMinutes" :autonomy-days="colony.factoryAutonomyDays ?? null" :refill-by="colony.factoryRefillBy ?? null" />
          <span v-else class="text-slate-500 text-xs italic">
            {{ t('pi.colony.noExtractors') }}
          </span>
        </div>

        <div v-if="nextAction" class="min-w-[130px] max-w-[160px] text-right">
          <div
            data-testid="next-action-label"
            :data-action-type="nextAction.type"
            :data-overdue="String(isNextActionOverdue(nextAction, nextActionNow))"
            :class="['text-xs font-semibold uppercase tracking-wider truncate', isNextActionOverdue(nextAction, nextActionNow) ? 'text-red-400' : 'text-slate-300']"
            :title="nextActionLabelOf(nextAction.type)"
          >
            {{ nextActionLabelOf(nextAction.type) }}
          </div>
          <div :class="['font-mono-tech text-xs', isNextActionOverdue(nextAction, nextActionNow) ? 'text-red-400' : 'text-slate-500']">
            {{ nextActionWhenOf(nextAction, nextActionNow) }}
          </div>
        </div>

        <!-- Last update -->
        <div class="text-right min-w-[100px]">
          <div class="text-table-cell text-slate-500">{{ t('pi.colony.updatedSince', { since: formatTimeSince(colony.cachedAt) }) }}</div>
          <div v-if="isStaleData(colony.cachedAt)" class="mt-0.5">
            <span class="stale-badge text-xs text-slate-900 px-1.5 py-0.5 rounded-full font-medium">{{ t('pi.colony.stale') }}</span>
          </div>
        </div>

        <!-- Expand chevron -->
        <svg
          :class="['w-5 h-5 text-slate-500 transition-transform duration-200', expanded ? 'rotate-180' : '']"
          fill="none" stroke="currentColor" viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
        </svg>
      </div>
    </div>

    <!-- ============ EXPANDED COLONY DETAIL ============ -->
    <div v-if="expanded" class="border-t border-slate-800">
      <div class="px-5 py-4 space-y-5">

        <!-- Command center -->
        <div data-testid="command-center-block" class="bg-slate-800/50 rounded-lg p-3 border border-slate-700">
          <h4 class="text-sm font-semibold text-slate-300 uppercase tracking-wider mb-2">{{ t('pi.power.commandCenter.title') }}</h4>
          <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm">
            <span class="text-white font-medium">{{ t('pi.power.commandCenter.level', { level: colony.upgradeLevel }) }}</span>
            <span class="flex items-center gap-1.5 min-w-0 text-slate-400">
              <span class="truncate">{{ t('pi.power.commandCenter.skill') }}</span>
              <span v-if="commandCenterSkillLabel !== null" data-testid="command-center-skill" class="text-cyan-400 font-mono-tech">{{ commandCenterSkillLabel }}</span>
              <span v-else data-testid="command-center-skill-unknown" :title="t('pi.power.commandCenter.unknownTooltip')" class="text-slate-500 italic">{{ t('pi.power.commandCenter.unknown') }}</span>
            </span>
            <span
              v-if="commandCenterUpgradable"
              data-testid="cc-upgrade-signal"
              class="text-xs px-1.5 py-0.5 rounded-full border font-medium uppercase tracking-wider text-amber-400 bg-amber-500/10 border-amber-500/40"
            >
              {{ t('pi.power.commandCenter.upgradeSignal', { skill: commandCenterSkillLabel }) }}
            </span>
          </div>
        </div>

        <!-- Extractors Detail -->
        <div v-if="getExtractorPins(colony).length > 0">
          <h4 class="text-sm font-semibold text-slate-300 uppercase tracking-wider mb-3 flex items-center gap-2">
            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
            </svg>
            {{ t('pi.colony.extractors') }}
          </h4>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div
              v-for="pin in getExtractorPins(colony)"
              :key="pin.pinId"
              class="bg-slate-800/50 rounded-lg p-3 border border-slate-700"
            >
              <div class="flex items-center justify-between mb-2">
                <div class="flex items-center gap-2">
                  <div :class="['w-7 h-7 rounded-sm border flex items-center justify-center',
                    pin.outputTier ? TIER_CONFIG[pin.outputTier]?.badgeBg || 'bg-slate-700' : 'bg-slate-700',
                    pin.outputTier ? TIER_CONFIG[pin.outputTier]?.badgeBorder || 'border-slate-600' : 'border-slate-600']">
                    <span :class="['text-[9px] font-bold',
                      pin.outputTier ? TIER_CONFIG[pin.outputTier]?.badgeText || 'text-slate-400' : 'text-slate-400']">
                      {{ pin.outputTier || 'P0' }}
                    </span>
                  </div>
                  <div>
                    <span class="text-white text-sm font-medium">{{ pin.extractorProductTypeId !== null ? typeNameLabel(pin.extractorProductName, pin.extractorProductTypeId) : typeNameLabel(pin.typeName, pin.typeId) }}</span>
                    <div class="text-xs text-slate-500">{{ t('pi.colony.extractionUnit') }}</div>
                  </div>
                </div>
                <div class="text-right">
                  <div :class="['flex items-center justify-end gap-1.5 font-mono-tech text-lg font-bold', getTimerColorClasses(getTimerInfo(pin.expiryTime).status).text]">
                    {{ getTimerInfo(pin.expiryTime).formatted }}
                    <PiTimerSoonMark :label="getTimerInfo(pin.expiryTime).statusLabel" />
                  </div>
                  <div class="text-xs text-slate-500">{{ t('common.time.remaining') }}</div>
                </div>
              </div>
              <div class="grid grid-cols-3 gap-2 text-table-cell">
                <div class="bg-slate-800/50 rounded-sm px-2 py-1.5">
                  <span class="text-slate-500 block">{{ t('pi.colony.cycle') }}</span>
                  <span class="text-white font-medium">{{ formatCycleTime(pin.extractorCycleTime) }}</span>
                </div>
                <div class="bg-slate-800/50 rounded-sm px-2 py-1.5">
                  <span class="text-slate-500 block">{{ t('pi.colony.qtyPerCycle') }}</span>
                  <span class="text-white font-medium">{{ pin.extractorQtyPerCycle ? formatNumber(pin.extractorQtyPerCycle, 0) : '-' }}</span>
                </div>
                <div class="bg-slate-800/50 rounded-sm px-2 py-1.5">
                  <span class="text-slate-500 block">{{ t('pi.colony.extractorHeads') }}</span>
                  <span class="text-white font-medium">{{ pin.extractorNumHeads ?? '-' }}</span>
                </div>
              </div>
              <div class="mt-2 flex items-center justify-between text-table-cell">
                <span class="text-slate-500">{{ t('pi.colony.initialRate') }}</span>
                <span class="text-cyan-400 font-medium">{{ formatDailyOutput(pin) }}</span>
              </div>
              <PiExtractorYieldCurve
                :curve="pin.yieldCurve ?? null"
                :install-time="pin.installTime"
                :expiry-time="pin.expiryTime"
              />
            </div>
          </div>
        </div>

        <div v-if="launchpads.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <PiLaunchpadStockCurve
            v-for="launchpad in launchpads"
            :key="launchpad.pinId"
            :launchpad="launchpad"
          />
        </div>

        <PiExtractionBalance v-if="colony.extractionBalance && colony.extractionBalance.length > 0" :balance="colony.extractionBalance" />

        <!-- Factories Detail -->
        <div v-if="getFactoryPins(colony).length > 0">
          <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2">
            <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
            </svg>
            {{ t('pi.colony.factories') }} <span class="text-slate-500 font-normal">({{ getFactoryPins(colony).length }})</span>
          </h4>
          <div class="bg-slate-800/60 rounded-lg border border-slate-700/30 overflow-hidden">
            <DataTable>
              <table class="w-full text-sm">
                <thead>
                  <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-700/30">
                    <th class="text-left px-3 py-2 font-medium">{{ t('pi.colony.schema') }}</th>
                    <th class="text-left px-3 py-2 font-medium">{{ t('pi.colony.inputs') }}</th>
                    <th class="text-left px-3 py-2 font-medium">{{ t('pi.colony.output') }}</th>
                    <th class="text-right px-3 py-2 font-medium">{{ t('pi.colony.cycle') }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-700/20">
                  <tr v-for="pin in getFactoryPins(colony)" :key="pin.pinId" class="hover:bg-slate-700/20">
                    <td class="px-3 py-2 text-white font-medium">{{ pin.schematicName || typeNameLabel(pin.typeName, pin.typeId) }}</td>
                    <td class="px-3 py-2 text-slate-400 text-table-cell">
                      <template v-if="pin.schematicInputs && pin.schematicInputs.length > 0">
                        {{ pin.schematicInputs.map(i => `${formatNumber(i.quantity, 0)} ${typeNameLabel(i.typeName, i.typeId)}`).join(' + ') }}
                      </template>
                      <span v-else class="text-slate-500">-</span>
                    </td>
                    <td class="px-3 py-2">
                      <template v-if="pin.schematicOutput">
                        <div class="flex items-center gap-1.5">
                          <span v-if="pin.outputTier" :class="['text-[9px] px-1 py-0.5 rounded-sm border font-bold',
                            TIER_CONFIG[pin.outputTier]?.badgeBg, TIER_CONFIG[pin.outputTier]?.badgeText, TIER_CONFIG[pin.outputTier]?.badgeBorder]">
                            {{ pin.outputTier }}
                          </span>
                          <span :class="['text-table-cell', pin.outputTier ? TIER_CONFIG[pin.outputTier]?.badgeText || 'text-white' : 'text-white']">
                            {{ formatNumber(pin.schematicOutput.quantity, 0) }} {{ typeNameLabel(pin.schematicOutput.typeName, pin.schematicOutput.typeId) }}
                          </span>
                        </div>
                      </template>
                      <span v-else class="text-slate-500 text-xs">-</span>
                    </td>
                    <td class="px-3 py-2 text-right text-slate-400 text-table-cell font-mono-tech tabular-nums">
                      {{ formatCycleTime(pin.schematicCycleTime) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </DataTable>
          </div>
        </div>

        <!-- Production + Storage side by side -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

          <!-- Per-colony production summary -->
          <div v-if="getColonyProduction(colony).length > 0">
            <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2">
              <svg class="w-3.5 h-3.5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
              </svg>
              {{ t('pi.colony.theoreticalPerDay') }}
            </h4>
            <div class="bg-slate-800/60 rounded-lg border border-slate-700/30 overflow-hidden">
              <div class="divide-y divide-slate-700/20">
                <div
                  v-for="prod in getColonyProduction(colony)"
                  :key="prod.typeId"
                  class="flex items-center justify-between px-3 py-2.5"
                >
                  <div class="flex items-center gap-1.5">
                    <span v-if="prod.outputTier" :class="['text-[9px] px-1 py-0.5 rounded-sm border font-bold',
                      TIER_CONFIG[prod.outputTier]?.badgeBg, TIER_CONFIG[prod.outputTier]?.badgeText, TIER_CONFIG[prod.outputTier]?.badgeBorder]">
                      {{ prod.outputTier }}
                    </span>
                    <span :class="['text-sm', prod.outputTier ? TIER_CONFIG[prod.outputTier]?.badgeText || 'text-white' : 'text-white']">
                      {{ typeNameLabel(prod.typeName, prod.typeId) }}
                    </span>
                  </div>
                  <div class="text-right flex items-center gap-3">
                    <span class="text-slate-500 text-table-cell font-mono-tech">{{ t('pi.colony.quantityPerDay', { quantity: formatNumber(prod.dailyQuantity, 0) }) }}</span>
                    <span class="text-cyan-400 text-sm font-medium font-mono-tech min-w-[70px] text-right">
                      {{ prod.dailyIskValue > 0 ? formatIsk(prod.dailyIskValue) : '-' }}
                    </span>
                  </div>
                </div>
              </div>
              <!-- Total row -->
              <div v-if="getColonyProduction(colony).length > 0" class="border-t border-slate-700/50 px-3 py-2.5 flex items-center justify-between bg-slate-800/30">
                <span class="text-cyan-400 text-sm font-semibold">{{ t('pi.production.total') }}</span>
                <span class="text-cyan-400 text-sm font-bold font-mono-tech">
                  {{ formatIsk(getColonyProduction(colony).reduce((sum, p) => sum + p.dailyIskValue, 0)) }}
                </span>
              </div>
            </div>
          </div>

          <!-- Flow View (routes-based) -->
          <div v-if="getStoragePins(colony).length > 0">
            <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2">
              <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
              </svg>
              {{ t('pi.colony.storageFlows') }}
            </h4>
            <div class="space-y-2">
              <div
                v-for="storagePin in getStoragePins(colony)"
                :key="storagePin.pinId"
                class="bg-slate-800/60 rounded-lg border border-slate-700/30 overflow-hidden"
              >
                <!-- Pin header -->
                <div class="px-3 py-2 flex items-center justify-between">
                  <span class="text-slate-300 text-sm font-medium">{{ typeNameLabel(storagePin.typeName, storagePin.typeId) }}</span>
                  <span v-if="storagePin.capacity" class="text-table-cell text-slate-500 font-mono-tech">
                    {{ t('pi.colony.capacity', { value: formatNumber(storagePin.capacity, 0) }) }}
                  </span>
                </div>

                <!-- Flow data -->
                <template v-if="colony.routes.length > 0">
                  <template v-for="(flowData, _flowIndex) in [getStorageFlowData(colony, storagePin)]" :key="_flowIndex">
                    <div class="px-3 pb-3 space-y-2">
                      <!-- Incoming flows -->
                      <div v-if="flowData.incoming.length > 0" class="space-y-1">
                        <div class="flex items-center gap-1.5 text-xs text-emerald-400/70 uppercase tracking-wider font-medium">
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" />
                          </svg>
                          {{ t('pi.colony.incoming') }}
                        </div>
                        <div
                          v-for="flow in flowData.incoming"
                          :key="'in-' + flow.contentTypeId"
                          class="flex items-center justify-between pl-4 text-table-cell"
                        >
                          <span class="text-emerald-400">{{ typeNameLabel(flow.contentTypeName, flow.contentTypeId) }}</span>
                          <div class="flex items-center gap-3 text-slate-400 font-mono-tech">
                            <span>{{ t('pi.colony.quantityPerCycle', { quantity: formatNumber(flow.quantityPerCycle, 0) }) }}</span>
                            <span v-if="flow.dailyQuantity !== null" class="text-emerald-400/80">
                              {{ t('pi.colony.approxQuantityPerDay', { quantity: formatNumber(flow.dailyQuantity, 0) }) }}
                            </span>
                          </div>
                        </div>
                      </div>

                      <!-- Outgoing flows -->
                      <div v-if="flowData.outgoing.length > 0" class="space-y-1">
                        <div class="flex items-center gap-1.5 text-xs text-amber-400/70 uppercase tracking-wider font-medium">
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                          </svg>
                          {{ t('pi.colony.outgoing') }}
                        </div>
                        <div
                          v-for="flow in flowData.outgoing"
                          :key="'out-' + flow.contentTypeId"
                          class="flex items-center justify-between pl-4 text-table-cell"
                        >
                          <span class="text-amber-400">{{ typeNameLabel(flow.contentTypeName, flow.contentTypeId) }}</span>
                          <div class="flex items-center gap-3 text-slate-400 font-mono-tech">
                            <span>{{ t('pi.colony.quantityPerCycle', { quantity: formatNumber(flow.quantityPerCycle, 0) }) }}</span>
                            <span v-if="flow.dailyQuantity !== null" class="text-amber-400/80">
                              {{ t('pi.colony.approxQuantityPerDay', { quantity: formatNumber(flow.dailyQuantity, 0) }) }}
                            </span>
                          </div>
                        </div>
                      </div>

                      <!-- No flows -->
                      <div
                        v-if="flowData.incoming.length === 0 && flowData.outgoing.length === 0"
                        class="text-xs text-slate-500 italic py-1"
                      >
                        {{ t('pi.colony.noFlowConfigured') }}
                      </div>

                      <!-- Net flow summary -->
                      <div
                        v-if="flowData.incoming.length > 0 || flowData.outgoing.length > 0"
                        class="border-t border-slate-700/30 pt-2 mt-1 flex items-center justify-between text-table-cell"
                      >
                        <span class="text-slate-500">{{ t('pi.colony.netFlow') }}</span>
                        <div class="flex items-center gap-3">
                          <span :class="['font-mono-tech font-medium', getNetFlowColorClass(flowData.netDailyVolume)]">
                            {{ formatNetFlow(flowData.netDailyVolume) }}
                          </span>
                          <span
                            v-if="flowData.fillDays !== null"
                            class="text-slate-500 font-mono-tech"
                          >
                            {{ t('pi.colony.fillDays', { days: flowData.fillDays }) }}
                          </span>
                        </div>
                      </div>
                    </div>
                  </template>
                </template>

                <!-- No routes loaded -->
                <div v-else class="px-3 pb-2">
                  <span class="text-xs text-slate-500 italic">{{ t('pi.colony.loadingRoutes') }}</span>
                </div>
              </div>
            </div>
          </div>

        </div>

        <!-- No detail fallback -->
        <div v-if="getExtractorPins(colony).length === 0 && getFactoryPins(colony).length === 0 && getStoragePins(colony).length === 0">
          <p class="text-sm text-slate-500 italic">{{ t('pi.colony.noDetail') }}</p>
        </div>

      </div>
    </div>
  </div>
</template>

<style scoped>
.font-mono-tech {
  font-family: 'Share Tech Mono', monospace;
}

/* Timer pulse for expiring soon */
@keyframes urgentPulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.5; }
}
.timer-urgent {
  animation: urgentPulse 1.5s ease-in-out infinite;
}

/* Stale data shimmer */
@keyframes staleShimmer {
  0%, 100% { background-position: 0% 50%; }
  50% { background-position: 100% 50%; }
}
.stale-badge {
  background: linear-gradient(90deg, var(--color-warning), #d97706, var(--color-warning));
  background-size: 200% 100%;
  animation: staleShimmer 3s ease infinite;
}

/* Colony card hover */
.colony-card {
  transition: all 0.2s ease;
  border-left: 3px solid transparent;
}
.colony-card:hover {
  background: rgba(30, 41, 59, 0.5);
  border-left-color: rgba(6, 182, 212, 0.5);
}
.colony-card.expanded {
  border-left-color: rgb(6, 182, 212);
  background: rgba(30, 41, 59, 0.5);
}
</style>
