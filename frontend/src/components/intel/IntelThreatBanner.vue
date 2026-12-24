<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'
import type { NearestThreat } from '@/intel/threats'

const props = defineProps<{
  threat: NearestThreat | null
  nowMs: number
}>()

const emit = defineEmits<{
  avoid: [solarSystemId: number]
}>()

const { t } = useI18n()

const headline = computed(() => {
  if (props.threat === null) return ''
  const { report } = props.threat
  return report.hostileCount === null
    ? t('intel.map.threat.hostilesUnknownCount', { system: report.system.name })
    : t('intel.map.threat.hostiles', { count: report.hostileCount, system: report.system.name }, report.hostileCount)
})

const details = computed(() => {
  if (props.threat === null) return ''
  const { report } = props.threat
  const age = formatReportAge(reportAgeSeconds(report.at, props.nowMs))
  return [report.pilots.join(', '), report.ships.join(', '), age === null ? t('intel.unknown') : age, report.source === 'relay' ? t('intel.relay.source') : report.channel].filter(part => part !== '').join(' · ')
})
</script>

<template>
  <div
    v-if="threat !== null"
    role="status"
    class="mb-3.5 grid grid-cols-[auto_1fr_auto] items-center gap-3.5 rounded-lg border border-l-[3px] border-red-400/25 border-l-red-400 bg-gradient-to-r from-red-400/15 to-red-400/5 px-3.5 py-2.5"
  >
    <div class="text-center font-mono text-3xl leading-none text-red-400">
      <span v-if="threat.jumps !== null">{{ threat.jumps }}</span>
      <span v-else class="text-base">{{ t('intel.unknown') }}</span>
      <small class="block font-display text-xs font-bold uppercase tracking-[0.14em] text-red-300">{{ t('intel.map.threat.jumps', threat.jumps === null ? 0 : threat.jumps) }}</small>
    </div>
    <div class="min-w-0">
      <p class="truncate font-display text-lg font-bold text-white">{{ headline }}</p>
      <span class="block truncate text-[13px] text-red-300">{{ details }}</span>
    </div>
    <button type="button" :class="[BUTTON_DANGER_CLASS, BUTTON_SMALL_CLASS]" @click="emit('avoid', threat.report.system.id)">{{ t('intel.map.threat.avoidRoute') }}</button>
  </div>
  <p v-else role="status" class="mb-3.5 rounded-lg border border-emerald-400/25 bg-emerald-400/5 px-3.5 py-2.5 text-[13px] text-emerald-300">{{ t('intel.map.threat.none') }}</p>
</template>
