<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { REPORT_BAND_CLASS } from '@/components/intel/intelStyles'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import { formatReportAge, reportAgeBand, reportAgeSeconds } from '@/intel/reportAge'
import type { ReportDanger } from '@/intel/reportDanger'

const props = withDefaults(defineProps<{
  reports: ChannelReport[]
  jumpsBySolarSystemId: ReadonlyMap<number, number>
  bridgeCountsBySolarSystemId?: ReadonlyMap<number, number>
  focusedSolarSystemId: number | null
  nowMs: number
  dangerOf?: (report: ChannelReport) => ReportDanger | null
  retryAfterSeconds?: number | null
}>(), { bridgeCountsBySolarSystemId: () => new Map(), dangerOf: () => null, retryAfterSeconds: null })

const emit = defineEmits<{ focus: [solarSystemId: number]; 'select-pilot': [characterId: number, report: ChannelReport] }>()

const { t } = useI18n()

const entries = computed(() => props.reports.map(report => ({ report, danger: props.dangerOf(report) })))

function openPilot(report: ChannelReport, danger: ReportDanger | null): void {
  if (danger !== null && danger.characterId !== null) emit('select-pilot', danger.characterId, report)
}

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

function bridgesOf(report: ChannelReport): string | null {
  const count = props.bridgeCountsBySolarSystemId.get(report.system.id)
  return count === undefined ? null : t('intelCompanion.reports.bridges', { count }, count)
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
      <li v-for="{ report, danger } in entries" :key="keyOf(report)" class="flex items-stretch border-l-2 bg-white/[0.02]" :class="[bandClassOf(report), report.system.id === focusedSolarSystemId ? 'bg-white/[0.08]' : '']" data-testid="intel-companion-report">
        <button
          type="button"
          class="grid min-w-0 flex-1 grid-cols-[38px_1fr] items-center gap-2 px-1.5 py-1 text-left hover:bg-white/[0.06]"
          :aria-pressed="report.system.id === focusedSolarSystemId"
          :aria-label="t('intelCompanion.reports.focus', { system: report.system.name })"
          @click="emit('focus', report.system.id)"
        >
          <span class="font-mono text-[11.5px]">{{ ageOf(report) }}</span>
          <span class="min-w-0">
            <span class="flex items-center gap-1 text-[13px] font-semibold text-slate-100">
              <span class="truncate">{{ report.system.name }}</span>
              <span class="flex-shrink-0 rounded border border-current px-1 font-mono text-xs font-normal" data-testid="intel-companion-report-jumps">{{ jumpsOf(report) }}<template v-if="bridgesOf(report) !== null"> · {{ bridgesOf(report) }}</template></span>
            </span>
            <span class="block truncate text-xs text-slate-400" :title="summaryOf(report)">{{ summaryOf(report) }}</span>
          </span>
        </button>
        <span class="flex flex-shrink-0 flex-col items-end justify-center gap-0.5 px-1.5 py-1">
          <template v-if="danger !== null">
            <button
              v-if="danger.characterId !== null"
              type="button"
              class="hover:bg-white/[0.06]"
              :aria-label="t('intelCompanion.reports.openPilot', { system: report.system.name })"
              data-testid="intel-companion-report-danger"
              @click="openPilot(report, danger)"
            >
              <IntelDangerScore :danger="danger.danger" :retry-after-seconds="retryAfterSeconds" level />
            </button>
            <span v-else data-testid="intel-companion-report-danger">
              <IntelDangerScore :danger="danger.danger" :retry-after-seconds="retryAfterSeconds" level />
            </span>
          </template>
          <span class="max-w-20 truncate font-display text-xs font-semibold uppercase tracking-wider text-slate-500" :title="sourceLabelOf(report)">{{ sourceLabelOf(report) }}</span>
        </span>
      </li>
    </ul>
  </section>
</template>
