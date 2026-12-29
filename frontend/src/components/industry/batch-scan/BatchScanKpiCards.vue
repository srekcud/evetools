<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { useTypeNames } from '@/composables/useTypeNames'
import type { BestIskDayItem, BestMarginItem } from '@/composables/useBatchScanKpis'

defineProps<{
  scannedCount: number
  profitableCount: number
  profitablePercent: number
  bestMargin: BestMarginItem | null
  bestIskDay: BestIskDayItem | null
}>()

const { t } = useI18n()
const { formatIsk, formatNumber, formatMargin } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const { typeNameLabel } = useTypeNames()
</script>

<template>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <!-- Items Scanned -->
    <div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
      <div class="flex items-center gap-2 mb-2">
        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
        </svg>
        <p class="text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.scanner.batch.itemsScanned') }}</p>
      </div>
      <p class="text-2xl font-mono text-slate-100 font-bold">{{ formatNumber(scannedCount, 0) }}</p>
      <p class="text-table-cell text-slate-500 font-mono mt-1">{{ t('industry.scanner.batch.allManufacturable') }}</p>
    </div>

    <!-- Profitable -->
    <div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
      <div class="flex items-center gap-2 mb-2">
        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <p class="text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.scanner.batch.profitable') }}</p>
      </div>
      <div class="flex items-baseline gap-2">
        <p class="text-2xl font-mono text-emerald-400 font-bold">{{ formatNumber(profitableCount, 0) }}</p>
        <span class="text-sm font-mono text-emerald-400/60">({{ profitablePercent }}%)</span>
      </div>
      <p class="text-table-cell text-slate-500 font-mono mt-1">{{ t('industry.scanner.batch.profitableDesc') }}</p>
    </div>

    <!-- Best Margin -->
    <div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
      <div class="flex items-center gap-2 mb-2">
        <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
        </svg>
        <p class="text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.scanner.batch.bestMargin') }}</p>
      </div>
      <p class="text-2xl font-mono text-amber-400 font-bold">
        {{ bestMargin ? formatMargin(bestMargin.marginPercent) : '---' }}
      </p>
      <div v-if="bestMargin" class="flex items-center gap-1.5 mt-1">
        <img
          loading="lazy"
          decoding="async"
          width="16"
          height="16"
          :src="getTypeIconUrl(bestMargin.item.typeId, 32)"
          :alt="typeNameLabel(bestMargin.item.typeName, bestMargin.item.typeId)"
          class="w-4 h-4 rounded-sm"
          @error="onImageError"
        />
        <p class="text-body text-slate-400">{{ typeNameLabel(bestMargin.item.typeName, bestMargin.item.typeId) }}</p>
      </div>
    </div>

    <!-- Best ISK/day -->
    <div class="bg-slate-900/50 border border-cyan-500/20 rounded-xl p-4">
      <div class="flex items-center gap-2 mb-2">
        <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <p class="text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.scanner.batch.bestIskDay') }}</p>
      </div>
      <p class="text-2xl font-mono text-cyan-400 font-bold">
        {{ bestIskDay ? formatIsk(bestIskDay.iskPerDay) : '---' }}
      </p>
      <div v-if="bestIskDay" class="flex items-center gap-1.5 mt-1">
        <img
          loading="lazy"
          decoding="async"
          width="16"
          height="16"
          :src="getTypeIconUrl(bestIskDay.item.typeId, 32)"
          :alt="typeNameLabel(bestIskDay.item.typeName, bestIskDay.item.typeId)"
          class="w-4 h-4 rounded-sm"
          @error="onImageError"
        />
        <p class="text-body text-slate-400">{{ typeNameLabel(bestIskDay.item.typeName, bestIskDay.item.typeId) }}</p>
      </div>
    </div>
  </div>
</template>
