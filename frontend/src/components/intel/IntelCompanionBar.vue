<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCompanionCleared from '@/components/intel/IntelCompanionCleared.vue'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import IntelCompanionSecurity from '@/components/intel/IntelCompanionSecurity.vue'
import IntelCompanionSizes from '@/components/intel/IntelCompanionSizes.vue'
import type { IntelCompanionReaderStatus } from '@/components/intel/IntelCompanionHeader.vue'
import { BUTTON_ACCENT_CLASS, BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import { useThreatBlindMessage } from '@/composables/useThreatBlindMessage'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { compactHeadline } from '@/intel/intelCompanion'
import type { IntelCompanionSizeKey } from '@/intel/intelCompanionSize'
import type { PilotSummary } from '@/intel/pilotDanger'
import type { ThreatBlindReason } from '@/intel/threatBlind'
import type { NearestThreat } from '@/intel/threats'

const props = withDefaults(defineProps<{
  size: IntelCompanionSizeKey
  systemName: string | null
  security: number | null
  threat: NearestThreat | null
  clearedThreat?: ChannelReport | null
  topDanger?: PilotSummary | null
  nowMs: number
  readerStatus: IntelCompanionReaderStatus
  soundThresholdJumps: number
  blindReason?: ThreatBlindReason | null
  errorCause?: string | null
}>(), { topDanger: null, clearedThreat: null, blindReason: null, errorCause: null })

const emit = defineEmits<{ 'set-size': [size: IntelCompanionSizeKey]; route: [solarSystemId: number, solarSystemName: string]; 'open-sources': [] }>()

const { t } = useI18n()

const headline = computed(() => compactHeadline(props.threat, props.nowMs))
const blindMessage = useThreatBlindMessage(() => props.blindReason, () => props.errorCause)
</script>

<template>
  <div class="flex min-w-0 flex-1 items-center gap-4 px-3" data-testid="intel-companion-bar">
    <div class="flex min-w-0 max-w-56 flex-shrink-0 items-baseline gap-2">
      <h2 class="truncate text-sm font-bold text-slate-100" :title="systemName ?? undefined">{{ systemName === null ? t('intelCompanion.header.positionUnknown') : systemName }}</h2>
      <IntelCompanionSecurity v-if="security !== null" :security="security" />
    </div>
    <span class="flex-shrink-0 text-xs font-semibold uppercase tracking-wider" :class="readerStatus === 'live' ? 'text-emerald-400' : 'text-amber-400'" data-testid="intel-companion-reader">
      {{ t(`intelCompanion.reader.${readerStatus}`) }}
    </span>
    <template v-if="headline === null && blindMessage !== null">
      <p class="flex min-w-0 flex-1 items-baseline gap-2 text-sm" role="status" data-testid="intel-companion-unknown-threat">
        <span class="flex-shrink-0 font-bold text-amber-200">? {{ t('intelCompanion.threat.unknown') }}</span>
        <span class="min-w-0 truncate text-xs text-slate-400" :title="blindMessage">{{ blindMessage }}</span>
      </p>
      <button
        type="button"
        :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS, 'flex-shrink-0']"
        :title="t('intelCompanion.threat.sourcesTitle')"
        data-testid="intel-companion-open-sources"
        @click="emit('open-sources')"
      >{{ t('intelCompanion.threat.sources') }}</button>
    </template>
    <p v-else-if="headline === null" class="min-w-0 flex-1 truncate text-sm text-emerald-300" role="status" data-testid="intel-companion-no-threat">{{ t('intelCompanion.threat.none') }}<template v-if="clearedThreat !== null"> · <IntelCompanionCleared :report="clearedThreat" :now-ms="nowMs" /></template></p>
    <p v-else class="min-w-0 flex-1 truncate font-mono text-lg text-red-300" role="status" :title="t('intelCompanion.bar.headlineTitle')" data-testid="intel-companion-headline">{{ headline }}</p>
    <IntelDangerScore v-if="threat !== null && topDanger !== null" :danger="topDanger" level class="flex-shrink-0" :title="t('intelCompanion.bar.dangerTitle')" />
    <button
      v-if="threat !== null"
      type="button"
      :class="[BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS, 'flex-shrink-0']"
      :title="t('intelCompanion.threat.routeTitle', { system: threat.report.system.name })"
      @click="emit('route', threat.report.system.id, threat.report.system.name)"
    >{{ t('intelCompanion.threat.route') }}</button>
    <span class="flex-shrink-0 font-mono text-xs text-slate-400">{{ t('intel.alerts.withinJumps', { count: soundThresholdJumps }, soundThresholdJumps) }}</span>
    <IntelCompanionSizes :size="size" @set-size="emit('set-size', $event)" />
  </div>
</template>
