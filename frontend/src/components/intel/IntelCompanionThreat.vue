<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCompanionCleared from '@/components/intel/IntelCompanionCleared.vue'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import { BUTTON_ACCENT_CLASS, BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS, THREAT_ALERT_FRAME_CLASS, THREAT_ALERT_PULSE_CLASS, threatToneClass } from '@/components/intel/intelStyles'
import { useThreatBlindMessage } from '@/composables/useThreatBlindMessage'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { PilotSummary } from '@/intel/pilotDanger'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'
import type { ThreatBlindReason } from '@/intel/threatBlind'
import type { NearestThreat } from '@/intel/threats'

const props = withDefaults(defineProps<{
  threat: NearestThreat | null
  clearedThreat?: ChannelReport | null
  topDanger?: PilotSummary | null
  nowMs: number
  feedback: string | null
  blindReason?: ThreatBlindReason | null
  errorCause?: string | null
  alertActive?: boolean
  pulsing?: boolean
}>(), { clearedThreat: null, topDanger: null, blindReason: null, errorCause: null, alertActive: false, pulsing: false })

const emit = defineEmits<{ route: [solarSystemId: number, solarSystemName: string]; 'open-sources': [] }>()

const { t } = useI18n()

const blindMessage = useThreatBlindMessage(() => props.blindReason, () => props.errorCause)

const headline = computed(() => {
  if (props.threat === null) return ''
  const { report } = props.threat
  return report.hostileCount === null
    ? t('intel.map.threat.hostilesUnknownCount', { system: report.system.name })
    : t('intel.map.threat.hostiles', { count: report.hostileCount, system: report.system.name }, report.hostileCount)
})

const tone = computed(() => props.threat === null ? null : threatToneClass(reportAgeSeconds(props.threat.report.at, props.nowMs)))

const details = computed(() => {
  if (props.threat === null) return ''
  const { report } = props.threat
  const age = formatReportAge(reportAgeSeconds(report.at, props.nowMs))
  const ageText = age === null ? t('intel.unknown') : t('intel.pilots.ago', { age })
  const characterText = props.threat.characterName ? t('intelCompanion.threat.fromCharacter', { name: props.threat.characterName }) : ''
  return [report.pilots.join(', '), report.ships.join(', '), ageText, characterText, report.source === 'relay' ? t('intel.relay.source') : report.channel].filter(part => part !== '').join(' · ')
})
</script>

<template>
  <div class="mx-3 mt-2 flex-shrink-0">
    <div
      v-if="threat !== null"
      role="status"
      class="grid grid-cols-[auto_1fr_auto] items-center gap-2.5 border-l-2 bg-gradient-to-r px-2 py-1.5"
      :class="[tone?.banner, alertActive && THREAT_ALERT_FRAME_CLASS, alertActive && pulsing && THREAT_ALERT_PULSE_CLASS]"
      :data-threat-alert="alertActive"
      data-testid="intel-companion-threat"
    >
      <div class="min-w-8 text-center font-mono text-2xl leading-none" :class="tone?.figure" data-testid="intel-companion-threat-jumps">
        <span v-if="threat.jumps !== null">{{ threat.jumps }}</span>
        <span v-else class="text-sm">{{ t('intel.unknown') }}</span>
        <small class="block font-display text-[9px] font-bold uppercase tracking-[0.14em]" :class="tone?.label">{{ t('intel.map.threat.jumps', threat.jumps === null ? 0 : threat.jumps) }}</small>
      </div>
      <div class="min-w-0">
        <p class="truncate text-[13px] font-bold text-white" :title="headline">{{ headline }}</p>
        <span class="block truncate text-xs" :class="tone?.detail" :title="details">{{ details }}</span>
        <IntelCompanionCleared v-if="clearedThreat !== null" :report="clearedThreat" :now-ms="nowMs" class="block text-xs text-emerald-300" />
      </div>
      <div class="flex flex-col items-end gap-1.5">
        <IntelDangerScore v-if="topDanger !== null" :danger="topDanger" level :title="t('intelCompanion.bar.dangerTitle')" />
        <button
          type="button"
          :class="[BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS]"
          :title="t('intelCompanion.threat.routeTitle', { system: threat.report.system.name })"
          data-testid="intel-companion-route"
          @click="emit('route', threat.report.system.id, threat.report.system.name)"
        >{{ t('intelCompanion.threat.route') }}</button>
      </div>
    </div>
    <div
      v-else-if="blindMessage !== null"
      role="status"
      class="grid grid-cols-[auto_1fr_auto] items-center gap-2.5 border-l-2 border-amber-400 bg-amber-400/5 px-2 py-1.5"
      data-testid="intel-companion-unknown-threat"
    >
      <span class="min-w-8 text-center font-mono text-2xl leading-none text-amber-400" aria-hidden="true">?</span>
      <div class="min-w-0">
        <p class="truncate text-[13px] font-bold text-amber-200">{{ t('intelCompanion.threat.unknown') }}</p>
        <span class="block truncate text-xs text-slate-400" :title="blindMessage">{{ blindMessage }}</span>
      </div>
      <button
        type="button"
        :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS]"
        :title="t('intelCompanion.threat.sourcesTitle')"
        data-testid="intel-companion-open-sources"
        @click="emit('open-sources')"
      >{{ t('intelCompanion.threat.sources') }}</button>
    </div>
    <p v-else role="status" class="border-l-2 border-emerald-400 bg-emerald-400/5 px-2 py-1.5 text-[13px] text-emerald-300" data-testid="intel-companion-no-threat">{{ t('intelCompanion.threat.none') }}<template v-if="clearedThreat !== null"> · <IntelCompanionCleared :report="clearedThreat" :now-ms="nowMs" /></template></p>
    <p v-if="feedback !== null" role="status" class="mt-1 text-xs text-slate-400" data-testid="intel-companion-feedback">{{ feedback }}</p>
  </div>
</template>
