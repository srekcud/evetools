<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import { REPORT_BAND_CLASS } from '@/components/intel/intelStyles'
import { formatReportAge, reportAgeBand, reportAgeSeconds } from '@/intel/reportAge'
import { shipKey, type TrackedShip } from '@/intel/shipSightings'

const props = defineProps<{
  tracked: TrackedShip[]
  selectedShip: string | null
  nowMs: number
}>()

const emit = defineEmits<{
  select: [ship: string | null]
}>()

const { t } = useI18n()

function isSelected(entry: TrackedShip): boolean {
  return props.selectedShip !== null && shipKey(props.selectedShip) === shipKey(entry.ship)
}

function toggle(entry: TrackedShip): void {
  emit('select', isSelected(entry) ? null : entry.ship)
}

function ageLabel(atMs: number): string {
  return formatReportAge(reportAgeSeconds(atMs, props.nowMs)) ?? t('intel.unknown')
}

function bandClassOf(entry: TrackedShip): string {
  return REPORT_BAND_CLASS[reportAgeBand(reportAgeSeconds(entry.lastAt, props.nowMs), 'hostile')]
}

function gapLabel(gapSeconds: number): string {
  return t('intel.ships.gap', { gap: formatReportAge(gapSeconds) ?? t('intel.unknown') })
}
</script>

<template>
  <IntelCard :title="t('intel.ships.title')" :count="tracked.length" data-testid="intel-ship-tracker">
    <p v-if="tracked.length === 0" class="px-3.5 py-4 text-[13px] text-slate-400" data-testid="intel-ship-tracker-empty">{{ t('intel.ships.empty') }}</p>
    <ul v-else class="max-h-96 overflow-auto">
      <li v-for="entry in tracked" :key="shipKey(entry.ship)" class="border-b border-slate-800/50">
        <button
          type="button"
          :data-testid="`intel-ship-row-${shipKey(entry.ship)}`"
          :aria-pressed="isSelected(entry)"
          :aria-expanded="isSelected(entry)"
          :aria-controls="`intel-ship-legs-${shipKey(entry.ship)}`"
          class="grid w-full grid-cols-[1fr_auto] items-center gap-2 border-l-[3px] px-3 py-1.5 text-left hover:bg-white/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-cyan-400"
          :class="[bandClassOf(entry), isSelected(entry) ? 'bg-white/[0.06]' : '']"
          @click="toggle(entry)"
        >
          <span class="min-w-0">
            <span class="flex items-baseline gap-1.5 font-display text-[15px] font-bold text-slate-100">
              <span class="truncate">{{ entry.ship }}</span>
              <span class="shrink-0 font-mono text-xs font-medium" aria-hidden="true">&times;{{ entry.count }}</span>
              <span class="sr-only">{{ t('intel.ships.count', { count: entry.count }, entry.count) }}</span>
            </span>
            <span class="block truncate text-xs text-slate-400">{{ entry.lastSystem.name }}</span>
          </span>
          <span class="font-mono text-[12.5px]">{{ ageLabel(entry.lastAt) }}</span>
        </button>
        <ol v-if="isSelected(entry)" :id="`intel-ship-legs-${shipKey(entry.ship)}`" class="bg-slate-950/60 px-3 py-1.5 pl-6" :aria-label="t('intel.ships.legsLabel', { ship: entry.ship })" data-testid="intel-ship-legs">
          <li v-for="(leg, index) in entry.legs" :key="`${index}-${leg.system.id}-${leg.firstAt}`" :data-testid="`intel-ship-leg-${index + 1}`" class="py-0.5 text-[12.5px] text-slate-300">
            <p v-if="index > 0 && leg.gapSeconds !== null" class="pl-7 font-mono text-xs text-slate-400">{{ gapLabel(leg.gapSeconds) }}</p>
            <div class="grid grid-cols-[18px_1fr_auto] items-baseline gap-2">
              <span class="grid h-4 w-4 place-items-center rounded-full bg-amber-400 font-mono text-xs font-bold text-slate-950">{{ index + 1 }}</span>
              <span class="min-w-0 truncate">
                {{ leg.system.name }}
                <span v-if="leg.pilots.length > 0" class="text-slate-400" :title="leg.pilots.join(', ')">{{ leg.pilots.join(', ') }}</span>
              </span>
              <span class="font-mono text-xs text-slate-400">{{ t('intel.ships.ago', { age: ageLabel(leg.lastAt) }) }}</span>
            </div>
          </li>
        </ol>
      </li>
    </ul>
  </IntelCard>
</template>
