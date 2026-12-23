<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelCheckbox from '@/components/intel/IntelCheckbox.vue'
import { useFormatters } from '@/composables/useFormatters'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { formatReportAge, reportAgeBand, reportAgeSeconds, type ReportAgeBand } from '@/intel/reportAge'

const BAND_TEXT_CLASS: Record<ReportAgeBand, string> = {
  fresh: 'text-red-400 border-red-400',
  recent: 'text-orange-400 border-orange-400',
  aging: 'text-amber-400 border-amber-400',
  clear: 'text-emerald-400 border-emerald-400',
  old: 'text-slate-500 border-slate-500',
}

const props = defineProps<{
  reports: ChannelReport[]
  jumpsBySolarSystemId: ReadonlyMap<number, number>
  nowMs: number
}>()

const rangeOnly = defineModel<boolean>('rangeOnly', { required: true })

const { t } = useI18n()
const { formatDateTime } = useFormatters()
const expandedKeys = ref<string[]>([])

const shownReports = computed(() =>
  props.reports.filter(report => !rangeOnly.value || props.jumpsBySolarSystemId.has(report.system.id)),
)

function keyOf(report: ChannelReport): string {
  return `${report.at}-${report.channel}-${report.system.id}-${report.reporter}`
}

function toggleRaw(report: ChannelReport): void {
  const key = keyOf(report)
  expandedKeys.value = expandedKeys.value.includes(key) ? expandedKeys.value.filter(candidate => candidate !== key) : [...expandedKeys.value, key]
}

function ageOf(report: ChannelReport): string | null {
  return formatReportAge(reportAgeSeconds(report.at, props.nowMs))
}

function bandClassOf(report: ChannelReport): string {
  return BAND_TEXT_CLASS[reportAgeBand(reportAgeSeconds(report.at, props.nowMs), report.status)]
}

function rawLineOf(report: ChannelReport): string {
  return `[ ${formatDateTime(new Date(report.at).toISOString())} ] ${report.reporter} > ${report.text}`
}
</script>

<template>
  <IntelCard :title="t('intel.feed.title')" :count="shownReports.length">
    <template #actions>
      <IntelCheckbox v-model="rangeOnly" :label="t('intel.feed.rangeOnly')" />
    </template>
    <p v-if="shownReports.length === 0" class="px-3.5 py-4 text-[13px] text-slate-400">{{ t('intel.feed.empty') }}</p>
    <ul v-else class="max-h-96 overflow-auto">
      <li v-for="report in shownReports" :key="keyOf(report)" class="border-b border-slate-800/50">
        <div class="grid grid-cols-[44px_1fr_auto] items-center gap-2.5 border-l-[3px] px-3 py-1.5" :class="bandClassOf(report)">
          <span class="font-mono text-[12.5px]">
            <template v-if="ageOf(report) !== null">{{ ageOf(report) }}</template>
            <template v-else>{{ t('intel.unknown') }}</template>
          </span>
          <div class="min-w-0">
            <p class="flex items-center gap-1.5 font-display text-[15px] font-bold text-slate-100">
              <span class="truncate">{{ report.system.name }}</span>
              <span class="shrink-0 rounded border border-current px-1 font-mono text-[11px] font-normal">
                <template v-if="jumpsBySolarSystemId.has(report.system.id)">{{ jumpsBySolarSystemId.get(report.system.id) }}</template>
                <template v-else>{{ t('intel.unknown') }}</template>
              </span>
            </p>
            <p class="truncate text-xs text-slate-400">
              <template v-if="report.status === 'clear'">{{ t('intel.report.clear') }}</template>
              <template v-else>
                {{ report.pilots.join(', ') }}
                <span v-if="report.pilots.length === 0">{{ report.hostileCount === null ? t('intel.report.unnamedUnknownCount') : t('intel.report.unnamed', { count: report.hostileCount }, report.hostileCount) }}</span>
                <span v-if="report.ships.length > 0"> · {{ report.ships.join(', ') }}</span>
              </template>
            </p>
          </div>
          <div class="flex min-w-0 flex-col items-end gap-0.5">
            <span class="max-w-28 truncate font-display text-[10px] font-semibold uppercase tracking-wider text-slate-500" :title="report.channel">{{ report.channel }}</span>
            <button type="button" class="text-[11px] text-slate-400 underline decoration-dotted hover:text-slate-200" :aria-expanded="expandedKeys.includes(keyOf(report))" @click="toggleRaw(report)">
              {{ t('intel.feed.rawLine') }}
            </button>
          </div>
        </div>
        <p v-if="expandedKeys.includes(keyOf(report))" class="break-all bg-slate-950/60 px-3 py-1.5 font-mono text-[11px] text-slate-500">{{ rawLineOf(report) }}</p>
      </li>
    </ul>
  </IntelCard>
</template>
