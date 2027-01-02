<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import IntelCompanionBridges from '@/components/intel/IntelCompanionBridges.vue'
import IntelCompanionCharacters from '@/components/intel/IntelCompanionCharacters.vue'
import IntelCompanionFooter from '@/components/intel/IntelCompanionFooter.vue'
import IntelCompanionHeader, { type IntelCompanionReaderStatus } from '@/components/intel/IntelCompanionHeader.vue'
import IntelCompanionPilotPanel from '@/components/intel/IntelCompanionPilotPanel.vue'
import IntelCompanionPilots from '@/components/intel/IntelCompanionPilots.vue'
import IntelCompanionReports from '@/components/intel/IntelCompanionReports.vue'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import IntelMapSvg from '@/components/intel/IntelMapSvg.vue'
import IntelOriginStats from '@/components/intel/IntelOriginStats.vue'
import IntelShipTracker from '@/components/intel/IntelShipTracker.vue'
import { BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { useIntelCompanionDetail } from '@/composables/useIntelCompanionDetail'
import { useIntelCompanionPilots } from '@/composables/useIntelCompanionPilots'
import { useIntelCompanionView } from '@/composables/useIntelCompanionView'
import { useIntelReader } from '@/composables/useIntelReader'
import { useIntelThreatAlert } from '@/composables/useIntelThreatAlert'
import { useOpenWindow } from '@/composables/useOpenWindow'
import { useRestoredScroll } from '@/composables/useRestoredScroll'
import type { IntelCompanionSizeKey } from '@/intel/intelCompanionSize'
import { threatBlindReason } from '@/intel/threatBlind'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useIntelReportsStore } from '@/stores/intelReports'
import type { IntelSystemStat } from '@/types/intel'

const props = withDefaults(defineProps<{ size: IntelCompanionSizeKey; notice?: string | null }>(), { notice: null })
const emit = defineEmits<{ 'set-size': [size: IntelCompanionSizeKey]; 'open-sources': [] }>()

const { t } = useI18n()
const companion = useIntelCompanionStore()
const view = useIntelCompanionView()
const { state, errorCause } = useIntelReader()
const { reports } = storeToRefs(useIntelReportsStore())
const { alertSettings } = useIntelAlertSettings()
const { openWaypoint } = useOpenWindow()

const scrollRegion = ref<HTMLElement | null>(null)
const rootElement = ref<HTMLElement | null>(null)
const routeFeedback = ref<string | null>(null)
const noStats = new Map<number, IntelSystemStat>()
const noAvoided: number[] = []

const threatAlert = useIntelThreatAlert(view.threat, computed(() => alertSettings.value.soundThresholdJumps))

const windowTitle = computed(() => {
  const current = view.threat.value
  if (!threatAlert.active.value || current === null || current.jumps === null) return t('intelCompanion.windowTitle')
  const parts = [
    t('intelCompanion.windowTitleAlert', current.jumps),
    current.report.system.name,
  ]
  if (current.report.hostileCount !== null) parts.push(t('intelCompanion.windowTitleHostiles', current.report.hostileCount))
  return parts.join(' · ')
})

watch([windowTitle, rootElement], ([title, element]) => {
  if (element !== null) element.ownerDocument.title = title
})

const isBar = computed(() => props.size === 'bar')
const isDetail = computed(() => props.size === 'detail')
const threatSolarSystemId = computed(() => (view.threat.value === null ? null : view.threat.value.report.system.id))
const shownReports = computed(() => (isBar.value ? [] : view.recentReports.value))
const pilots = useIntelCompanionPilots(view.threat, view.now, shownReports)
const pilotPanelOpen = computed(() => pilots.selectedRow.value !== null)
useRestoredScroll(scrollRegion, pilotPanelOpen)
const detail = useIntelCompanionDetail({
  enabled: isDetail,
  characterSolarSystemId: view.characterSolarSystemId,
  threatSolarSystemId,
  ownCharacters: view.ownCharacters,
})

const readerStatus = computed<IntelCompanionReaderStatus>(() => {
  if (state.value === 'reading') return 'live'
  return state.value === 'needs-permission' ? 'permission' : 'stopped'
})

const blindReason = computed(() => threatBlindReason(state.value, reports.value, view.now.value))

const systemName = computed(() => (view.activeCharacter.value === null ? null : view.activeCharacter.value.solarSystemName))
const security = computed(() => (view.characterSystem.value === null ? null : view.characterSystem.value.security))
const regionName = computed(() => (view.characterSystem.value === null ? null : view.characterSystem.value.regionName))
const showsNoCharacter = computed(() => view.ownCharacters.value.length === 0 && !view.charactersLoading.value && view.charactersError.value === null)

async function routeTo(solarSystemId: number, solarSystemName: string): Promise<void> {
  const posted = await openWaypoint(solarSystemId)
  routeFeedback.value = posted ? t('intel.route.posted', { system: solarSystemName }) : t('intel.route.postFailed')
}
</script>

<template>
  <div
    ref="rootElement"
    data-testid="intel-companion"
    class="flex h-full w-full overflow-hidden border border-cyan-500/30 bg-slate-950 text-slate-200"
    :class="isBar ? 'items-center' : 'flex-col'"
  >
    <IntelCompanionBar
      v-if="isBar"
      :size="size"
      :system-name="systemName"
      :security="security"
      :threat="view.threat.value"
      :cleared-threat="view.clearedThreat.value"
      :top-danger="pilots.topDanger.value"
      :last-report="view.recentReports.value[0] ?? null"
      :now-ms="view.now.value"
      :reader-status="readerStatus"
      :sound-threshold-jumps="alertSettings.soundThresholdJumps"
      :blind-reason="blindReason"
      :error-cause="errorCause"
      :alert-active="threatAlert.active.value"
      :pulsing="threatAlert.pulsing.value"
      @set-size="emit('set-size', $event)"
      @route="routeTo"
      @open-sources="emit('open-sources')"
    />
    <template v-else>
      <IntelCompanionHeader
        :size="size"
        :system-name="systemName"
        :security="security"
        :region-name="regionName"
        :characters="view.ownCharacters.value"
        :active-character="view.activeCharacter.value"
        :reader-status="readerStatus"
        @set-size="emit('set-size', $event)"
        @select-character="companion.selectedCharacterId = $event"
      />
      <IntelCompanionThreat
        :threat="view.threat.value"
        :cleared-threat="view.clearedThreat.value"
        :top-danger="pilots.topDanger.value"
        :now-ms="view.now.value"
        :feedback="routeFeedback"
        :blind-reason="blindReason"
        :error-cause="errorCause"
        :alert-active="threatAlert.active.value"
        :pulsing="threatAlert.pulsing.value"
        @route="routeTo"
        @open-sources="emit('open-sources')"
      />
      <div ref="scrollRegion" class="min-h-0 flex-1 overflow-y-auto pb-2 [scrollbar-color:#273445_transparent] [scrollbar-width:thin]">
        <p v-if="view.charactersError.value !== null" role="alert" class="mx-3 mt-2 border-l-2 border-red-500 bg-red-500/10 px-2 py-1.5 text-xs text-red-300">{{ t('intel.map.charactersFailed', { cause: view.charactersError.value }) }}</p>
        <p v-else-if="showsNoCharacter" class="mx-3 mt-2 text-xs text-slate-400" role="status" data-testid="intel-companion-no-character">{{ t('intelCompanion.header.noCharacter') }}</p>
        <IntelCompanionPilotPanel
          v-if="pilots.selectedRow.value !== null && pilots.position.value !== null"
          :row="pilots.selectedRow.value"
          :position="pilots.position.value"
          :now-ms="view.now.value"
          :summary="pilots.selectedSummary.value"
          :card="pilots.selectedCard.value"
          :card-error="pilots.cardError.value"
          :retry-after-seconds="pilots.retryAfterSeconds.value"
          @close="pilots.closeCard"
          @next="pilots.selectNext"
        />
        <div v-show="!pilotPanelOpen">
          <div class="mx-3 mt-2" data-testid="intel-companion-map">
            <p v-if="view.characterSolarSystemId.value === null" class="border border-slate-800 px-3 py-4 text-center text-xs text-slate-400" role="status">{{ t('intelCompanion.map.hidden') }}</p>
            <p v-else-if="view.mapError.value !== null" role="alert" class="border-l-2 border-red-500 bg-red-500/10 px-2 py-1.5 text-xs text-red-300">{{ t('intel.map.failed', { cause: view.mapError.value }) }}</p>
            <p v-else-if="view.displayedSystems.value.length === 0" class="border border-slate-800 px-3 py-4 text-center text-xs text-slate-400" role="status">{{ t('intel.map.loading') }}</p>
            <template v-else>
              <div v-if="view.focusedSolarSystemId.value !== null" class="mb-1 flex items-center gap-2 text-xs text-slate-400">
                <span class="min-w-0 flex-1 truncate">{{ t('intelCompanion.map.focusedOn', { system: view.focusedSystemName.value === null ? t('intel.unknown') : view.focusedSystemName.value }) }}</span>
                <button type="button" :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS, 'flex-shrink-0']" data-testid="intel-companion-recenter" @click="view.recenter">{{ t('intelCompanion.map.recenter') }}</button>
              </div>
              <IntelMapSvg
                compact
                :systems="view.displayedSystems.value"
                :links="view.displayedLinks.value"
                :latest-report-by-system="view.latestBySystem.value"
                :stats-by-system="noStats"
                :own-character-names-by-system="view.ownCharacterNamesBySystem.value"
                :now-ms="view.now.value"
                :origin-id="view.displayedSolarSystemId.value"
                :selected-id="view.focusedSolarSystemId.value"
                :avoided-ids="noAvoided"
                :show-bridges="true"
                :show-own-characters="true"
                :show-kills="false"
                :show-jumps="false"
                :fleet-by-system="view.fleetBySystem.value"
                :trail="view.trail.value"
                @select="view.focusOn"
              />
            </template>
          </div>

          <div v-if="isDetail && systemName !== null" class="mx-3" data-testid="intel-companion-stats">
            <IntelOriginStats :system-name="systemName" :stat="detail.stat.value" :error="detail.statError.value" />
          </div>
          <IntelCompanionBridges v-if="isDetail" :bridges="detail.bridgesWithinRange.value" :error="detail.bridgesError.value" :range-jumps="companion.rangeJumps" @route="routeTo" />
          <IntelCompanionPilots
            v-if="isDetail"
            :rows="pilots.rows.value"
            :dangers="pilots.dangers.value"
            :retry-after-seconds="pilots.retryAfterSeconds.value"
            :selected-id="pilots.selectedCharacterId.value"
            @select="pilots.select"
          />
          <div v-if="isDetail" class="mx-3 mt-2" data-testid="intel-companion-ships">
            <IntelShipTracker :tracked="view.trackedShips.value" :selected-ship="view.selectedShipKey.value" :now-ms="view.now.value" @select="view.selectShip" />
          </div>
          <IntelCompanionReports
            :reports="view.recentReports.value"
            :jumps-by-solar-system-id="view.jumpsBySolarSystemId.value"
            :bridge-counts-by-solar-system-id="view.bridgeCountsBySolarSystemId.value"
            :focused-solar-system-id="view.focusedSolarSystemId.value"
            :now-ms="view.now.value"
            :danger-of="pilots.dangerOfReport"
            :retry-after-seconds="pilots.retryAfterSeconds.value"
            @focus="view.focusOn"
            @select-pilot="pilots.select"
          />
          <IntelCompanionCharacters v-if="isDetail" :distances="detail.characterDistances.value" :has-threat="view.threat.value !== null" :error="detail.routeError.value" />
        </div>
      </div>
      <IntelCompanionFooter :notice="notice" />
    </template>
  </div>
</template>
