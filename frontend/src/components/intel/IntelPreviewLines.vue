<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { LABEL_CLASS } from '@/components/intel/intelStyles'
import type { PreviewLine } from '@/intel/chatLogWatcher'

defineProps<{
  lines: PreviewLine[]
}>()

const { t } = useI18n()

function parsedOf(line: PreviewLine): string {
  const { report } = line
  if (report === null) return t('intel.sources.ignoredNoSystem')
  const parts = [report.system.name]
  if (report.status === 'clear') parts.push(t('intel.report.clear'))
  else if (report.hostileCount !== null) parts.push(String(report.hostileCount))
  if (report.pilots.length > 0) parts.push(report.pilots.join(', '))
  if (report.ships.length > 0) parts.push(report.ships.join(', '))
  return parts.join(' · ')
}
</script>

<template>
  <div>
    <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.sources.preview') }}</p>
    <p v-if="lines.length === 0" class="text-[13px] text-slate-400">{{ t('intel.sources.noPreview') }}</p>
    <div v-else class="overflow-hidden rounded-md border border-slate-800 font-mono text-xs">
      <div v-for="(line, index) in lines" :key="`${line.at}-${index}`" class="grid grid-cols-2 border-b border-slate-800 last:border-b-0">
        <span class="truncate px-2 py-1.5 text-slate-400" :title="line.text">{{ line.text }}</span>
        <span class="truncate border-l border-slate-800 px-2 py-1.5" :class="line.report === null ? 'text-slate-500' : 'text-slate-200'" :title="parsedOf(line)">{{ parsedOf(line) }}</span>
      </div>
    </div>
  </div>
</template>
