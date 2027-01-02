<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCompanionCleared from '@/components/intel/IntelCompanionCleared.vue'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import IntelCompanionSecurity from '@/components/intel/IntelCompanionSecurity.vue'
import IntelCompanionSizes from '@/components/intel/IntelCompanionSizes.vue'
import type { IntelCompanionReaderStatus } from '@/components/intel/IntelCompanionHeader.vue'
import { BUTTON_ACCENT_CLASS, BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS, THREAT_ALERT_FRAME_CLASS, THREAT_ALERT_PULSE_CLASS, threatToneClass } from '@/components/intel/intelStyles'
import { useThreatBlindMessage } from '@/composables/useThreatBlindMessage'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { IntelCompanionSizeKey } from '@/intel/intelCompanionSize'
import type { PilotSummary } from '@/intel/pilotDanger'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'
import type { ThreatBlindReason } from '@/intel/threatBlind'
import type { NearestThreat } from '@/intel/threats'

const props = withDefaults(defineProps<{
  size: IntelCompanionSizeKey
  systemName: string | null
  security: number | null
  threat: NearestThreat | null
  clearedThreat?: ChannelReport | null
  topDanger?: PilotSummary | null
  lastReport?: ChannelReport | null
  nowMs: number
  readerStatus: IntelCompanionReaderStatus
  soundThresholdJumps: number
  blindReason?: ThreatBlindReason | null
  errorCause?: string | null
  alertActive?: boolean
  pulsing?: boolean
}>(), { topDanger: null, lastReport: null, clearedThreat: null, blindReason: null, errorCause: null, alertActive: false, pulsing: false })

const emit = defineEmits<{ 'set-size': [size: IntelCompanionSizeKey]; route: [solarSystemId: number, solarSystemName: string]; 'open-sources': [] }>()

const { t } = useI18n()

const blindMessage = useThreatBlindMessage(() => props.blindReason, () => props.errorCause)

function agoText(report: ChannelReport): string {
  const age = formatReportAge(reportAgeSeconds(report.at, props.nowMs))
  return age === null ? t('intel.unknown') : t('intel.pilots.ago', { age })
}

const tone = computed(() => props.threat === null ? null : threatToneClass(reportAgeSeconds(props.threat.report.at, props.nowMs)))

const headline = computed(() => {
  if (props.threat === null) return ''
  const { report } = props.threat
  return report.hostileCount === null
    ? t('intel.map.threat.hostilesUnknownCount', { system: report.system.name })
    : t('intel.map.threat.hostiles', { count: report.hostileCount, system: report.system.name }, report.hostileCount)
})

const threatSummary = computed(() => {
  if (props.threat === null) return ''
  const { report, viaSystemName } = props.threat
  const via = viaSystemName === undefined ? '' : t('intelCompanion.bar.via', { system: viaSystemName })
  return [agoText(report), report.ships.join(', '), via].filter(part => part !== '').join(' · ')
})

const lastReportText = computed(() => {
  if (props.lastReport === null) return null
  return t('intelCompanion.bar.lastReport', { system: props.lastReport.system.name, status: t(`intel.report.${props.lastReport.status}`), ago: agoText(props.lastReport) })
})
</script>

<template>
  <div
    class="flex min-w-0 flex-1 flex-col justify-center gap-1 px-3"
    :class="[alertActive && THREAT_ALERT_FRAME_CLASS, alertActive && pulsing && THREAT_ALERT_PULSE_CLASS]"
    :data-threat-alert="alertActive"
    data-testid="intel-companion-bar"
  >
    <div class="flex min-w-0 items-center gap-2" data-testid="intel-companion-bar-system">
      <div class="flex min-w-0 flex-1 items-baseline gap-1.5">
        <h2 class="truncate text-sm font-bold text-slate-100" :title="systemName ?? undefined">{{ systemName === null ? t('intelCompanion.header.positionUnknown') : systemName }}</h2>
        <IntelCompanionSecurity v-if="security !== null" :security="security" />
      </div>
      <span class="flex-shrink-0 text-xs font-semibold uppercase tracking-wider" :class="readerStatus === 'live' ? 'text-emerald-400' : 'text-amber-400'" data-testid="intel-companion-reader">
        {{ t(`intelCompanion.reader.${readerStatus}`) }}
      </span>
      <IntelCompanionSizes :size="size" @set-size="emit('set-size', $event)" />
    </div>
    <template v-if="threat !== null">
      <div class="flex min-w-0 items-center gap-2" data-testid="intel-companion-bar-threat">
        <span v-if="threat.jumps !== null" class="flex-shrink-0 font-mono text-[26px] leading-none" :class="tone?.figure" data-testid="intel-companion-bar-jumps">{{ threat.jumps }}</span>
        <span v-else class="flex-shrink-0 font-mono text-sm leading-none" :class="tone?.figure" data-testid="intel-companion-bar-jumps">{{ t('intel.unknown') }}</span>
        <span class="flex-shrink-0 font-display text-xs font-semibold uppercase tracking-wider" :class="tone?.label">{{ t('intel.map.threat.jumps', threat.jumps === null ? 0 : threat.jumps) }}</span>
        <p class="min-w-0 flex-1 truncate text-sm font-bold text-white" role="status" :title="headline" data-testid="intel-companion-bar-headline">{{ headline }}</p>
        <button
          type="button"
          :class="[BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS, 'flex-shrink-0']"
          :title="t('intelCompanion.threat.routeTitle', { system: threat.report.system.name })"
          data-testid="intel-companion-route"
          @click="emit('route', threat.report.system.id, threat.report.system.name)"
        >{{ t('intelCompanion.threat.route') }}</button>
      </div>
      <div class="flex min-w-0 items-center gap-2 text-xs" :class="tone?.detail" data-testid="intel-companion-bar-details">
        <span class="min-w-0 flex-1 truncate" :title="threatSummary" data-testid="intel-companion-bar-summary">{{ threatSummary }}</span>
        <IntelDangerScore v-if="topDanger !== null" :danger="topDanger" level class="flex-shrink-0" :title="t('intelCompanion.bar.dangerTitle')" />
      </div>
    </template>
    <div v-else-if="blindMessage !== null" class="contents" role="status" data-testid="intel-companion-unknown-threat">
      <div class="flex min-w-0 items-center gap-2" data-testid="intel-companion-bar-threat">
        <span class="flex-shrink-0 font-mono text-[26px] leading-none text-amber-400" aria-hidden="true">?</span>
        <p class="min-w-0 flex-1 truncate text-sm font-bold text-amber-200">{{ t('intelCompanion.threat.unknown') }}</p>
        <button
          type="button"
          :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS, 'flex-shrink-0']"
          :title="t('intelCompanion.threat.sourcesTitle')"
          data-testid="intel-companion-open-sources"
          @click="emit('open-sources')"
        >{{ t('intelCompanion.threat.sources') }}</button>
      </div>
      <div class="flex min-w-0 items-center text-xs text-slate-400" data-testid="intel-companion-bar-details">
        <span class="min-w-0 flex-1 truncate" :title="blindMessage">{{ blindMessage }}</span>
      </div>
    </div>
    <template v-else>
      <div class="flex min-w-0 items-center gap-2" data-testid="intel-companion-bar-threat">
        <span class="flex-shrink-0 font-mono text-[26px] leading-none text-emerald-400" aria-hidden="true">✓</span>
        <p class="min-w-0 flex-1 truncate text-sm font-bold text-emerald-300" role="status" data-testid="intel-companion-no-threat">{{ t('intelCompanion.threat.none') }}</p>
      </div>
      <div class="flex min-w-0 items-center gap-2 text-xs text-slate-400" data-testid="intel-companion-bar-details">
        <IntelCompanionCleared v-if="clearedThreat !== null" :report="clearedThreat" :now-ms="nowMs" class="min-w-0 flex-1 text-emerald-300" />
        <span v-else-if="lastReportText !== null" class="min-w-0 flex-1 truncate" :title="lastReportText">{{ lastReportText }}</span>
        <span v-else class="min-w-0 flex-1"></span>
        <span class="flex-shrink-0 font-mono">{{ t('intel.alerts.withinJumps', { count: soundThresholdJumps }, soundThresholdJumps) }}</span>
      </div>
    </template>
  </div>
</template>
