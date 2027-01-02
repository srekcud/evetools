<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BUTTON_ACCENT_CLASS, BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import { useOpenWindow } from '@/composables/useOpenWindow'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'
import type { ShipPresence } from '@/intel/shipSightings'
import type { IntelMapSystem } from '@/types/intel'

const props = withDefaults(defineProps<{
  system: IntelMapSystem
  reports: ChannelReport[]
  nowMs: number
  avoided: boolean
  fleet?: ShipPresence[]
}>(), { fleet: () => [] })

const emit = defineEmits<{
  close: []
  toggleAvoid: [solarSystemId: number]
}>()

const { t } = useI18n()
const { openInfo } = useOpenWindow()

const latest = computed(() => (props.reports.length === 0 ? null : props.reports[0]))
const age = computed(() => (latest.value === null ? null : formatReportAge(reportAgeSeconds(latest.value.at, props.nowMs))))

function fleetAgeOf(presence: ShipPresence): string {
  return formatReportAge(reportAgeSeconds(presence.at, props.nowMs)) ?? t('intel.unknown')
}
</script>

<template>
  <div class="rounded-lg border border-slate-800 bg-slate-900/80 p-3 text-[12.5px]">
    <div class="flex items-baseline gap-2">
      <p class="truncate font-display text-[15px] font-bold text-white">{{ system.solarSystemName }}</p>
      <span class="font-mono text-slate-400">{{ system.security.toFixed(1) }}</span>
      <button type="button" class="ml-auto text-slate-400 hover:text-slate-200" :aria-label="t('intel.map.detail.close')" @click="emit('close')">&times;</button>
    </div>
    <p class="mt-0.5 truncate text-slate-400">{{ system.regionName }} · {{ t('intel.map.detail.jumps', { count: system.jumps }, system.jumps) }}</p>
    <div v-if="latest !== null" class="mt-2 space-y-1 text-slate-300">
      <p class="font-mono text-slate-400">
        {{ latest.status === 'clear' ? t('intel.report.clear') : t('intel.report.hostile') }} ·
        <span v-if="age !== null">{{ age }}</span><span v-else>{{ t('intel.unknown') }}</span> · {{ latest.channel }}
      </p>
      <p v-if="latest.pilots.length > 0" class="truncate">{{ latest.pilots.join(', ') }}</p>
      <p v-if="latest.ships.length > 0" class="truncate font-mono text-slate-400">{{ latest.ships.join(', ') }}</p>
      <p v-if="latest.pilots.length === 0 && latest.status === 'hostile'" class="text-slate-400">
        {{ latest.hostileCount === null ? t('intel.report.unnamedUnknownCount') : t('intel.report.unnamed', { count: latest.hostileCount }, latest.hostileCount) }}
      </p>
    </div>
    <p v-else class="mt-2 text-slate-400">{{ t('intel.map.detail.noReport') }}</p>
    <div v-if="fleet.length > 0" class="mt-2 border-t border-slate-800 pt-2" data-testid="intel-system-fleet">
      <p class="font-display text-xs font-semibold uppercase tracking-[0.12em] text-slate-400">{{ t('intel.ships.fleet') }}</p>
      <ul class="mt-1 space-y-0.5">
        <li v-for="presence in fleet" :key="presence.ship" class="flex items-baseline gap-2 text-slate-300">
          <span class="w-5 shrink-0 text-right font-mono text-slate-400" aria-hidden="true">{{ presence.count }}</span>
          <span class="sr-only">{{ t('intel.ships.count', { count: presence.count }, presence.count) }}</span>
          <span class="min-w-0 flex-1 truncate">{{ presence.ship }}</span>
          <span class="font-mono text-xs text-slate-400">{{ fleetAgeOf(presence) }}</span>
        </li>
      </ul>
    </div>
    <div class="mt-2.5 flex gap-1.5">
      <button type="button" :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS]" @click="openInfo(system.solarSystemId)">{{ t('intel.openInGame') }}</button>
      <button type="button" :aria-pressed="avoided" :class="[BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS]" @click="emit('toggleAvoid', system.solarSystemId)">
        {{ avoided ? t('intel.map.detail.stopAvoiding') : t('intel.map.detail.avoid') }}
      </button>
    </div>
  </div>
</template>
