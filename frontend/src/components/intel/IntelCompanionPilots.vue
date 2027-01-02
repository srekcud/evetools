<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelDangerScore from '@/components/intel/IntelDangerScore.vue'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { rowsByDanger, type PilotSummary } from '@/intel/pilotDanger'
import type { PilotRow } from '@/intel/pilotRows'

const MAX_PILOTS = 5
const PORTRAIT_SIZE = 64

const props = withDefaults(defineProps<{
  rows: PilotRow[]
  dangers: ReadonlyMap<number, PilotSummary>
  retryAfterSeconds?: number | null
  selectedId?: number | null
}>(), { retryAfterSeconds: null, selectedId: null })

const emit = defineEmits<{ select: [characterId: number] }>()

const { t } = useI18n()
const { getCharacterPortraitUrl, onImageError } = useEveImages()
const { formatNumber } = useFormatters()

const shown = computed(() => rowsByDanger(props.rows, props.dangers).slice(0, MAX_PILOTS))

function summaryOf(row: PilotRow): PilotSummary | null {
  return row.characterId === null ? null : (props.dangers.get(row.characterId) ?? null)
}

function detailsOf(row: PilotRow): string {
  const summary = summaryOf(row)
  const record = summary !== null && summary.state === 'ready' && summary.shipsDestroyed !== null && summary.shipsLost !== null
    ? t('intelCompanion.pilots.killsAndLosses', { destroyed: formatNumber(summary.shipsDestroyed, 0), lost: formatNumber(summary.shipsLost, 0) })
    : ''
  const unassignedShips = row.unassignedShips.length > 0 ? t('intel.pilots.shipsUnassigned', { ships: row.unassignedShips.join(', ') }) : ''
  return [row.lastSeenSystem.name, row.ships.join(', '), unassignedShips, record].filter(part => part !== '').join(' · ')
}
</script>

<template>
  <section v-if="shown.length > 0" class="mt-2.5 flex-shrink-0" :aria-label="t('intelCompanion.pilots.title')" data-testid="intel-companion-pilots">
    <h3 class="mx-3 mb-1 flex items-center gap-1.5 font-display text-xs font-bold uppercase tracking-[0.14em] text-cyan-400">
      {{ t('intelCompanion.pilots.title') }}
      <span class="font-mono font-normal tracking-normal text-slate-400">{{ rows.length }}</span>
    </h3>
    <ul class="flex flex-col gap-0.5 px-3">
      <li v-for="row in shown" :key="row.name" data-testid="intel-companion-pilot">
        <button
          v-if="row.characterId !== null"
          type="button"
          class="grid w-full grid-cols-[28px_1fr_auto] items-center gap-2 bg-white/[0.02] px-1.5 py-1 text-left hover:bg-white/[0.06]"
          :class="row.characterId === selectedId ? 'bg-white/[0.08]' : ''"
          :aria-pressed="row.characterId === selectedId"
          :aria-label="t('intelCompanion.pilots.select', { name: row.name })"
          @click="emit('select', row.characterId)"
        >
          <img :src="getCharacterPortraitUrl(row.characterId, PORTRAIT_SIZE)" alt="" class="h-7 w-7 rounded-sm" @error="onImageError" />
          <span class="min-w-0">
            <span class="flex items-baseline gap-1 text-[13px] font-semibold text-slate-100">
              <span class="truncate">{{ row.name }}</span>
              <span v-if="row.corporationName !== null" class="max-w-24 truncate text-xs font-normal text-slate-500" :title="row.corporationName">[{{ row.corporationName }}]</span>
            </span>
            <span class="block truncate text-xs text-slate-400" :title="detailsOf(row)">{{ detailsOf(row) }}</span>
          </span>
          <IntelDangerScore :danger="summaryOf(row)" :retry-after-seconds="retryAfterSeconds" level />
        </button>
        <div v-else class="grid w-full grid-cols-[28px_1fr_auto] items-center gap-2 bg-white/[0.02] px-1.5 py-1">
          <img :src="getCharacterPortraitUrl(null, PORTRAIT_SIZE)" alt="" class="h-7 w-7 rounded-sm" />
          <span class="min-w-0">
            <span class="block truncate text-[13px] font-semibold text-slate-100">{{ row.name }}</span>
            <span class="block truncate text-xs text-amber-300">{{ t('intel.pilots.unresolved') }}</span>
          </span>
          <IntelDangerScore :danger="null" />
        </div>
      </li>
    </ul>
  </section>
</template>
