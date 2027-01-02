<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'

const props = defineProps<{
  report: ChannelReport
  nowMs: number
}>()

const { t } = useI18n()

const line = computed(() => {
  const age = formatReportAge(reportAgeSeconds(props.report.at, props.nowMs))
  return t('intelCompanion.threat.cleared', { system: props.report.system.name, ago: age === null ? t('intel.unknown') : t('intel.pilots.ago', { age }) })
})
</script>

<template>
  <span class="truncate" :title="line" data-testid="intel-companion-cleared">{{ line }}</span>
</template>
