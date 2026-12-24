<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import { BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS, LABEL_CLASS } from '@/components/intel/intelStyles'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { useOpenWindow } from '@/composables/useOpenWindow'
import type { PilotRow } from '@/intel/pilotRows'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'

const PORTRAIT_SIZE = 128
const SECONDS_PER_HOUR = 3600

const props = defineProps<{
  row: PilotRow | null
  nowMs: number
}>()

const { t } = useI18n()
const { getCharacterPortraitUrl, onImageError } = useEveImages()
const { formatDateTime } = useFormatters()
const { openInfo } = useOpenWindow()

function openPilot(): void {
  if (props.row !== null && props.row.characterId !== null) void openInfo(props.row.characterId)
}

function seenAt(at: number): string {
  const ageSeconds = reportAgeSeconds(at, props.nowMs)
  const age = formatReportAge(ageSeconds)
  if (age === null) return t('intel.unknown')
  return ageSeconds < SECONDS_PER_HOUR ? t('intel.pilots.ago', { age }) : formatDateTime(new Date(at).toISOString())
}
</script>

<template>
  <IntelCard :title="t('intel.pilots.card.title')">
    <template v-if="row !== null && row.characterId !== null" #actions>
      <button type="button" :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS]" @click="openPilot">{{ t('intel.openInGame') }}</button>
    </template>
    <p v-if="row === null" class="px-3.5 py-6 text-[13px] text-slate-400">{{ t('intel.pilots.card.pick') }}</p>
    <div v-else class="flex flex-col gap-3 p-3.5">
      <div class="grid grid-cols-[72px_1fr] items-center gap-3">
        <img :src="getCharacterPortraitUrl(row.characterId, PORTRAIT_SIZE)" alt="" class="h-[72px] w-[72px] rounded" @error="onImageError" />
        <div class="min-w-0">
          <p class="truncate font-display text-[19px] font-bold text-slate-100" :title="row.name">{{ row.name }}</p>
          <p v-if="row.unresolved" class="text-[12.5px] text-amber-300">{{ t('intel.pilots.unresolved') }}</p>
          <template v-else>
            <p class="truncate text-[12.5px] text-slate-400" :title="row.corporationName ?? undefined">{{ row.corporationName }}</p>
            <p class="truncate text-[12.5px] text-slate-400" :title="row.allianceName ?? undefined">{{ row.allianceName === null ? t('intel.pilots.noAlliance') : row.allianceName }}</p>
          </template>
        </div>
      </div>
      <div>
        <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.pilots.card.seenByIntel') }}</p>
        <ul class="flex flex-col gap-1 text-[12.5px] text-slate-300">
          <li v-for="report in row.history" :key="`${report.at}-${report.channel}-${report.system.id}`" class="flex justify-between gap-3">
            <span class="min-w-0 truncate">{{ report.system.name }}<template v-if="report.ships.length > 0"> · {{ report.ships.join(', ') }}</template></span>
            <span class="shrink-0 font-mono text-slate-400">{{ seenAt(report.at) }}</span>
          </li>
        </ul>
      </div>
    </div>
  </IntelCard>
</template>
