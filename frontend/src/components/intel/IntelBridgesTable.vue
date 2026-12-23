<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import { BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS, TABLE_CELL_CLASS, TABLE_HEAD_CLASS } from '@/components/intel/intelStyles'
import { useFormatters } from '@/composables/useFormatters'
import { bridgeIntelOf, type BridgeIntel } from '@/intel/bridgeIntel'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { IntelBridge } from '@/types/intel'

const props = defineProps<{
  bridges: IntelBridge[]
  latestReportBySystem: ReadonlyMap<number, ChannelReport>
  originName: string | null
  nowMs: number
}>()

const emit = defineEmits<{
  route: [bridge: IntelBridge]
}>()

const { t } = useI18n()
const { formatTimeSince } = useFormatters()

const rows = computed(() => props.bridges.map(bridge => ({ bridge, intel: bridgeIntelOf(bridge, props.latestReportBySystem, props.nowMs) })))

function hostileText(intel: Extract<BridgeIntel, { kind: 'hostile' }>): string {
  return intel.hostileCount === null
    ? t('intel.bridges.intelHostileUnknownCount', { system: intel.solarSystemName, minutes: intel.minutes })
    : t('intel.bridges.intelHostile', { system: intel.solarSystemName, count: intel.hostileCount, minutes: intel.minutes }, intel.hostileCount)
}

function regionOf(bridge: IntelBridge): string {
  const source = bridge.source.regionName === null ? t('intel.unknown') : bridge.source.regionName
  const destination = bridge.destination.regionName === null ? t('intel.unknown') : bridge.destination.regionName
  return source === destination ? source : `${source} → ${destination}`
}
</script>

<template>
  <IntelCard :title="t('intel.bridges.title')" :count="bridges.length">
    <p v-if="bridges.length === 0" class="px-3.5 py-6 text-[13px] text-slate-400">{{ t('intel.bridges.empty') }}</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full border-collapse">
        <thead>
          <tr>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.bridges.columns.bridge') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.bridges.columns.region') }}</th>
            <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ originName === null ? t('intel.bridges.columns.distance') : t('intel.bridges.columns.distanceFrom', { name: originName }) }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.bridges.columns.intel') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.bridges.columns.lastSeen') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.bridges.columns.state') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS"><span class="sr-only">{{ t('intel.bridges.columns.actions') }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="{ bridge, intel } in rows" :key="bridge.structureId" :class="bridge.stale ? 'opacity-55' : ''">
            <td :class="TABLE_CELL_CLASS">
              <span class="whitespace-nowrap font-display text-[15px] font-bold text-slate-100" :title="bridge.name">
                {{ bridge.source.solarSystemName }}<span class="mx-1.5 text-violet-400" aria-hidden="true">⇄</span><span class="sr-only"> - </span>{{ bridge.destination.solarSystemName }}
              </span>
            </td>
            <td :class="[TABLE_CELL_CLASS, 'max-w-48 truncate text-slate-400']" :title="regionOf(bridge)">{{ regionOf(bridge) }}</td>
            <td :class="[TABLE_CELL_CLASS, 'text-right font-mono']">{{ bridge.jumpsFromOrigin === null ? t('intel.unknown') : bridge.jumpsFromOrigin }}</td>
            <td :class="TABLE_CELL_CLASS">
              <span v-if="bridge.stale" class="text-slate-500">—</span>
              <template v-else>
                <span v-if="intel.kind === 'hostile'" class="rounded bg-red-400/10 px-1.5 py-px font-display text-[11px] font-semibold uppercase tracking-wide text-red-400">{{ hostileText(intel) }}</span>
                <span v-else-if="intel.kind === 'calm'" class="text-slate-400">{{ t('intel.bridges.intelCalm') }}</span>
                <span v-else class="text-slate-400">{{ t('intel.bridges.intelNone') }}</span>
              </template>
            </td>
            <td :class="[TABLE_CELL_CLASS, 'font-mono text-slate-400']">{{ bridge.lastSeenAt === null ? t('intel.unknown') : formatTimeSince(bridge.lastSeenAt) }}</td>
            <td :class="TABLE_CELL_CLASS">
              <span class="rounded px-1.5 py-px font-display text-[11px] font-semibold uppercase tracking-wide" :class="bridge.stale ? 'bg-slate-500/15 text-slate-500' : 'bg-emerald-400/10 text-emerald-400'">
                {{ bridge.stale ? t('intel.bridges.stale') : t('intel.bridges.active') }}
              </span>
            </td>
            <td :class="TABLE_CELL_CLASS">
              <button v-if="!bridge.stale" type="button" :class="[BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS]" @click="emit('route', bridge)">{{ t('intel.bridges.route') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </IntelCard>
</template>
