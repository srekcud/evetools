<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { useTypeNames } from '@/composables/useTypeNames'
import type { BatchScanContractSales, BatchScanItem } from '@/stores/industry/types'
import { CONTRACTS_VENUE, DAYS_PER_MONTH, PERCENT } from '@/utils/batchScanOptions'
import PriceSourceBadge from '../PriceSourceBadge.vue'
import BatchScanBpcBadge from './BatchScanBpcBadge.vue'

defineProps<{
  item: BatchScanItem
  rank: number
  isTopRow: boolean
  selected: boolean
  favorite: boolean
  sellVenue: string
}>()

const emit = defineEmits<{
  open: []
  toggleSelection: []
  toggleFavorite: []
}>()

const { t } = useI18n()
const { formatIsk, formatNumber, formatMargin } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const { typeNameLabel } = useTypeNames()

function skillsWarningTitle(item: BatchScanItem): string {
  return [
    item.missingSkillCount > 0 ? t('industry.scanner.batch.missingSkills', { count: item.missingSkillCount }) : null,
    item.unknownSkillCount > 0 ? t('industry.scanner.batch.unknownSkills', { count: item.unknownSkillCount }) : null,
  ].filter(title => title !== null).join(' · ')
}

function contractSellThroughLabel(sales: BatchScanContractSales): string {
  const rate = sales.sellThroughRate === null ? t('industry.inventionUnknown.label') : `${formatNumber(sales.sellThroughRate * PERCENT, 0)} %`
  return t('industry.scanner.batch.contractSellThrough', { rate })
}

function contractConfidenceLabel(sales: BatchScanContractSales): string {
  return sales.confidence === 'low' ? t('industry.scanner.batch.contractConfidenceLow') : t('industry.scanner.batch.contractConfidenceMedium')
}

function contractMedianDaysLabel(sales: BatchScanContractSales): string {
  const days = sales.medianDaysToSell === null ? t('industry.inventionUnknown.label') : formatNumber(sales.medianDaysToSell, 1)
  return t('industry.scanner.batch.contractMedianDays', { days })
}

// The scan does not return material names: the unpriced materials are identified by typeId
function unknownCostTooltip(item: BatchScanItem): string {
  const reason = t(`industry.inventionUnknown.${item.unknownReason}`)
  if (item.missingPriceTypeIds.length === 0) return reason
  const types = item.missingPriceTypeIds.map(typeId => `Type #${typeId}`).join(', ')
  return `${reason}\n${t('industry.inventionUnknown.missingPriceTypes', { types })}`
}

function categoryBadgeClasses(label: string): string {
  switch (label) {
    case 'T2': return 'bg-blue-500/15 text-blue-400'
    case 'Capital': return 'bg-amber-500/15 text-amber-400'
    default: return 'bg-slate-700/50 text-slate-400'
  }
}

function activityBadgeClasses(activity: string): string {
  if (activity.toLowerCase().includes('reaction')) return 'bg-purple-500/10 text-purple-400'
  return 'bg-cyan-500/10 text-cyan-400'
}
</script>

<template>
  <tr
    @click="emit('open')"
    :class="[
      'cursor-pointer transition-colors',
      isTopRow
        ? 'hover:bg-emerald-500/5 bg-emerald-500/[0.03]'
        : item.marginPercent != null && item.marginPercent < 0
          ? 'hover:bg-slate-800/50 opacity-70'
          : 'hover:bg-slate-800/50',
    ]"
    :style="isTopRow ? 'box-shadow: inset 0 0 20px rgba(16, 185, 129, 0.05)' : ''"
  >
    <td class="py-3 px-2 text-center" @click.stop>
      <input
        type="checkbox"
        class="accent-cyan-500 cursor-pointer"
        :checked="selected"
        :aria-label="t('industry.scanner.batch.selectRow', { name: typeNameLabel(item.typeName, item.typeId) })"
        :data-testid="`scan-select-row-${item.typeId}`"
        @click.stop="emit('toggleSelection')"
      />
    </td>
    <td class="py-3 px-2 text-center font-mono text-table-cell whitespace-nowrap text-slate-500">{{ rank }}</td>
    <td class="py-3 px-3">
      <img
        loading="lazy"
        decoding="async"
        width="28"
        height="28"
        :src="getTypeIconUrl(item.typeId, 32)"
        :alt="typeNameLabel(item.typeName, item.typeId)"
        class="w-7 h-7 rounded-sm"
        @error="onImageError"
      />
    </td>
    <td class="py-3 px-3 min-w-[16rem]">
      <div class="flex items-center gap-2">
        <!-- Favorite star -->
        <button
          @click.stop="emit('toggleFavorite')"
          class="shrink-0 transition-colors"
          :class="favorite ? 'text-amber-400 hover:text-amber-300' : 'text-slate-500 hover:text-amber-400'"
          :title="favorite ? t('industry.scanner.batch.removeFavorite') : t('industry.scanner.batch.addFavorite')"
          :aria-label="favorite ? t('industry.scanner.batch.removeFavorite') : t('industry.scanner.batch.addFavorite')"
        >
          <svg aria-hidden="true" class="w-4 h-4" :fill="favorite ? 'currentColor' : 'none'" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
          </svg>
        </button>
        <div class="min-w-0 flex-1">
          <button
            type="button"
            :title="typeNameLabel(item.typeName, item.typeId)"
            :class="[
              'block max-w-full text-left font-semibold truncate',
              isTopRow ? 'text-slate-100' : item.marginPercent != null && item.marginPercent < 0 ? 'text-slate-300' : 'text-slate-200',
            ]"
            @click.stop="emit('open')"
          >{{ typeNameLabel(item.typeName, item.typeId) }}</button>
          <div class="text-xs text-slate-500">{{ item.groupName }}</div>
        </div>
        <!-- Skills warning -->
        <span
          v-if="!item.hasAllSkills"
          data-testid="batch-skills-warning"
          :class="[
            'inline-flex shrink-0 items-center gap-0.5 text-xs font-semibold px-1.5 py-0.5 rounded',
            item.missingSkillCount > 0 ? 'bg-red-500/10 text-red-400' : 'bg-amber-500/10 text-amber-400',
          ]"
          :title="skillsWarningTitle(item)"
        >
          <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 7l9-5-9-5-9 5 9 5z" />
          </svg>
          {{ item.missingSkillCount > 0 ? item.missingSkillCount : t('industry.inventionUnknown.label') }}
        </span>
        <!-- Faction BPC badge -->
        <BatchScanBpcBadge v-if="item.isFactionBlueprint" :item="item" />
      </div>
    </td>
    <td class="py-3 px-2 text-center whitespace-nowrap">
      <span :class="['text-xs font-semibold uppercase tracking-wider px-2 py-0.5 rounded', categoryBadgeClasses(item.categoryLabel)]">
        {{ item.categoryLabel }}
      </span>
    </td>
    <td class="py-3 px-3 text-right">
      <span
        v-if="item.marginPercent == null"
        class="font-mono text-amber-400 cursor-help"
        :title="unknownCostTooltip(item)"
      >{{ t('industry.inventionUnknown.label') }}</span>
      <span v-else :class="[
        'font-mono',
        item.marginPercent >= 10 ? 'text-emerald-400 font-bold' : item.marginPercent > 0 ? 'text-amber-400' : 'text-red-400',
      ]">
        {{ formatMargin(item.marginPercent) }}
      </span>
    </td>
    <td v-if="item.profitPerUnit == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap" :class="item.profitPerUnit < 0 ? 'text-red-400/70' : 'text-slate-200'">
      {{ formatIsk(item.profitPerUnit) }}
    </td>
    <td v-if="item.dailyVolume == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="t('industry.inventionUnknown.missing_daily_volume')">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap" :class="item.marginPercent != null && item.marginPercent < 0 ? 'text-slate-400' : 'text-slate-300'">
      {{ sellVenue === CONTRACTS_VENUE ? t('industry.scanner.batch.contractMonthlySales', { count: formatNumber(Math.round(item.dailyVolume * DAYS_PER_MONTH), 0) }) : formatNumber(item.dailyVolume, 0) }}
      <div v-if="sellVenue === CONTRACTS_VENUE && item.contractSales" class="text-xs text-slate-500 whitespace-nowrap">
        <span>{{ contractSellThroughLabel(item.contractSales) }}</span>
        <span> · {{ contractMedianDaysLabel(item.contractSales) }}</span>
        <span :class="item.contractSales.confidence === 'low' ? 'text-amber-400' : 'text-slate-400'"> · {{ contractConfidenceLabel(item.contractSales) }}</span>
      </div>
    </td>
    <td v-if="item.iskPerDay == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap" :class="[
      item.iskPerDay < 0 ? 'text-red-400/60' : isTopRow ? 'text-cyan-400 font-bold' : 'text-cyan-400 font-semibold',
    ]">
      {{ formatIsk(item.iskPerDay) }}
    </td>
    <td v-if="item.materialCost == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap" :class="item.marginPercent != null && item.marginPercent < 0 ? 'text-slate-500' : 'text-slate-400'">
      {{ formatIsk(item.materialCost) }}
      <div><PriceSourceBadge :source="item.priceSources?.materials" /></div>
    </td>
    <td v-if="item.exportCost == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap text-slate-400">
      {{ formatIsk(item.exportCost) }}
    </td>
    <td v-if="item.importCost == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap text-slate-400">
      {{ formatIsk(item.importCost) }}
    </td>
    <td v-if="item.sellPrice == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
      {{ t('industry.inventionUnknown.label') }}
    </td>
    <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap" :class="item.marginPercent != null && item.marginPercent < 0 ? 'text-slate-400' : 'text-slate-200'">
      {{ formatIsk(item.sellPrice) }}
      <div><PriceSourceBadge :source="item.priceSources?.sale" /></div>
    </td>
    <td class="py-3 px-2 text-center font-mono text-table-cell whitespace-nowrap" :class="item.marginPercent != null && item.marginPercent < 0 ? 'text-slate-500' : 'text-slate-400'">
      {{ item.meUsed > 0 ? item.meUsed : '--' }}
    </td>
    <td class="py-3 px-3 text-center whitespace-nowrap">
      <span :class="['text-xs px-2 py-0.5 rounded', activityBadgeClasses(item.activityType)]">
        {{ item.activityType.toLowerCase().includes('reaction') ? t('industry.scanner.batch.reaction') : t('industry.scanner.batch.manufacturing') }}
      </span>
    </td>
  </tr>
</template>
