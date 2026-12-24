<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { REPORT_BAND_CLASS } from '@/components/intel/intelStyles'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { formatReportAge, reportAgeBand, reportAgeSeconds } from '@/intel/reportAge'

const props = defineProps<{
  reports: ChannelReport[]
  jumpsBySolarSystemId: ReadonlyMap<number, number>
  focusedSolarSystemId: number | null
  nowMs: number
}>()

const emit = defineEmits<{ focus: [solarSystemId: number] }>()

const { t } = useI18n()

function keyOf(report: ChannelReport): string {
  return `${report.at}-${report.channel}-${report.system.id}-${report.reporter}`
}

function ageOf(report: ChannelReport): string {
  const age = formatReportAge(reportAgeSeconds(report.at, props.nowMs))
  return age === null ? t('intel.unknown') : age
}

function bandClassOf(report: ChannelReport): string {
  return REPORT_BAND_CLASS[reportAgeBand(reportAgeSeconds(report.at, props.nowMs), report.status)]
}

function jumpsOf(report: ChannelReport): string {
  const jumps = props.jumpsBySolarSystemId.get(report.system.id)
  return jumps === undefined ? t('intel.unknown') : String(jumps)
}

function sourceLabelOf(report: ChannelReport): string {
  return report.source === 'relay' ? t('intel.relay.source') : report.channel
}

function summaryOf(report: ChannelReport): string {
  if (report.status === 'clear') return t('intel.report.clear')
  const named = report.pilots.join(', ')
  const unnamed = report.hostileCount === null ? t('intel.report.unnamedUnknownCount') : t('intel.report.unnamed', { count: report.hostileCount }, report.hostileCount)
  return [report.pilots.length > 0 ? named : unnamed, report.ships.join(', ')].filter(part => part !== '').join(' · ')
}
</script>

<template>
  <section class="mt-2.5 flex-shrink-0" :aria-label="t('intel.feed.title')">
    <h3 class="mx-3 mb-1 flex items-center gap-1.5 font-display text-xs font-bold uppercase tracking-[0.14em] text-cyan-400">
      {{ t('intel.feed.title') }}
      <span class="font-mono font-normal tracking-normal text-slate-400">{{ reports.length }}</span>
    </h3>
    <p v-if="reports.length === 0" class="px-3 py-2 text-xs text-slate-400" data-testid="intel-companion-no-reports">{{ t('intel.feed.empty') }}</p>
    <ul v-else class="flex flex-col gap-0.5 px-3" data-testid="intel-companion-reports">
      <li v-for="report in reports" :key="keyOf(report)">
        <button
          type="button"
          class="grid w-full grid-cols-[38px_1fr_auto] items-center gap-2 border-l-2 bg-white/[0.02] px-1.5 py-1 text-left hover:bg-white/[0.06]"
          :class="[bandClassOf(report), report.system.id === focusedSolarSystemId ? 'bg-white/[0.08]' : '']"
          :aria-pressed="report.system.id === focusedSolarSystemId"
          :aria-label="t('intelCompanion.reports.focus', { system: report.system.name })"
          @click="emit('focus', report.system.id)"
        >
          <span class="font-mono text-[11.5px]">{{ ageOf(report) }}</span>
          <span class="min-w-0">
            <span class="flex items-center gap-1 text-[13px] font-semibold text-slate-100">
              <span class="truncate">{{ report.system.name }}</span>
              <span class="flex-shrink-0 rounded border border-current px-1 font-mono text-xs font-normal">{{ jumpsOf(report) }}</span>
            </span>
            <span class="block truncate text-xs text-slate-400" :title="summaryOf(report)">{{ summaryOf(report) }}</span>
          </span>
          <span class="max-w-20 truncate font-display text-xs font-semibold uppercase tracking-wider text-slate-500" :title="sourceLabelOf(report)">{{ sourceLabelOf(report) }}</span>
        </button>
      </li>
    </ul>
  </section>
</template>
