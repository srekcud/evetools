<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import IntelStandingPill from '@/components/intel/IntelStandingPill.vue'
import { TABLE_CELL_CLASS, TABLE_HEAD_CLASS } from '@/components/intel/intelStyles'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { rowsByDanger, type PilotSummary } from '@/intel/pilotDanger'
import { formatReportAge } from '@/intel/reportAge'
import type { PilotRow } from '@/intel/pilotRows'

const PORTRAIT_SIZE = 64

const props = withDefaults(defineProps<{
  rows: PilotRow[]
  dangers: ReadonlyMap<number, PilotSummary>
  retryAfterSeconds?: number | null
  selectedName: string | null
  unnamedCount: number
}>(), { retryAfterSeconds: null })

const emit = defineEmits<{
  select: [name: string]
}>()

const { t } = useI18n()
const { getCharacterPortraitUrl, onImageError } = useEveImages()
const { formatNumber } = useFormatters()

const orderedRows = computed(() => rowsByDanger(props.rows, props.dangers))

function summaryOf(row: PilotRow): PilotSummary | null {
  return row.characterId === null ? null : (props.dangers.get(row.characterId) ?? null)
}

function killsAndLossesOf(row: PilotRow): string {
  const summary = summaryOf(row)
  if (summary === null) return t('intel.unknown')
  if (summary.state === 'pending') return t('intel.danger.pending')
  if (summary.state !== 'ready' || summary.shipsDestroyed === null || summary.shipsLost === null) return t('intel.unknown')
  return `${formatNumber(summary.shipsDestroyed, 0)} / ${formatNumber(summary.shipsLost, 0)}`
}

function unassignedShipsOf(row: PilotRow): string {
  return t('intel.pilots.shipsUnassigned', { ships: row.unassignedShips.join(', ') })
}

function affiliationOf(row: PilotRow): string {
  if (row.unresolved || row.corporationName === null) return t('intel.pilots.unresolved')
  return row.allianceName === null ? `${row.corporationName} · ${t('intel.pilots.noAlliance')}` : `${row.corporationName} · ${row.allianceName}`
}
</script>

<template>
  <IntelCard :title="t('intel.pilots.title')" :count="rows.length">
    <p v-if="rows.length === 0" class="px-3.5 py-6 text-[13px] text-slate-400">{{ t('intel.pilots.empty') }}</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full border-collapse">
        <thead>
          <tr>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.columns.pilot') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.columns.standing') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.columns.lastSeen') }}</th>
            <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ t('intel.pilots.columns.jumps') }}</th>
            <th scope="col" :class="TABLE_HEAD_CLASS">{{ t('intel.pilots.columns.ships') }}</th>
            <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ t('intel.pilots.columns.killsAndLosses') }}</th>
            <th scope="col" :class="[TABLE_HEAD_CLASS, 'text-right']">{{ t('intel.pilots.columns.danger') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in orderedRows" :key="row.name" :class="row.name === selectedName ? 'bg-cyan-400/5' : ''">
            <td :class="TABLE_CELL_CLASS">
              <button type="button" class="flex w-full min-w-0 items-center gap-2.5 text-left" :aria-pressed="row.name === selectedName" @click="emit('select', row.name)">
                <img loading="lazy" decoding="async" width="32" height="32" :src="getCharacterPortraitUrl(row.characterId, PORTRAIT_SIZE)" alt="" class="h-8 w-8 shrink-0 rounded" @error="onImageError" />
                <span class="min-w-0">
                  <span class="block max-w-52 truncate font-display text-[15px] font-bold text-slate-100" :title="row.name">{{ row.name }}</span>
                  <span class="block max-w-52 truncate text-xs" :class="row.unresolved ? 'text-amber-300' : 'text-slate-400'" :title="affiliationOf(row)">{{ affiliationOf(row) }}</span>
                </span>
              </button>
            </td>
            <td :class="TABLE_CELL_CLASS"><IntelStandingPill :standing="summaryOf(row)?.standing ?? null" /></td>
            <td :class="TABLE_CELL_CLASS">
              <span class="block max-w-40 truncate">{{ row.lastSeenSystem.name }}</span>
              <span class="font-mono text-xs text-slate-400">{{ formatReportAge(row.lastSeenAgeSeconds) ?? t('intel.unknown') }}</span>
            </td>
            <td :class="[TABLE_CELL_CLASS, 'text-right font-mono']">{{ row.jumps === null ? t('intel.unknown') : row.jumps }}</td>
            <td :class="TABLE_CELL_CLASS">
              <span v-if="row.ships.length > 0" class="block max-w-52 truncate" :title="row.ships.join(', ')">{{ row.ships.join(', ') }}</span>
              <span v-if="row.unassignedShips.length > 0" class="block max-w-52 truncate text-xs text-slate-400" :title="unassignedShipsOf(row)">{{ unassignedShipsOf(row) }}</span>
              <span v-else-if="row.ships.length === 0" class="text-slate-400">{{ t('intel.pilots.shipsUnspecified') }}</span>
            </td>
            <td :class="[TABLE_CELL_CLASS, 'text-right font-mono text-slate-300']">{{ killsAndLossesOf(row) }}</td>
            <td :class="[TABLE_CELL_CLASS, 'text-right']"><IntelDangerScore :danger="summaryOf(row)" :retry-after-seconds="retryAfterSeconds" meter /></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="unnamedCount > 0" class="px-3 py-2.5 text-xs text-slate-500">{{ t('intel.pilots.unnamedNote', { count: unnamedCount }, unnamedCount) }}</p>
  </IntelCard>
</template>
