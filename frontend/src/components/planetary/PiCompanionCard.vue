<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCopyFeedback } from '@/composables/useCopyFeedback'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { usePiCompanionChecksStore } from '@/stores/planetaryCompanionChecks'
import { multibuyText } from '@/utils/multibuy'
import { pinDesignatorOf } from '@/utils/planetaryPinDesignator'
import type { LoadingCard } from '@/utils/planetaryCompanion'

const ICON_SIZE = 32
const WHOLE_NUMBER = 0
const ONE_DECIMAL = 1
const PERCENT_BASE = 100

const props = defineProps<{ card: LoadingCard; planetName: string | null }>()

const { t, locale } = useI18n()
const { formatNumber } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const { copied, failed, copy } = useCopyFeedback()
const checks = usePiCompanionChecksStore()

const planetLabel = computed(() => props.planetName ?? t('common.unknownName'))
const isChecked = computed(() => checks.isChecked(props.card.checkKey))
const isKnown = computed(() => props.card.status === 'known')
const gaugePercent = computed(() => {
  const { fillVolumeM3, capacityM3 } = props.card
  if (fillVolumeM3 === null || capacityM3 === null || capacityM3 <= 0) return 0
  return Math.min(PERCENT_BASE, (fillVolumeM3 / capacityM3) * PERCENT_BASE)
})

function typeLabel(typeId: number, typeName: string | null): string {
  return typeName ?? `#${typeId}`
}

function volumeText(volumeM3: number | null): string {
  return volumeM3 === null ? t('pi.supply.unknown') : `${formatNumber(volumeM3, WHOLE_NUMBER)} m³`
}

function autonomyText(autonomyDays: number | null): string {
  if (autonomyDays === null) return t('pi.supply.noConsumption')
  const value = autonomyDays.toLocaleString(locale.value, { minimumFractionDigits: ONE_DECIMAL, maximumFractionDigits: ONE_DECIMAL })
  return t('pi.supply.daysShort', { value })
}

function copyLoad(): Promise<void> {
  return copy(multibuyText(props.card.copyLines))
}
</script>

<template>
  <div
    class="mb-2 mt-1 border-l-2 bg-gradient-to-r to-white/[0.02] px-2 py-1.5 transition-opacity"
    :class="[
      !isKnown || card.limited ? 'border-amber-500 from-amber-500/10' : 'border-cyan-400 from-cyan-400/10',
      { 'opacity-40 grayscale': isChecked },
    ]"
    data-testid="pi-companion-card"
  >
    <div class="mb-1 flex items-center gap-1.5">
      <span class="min-w-0 truncate text-[12.5px] font-bold tracking-wide text-slate-100" :title="card.launchpadTypeName ?? t('common.unknownName')">{{ card.launchpadTypeName ?? t('common.unknownName') }}</span>
      <span class="whitespace-nowrap font-mono text-[11.5px] text-cyan-300" data-testid="pi-companion-card-designator">{{ pinDesignatorOf(card.pinId) }}</span>
      <span class="min-w-0 truncate text-[11.5px] text-slate-400" :title="planetLabel">{{ planetLabel }}</span>
      <span class="whitespace-nowrap text-[9.5px] uppercase tracking-[0.14em] text-slate-500">{{ t('pi.supply.bring') }}</span>
      <label class="ml-auto flex cursor-pointer items-center gap-1 whitespace-nowrap text-[10.5px] uppercase tracking-wider" :class="isChecked ? 'text-emerald-400' : 'text-slate-400'">
        <input
          type="checkbox"
          class="h-3.5 w-3.5 cursor-pointer accent-emerald-400"
          :checked="isChecked"
          data-testid="pi-companion-card-check"
          @click="checks.toggle(card.checkKey)"
        >
        {{ t('piCompanion.loadingTab.loaded') }}
      </label>
    </div>

    <p v-if="!isKnown" class="py-0.5 text-xs italic text-slate-500" data-testid="pi-companion-card-unknown">{{ t('pi.supply.unknown') }}</p>
    <div
      v-for="line in card.lines"
      :key="line.typeId"
      class="grid grid-cols-[22px_1fr_auto_auto] items-center gap-1.5 py-0.5 text-[12.5px]"
      data-testid="pi-companion-card-line"
    >
      <img :src="getTypeIconUrl(line.typeId, ICON_SIZE)" alt="" class="h-5 w-5 bg-black" @error="onImageError">
      <span class="min-w-0 truncate text-slate-200" :title="typeLabel(line.typeId, line.typeName)">{{ typeLabel(line.typeId, line.typeName) }}</span>
      <span class="min-w-[52px] text-right font-mono text-slate-100">{{ formatNumber(line.quantity, WHOLE_NUMBER) }}</span>
      <span class="min-w-[62px] text-right font-mono text-[11.5px] text-slate-400">{{ volumeText(line.volumeM3) }}</span>
    </div>

    <div class="mt-1">
      <div class="flex items-baseline justify-between">
        <span class="text-[9.5px] uppercase tracking-[0.14em] text-slate-500">{{ t('piCompanion.loadingTab.volume') }}</span>
        <span class="font-mono text-[11.5px] text-slate-200" data-testid="pi-companion-card-gauge">
          <template v-if="card.fillVolumeM3 !== null && card.capacityM3 !== null">{{ formatNumber(card.fillVolumeM3, WHOLE_NUMBER) }} / {{ formatNumber(card.capacityM3, WHOLE_NUMBER) }} m³</template>
          <template v-else>— / <span class="font-sans italic text-slate-500">{{ t('pi.supply.unknown') }}</span></template>
        </span>
      </div>
      <div
        class="relative mt-0.5 h-1 bg-slate-800"
        :class="{ 'bg-[repeating-linear-gradient(90deg,#1c2633_0_6px,transparent_6px_10px)]': !isKnown }"
      >
        <span
          v-if="isKnown"
          class="absolute inset-y-0 left-0 bg-cyan-400 shadow-[0_0_6px_rgb(34_211_238)]"
          :style="{ width: `${gaugePercent}%` }"
        />
      </div>
    </div>

    <div class="mt-1.5 flex items-center gap-2">
      <span class="min-w-0 text-[11.5px] text-slate-400">
        {{ t('pi.supply.autonomy') }}
        <span v-if="!isKnown" class="italic text-slate-500">{{ t('pi.supply.unknown') }}</span>
        <b v-else class="font-mono font-normal" :class="card.limited ? 'text-orange-400' : 'text-emerald-400'">{{ autonomyText(card.autonomyDays) }}</b>
      </span>
      <button
        v-if="card.copyLines.length > 0"
        type="button"
        class="ml-auto whitespace-nowrap border border-cyan-400/40 px-2 py-0.5 text-xs font-bold uppercase tracking-wide text-cyan-300 hover:bg-cyan-400/10"
        data-testid="pi-companion-copy"
        @click="copyLoad"
      >{{ copied ? t('pi.supply.copied') : t('pi.supply.transfer.copy') }}</button>
    </div>

    <p v-if="failed" class="mt-1 text-xs text-red-400">{{ t('pi.supply.copyFailed') }}</p>
    <p v-if="card.unnamedTypeIds.length > 0" class="mt-1 text-xs text-amber-400" data-testid="pi-companion-card-unnamed">
      {{ t('pi.supply.unnamed', { types: card.unnamedTypeIds.map(typeId => `#${typeId}`).join(', ') }) }}
    </p>
    <p v-if="!isKnown" class="mt-1 text-xs leading-tight text-amber-400">{{ t('pi.supply.excluded', { count: 1 }, 1) }}</p>

    <div v-if="card.pickups.length > 0" class="mt-1.5 border-t border-dashed border-slate-700 pt-1">
      <span class="text-[9.5px] uppercase tracking-[0.14em] text-violet-400">{{ t('pi.supply.pickup.amount') }}</span>
      <div
        v-for="pickup in card.pickups"
        :key="pickup.typeId"
        class="grid grid-cols-[22px_1fr_auto_auto] items-center gap-1.5 py-0.5 text-[12.5px]"
        data-testid="pi-companion-pickup"
      >
        <img :src="getTypeIconUrl(pickup.typeId, ICON_SIZE)" alt="" class="h-5 w-5 bg-black" @error="onImageError">
        <span class="min-w-0 truncate text-slate-200" :title="typeLabel(pickup.typeId, pickup.typeName)">{{ typeLabel(pickup.typeId, pickup.typeName) }}</span>
        <span v-if="pickup.quantity === null" class="min-w-[52px] text-right italic text-slate-500">{{ t('pi.supply.unknown') }}</span>
        <span v-else class="min-w-[52px] text-right font-mono text-violet-200">{{ formatNumber(pickup.quantity, WHOLE_NUMBER) }}</span>
        <span class="min-w-[62px] text-right font-mono text-[11.5px] text-slate-400">{{ pickup.volumeM3 === null ? '' : volumeText(pickup.volumeM3) }}</span>
      </div>
    </div>
  </div>
</template>
