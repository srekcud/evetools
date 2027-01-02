<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCompanionCleared from '@/components/intel/IntelCompanionCleared.vue'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import IntelCompanionSecurity from '@/components/intel/IntelCompanionSecurity.vue'
import IntelCompanionSizes from '@/components/intel/IntelCompanionSizes.vue'
import type { IntelCompanionReaderStatus } from '@/components/intel/IntelCompanionHeader.vue'
import { BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { compactHeadline } from '@/intel/intelCompanion'
import type { IntelCompanionSizeKey } from '@/intel/intelCompanionSize'
import type { PilotSummary } from '@/intel/pilotDanger'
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
}>(), { topDanger: null, clearedThreat: null })

const emit = defineEmits<{ 'set-size': [size: IntelCompanionSizeKey]; route: [solarSystemId: number, solarSystemName: string] }>()

const { t } = useI18n()

const headline = computed(() => compactHeadline(props.threat, props.nowMs))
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
    <p v-if="headline === null" class="min-w-0 flex-1 truncate text-sm text-emerald-300" role="status">{{ t('intelCompanion.threat.none') }}<template v-if="clearedThreat !== null"> · <IntelCompanionCleared :report="clearedThreat" :now-ms="nowMs" /></template></p>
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
