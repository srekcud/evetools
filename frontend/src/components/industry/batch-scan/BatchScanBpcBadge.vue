<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { useBpcPricePopover } from '@/composables/useBpcPricePopover'
import type { BatchScanItem } from '@/stores/industry/types'
import IskInput from '@/components/common/IskInput.vue'

defineProps<{
  item: BatchScanItem
}>()

const { t } = useI18n()
const { formatIsk } = useFormatters()
const { openTypeId, priceInput, saving, priceInputId, popoverId, openPopover, savePrice, removePrice } = useBpcPricePopover()
</script>

<template>
  <div class="relative shrink-0" data-bpc-popover>
    <button
      @click="openPopover($event, item)"
      aria-haspopup="dialog"
      :aria-expanded="openTypeId === item.typeId ? 'true' : 'false'"
      :aria-controls="openTypeId === item.typeId ? popoverId(item.typeId) : undefined"
      :class="[
        'inline-flex items-center gap-1 text-xs font-semibold px-1.5 py-0.5 rounded cursor-pointer transition-colors whitespace-nowrap',
        item.bpcCostPerRun != null
          ? 'bg-emerald-500/10 text-emerald-400 hover:bg-emerald-500/20'
          : 'bg-amber-500/10 text-amber-400 hover:bg-amber-500/20',
      ]"
      :title="item.bpcCostPerRun != null ? t('industry.scanner.batch.setBpcPrice') : t('industry.scanner.batch.bpcCostNotIncluded')"
    >
      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path v-if="item.bpcCostPerRun != null" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4.5c-.77-.833-2.694-.833-3.464 0L3.34 16.5c-.77.833.192 2.5 1.732 2.5z" />
      </svg>
      <span v-if="item.bpcCostPerRun != null">{{ t('industry.scanner.batch.bpcPriceSet', { price: formatIsk(item.bpcCostPerRun) }) }}</span>
      <span v-else>{{ t('industry.scanner.batch.factionBpc') }}</span>
    </button>
    <!-- BPC price popover -->
    <div
      v-if="openTypeId === item.typeId"
      :id="popoverId(item.typeId)"
      role="dialog"
      :aria-label="t('industry.scanner.batch.bpcCostPerRun')"
      class="absolute left-0 top-full mt-1 z-50 bg-slate-800 border border-slate-700 rounded-lg shadow-xl p-3 w-56"
      @click.stop
    >
      <label :for="priceInputId" class="block text-xs text-slate-400 mb-1.5">{{ t('industry.scanner.batch.bpcCostPerRun') }}</label>
      <IskInput
        v-model="priceInput"
        :id="priceInputId"
        placeholder="ISK"
        class="w-full bg-slate-900 border border-slate-600 rounded px-2.5 py-1.5 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors mb-2"
        @keyup.enter="savePrice(item.typeId)"
      />
      <div class="flex items-center gap-2">
        <button
          @click="savePrice(item.typeId)"
          :disabled="saving || priceInput == null || priceInput <= 0"
          class="flex-1 px-2.5 py-1.5 btn-primary disabled:opacity-40 disabled:cursor-not-allowed rounded text-table-cell font-semibold transition-colors"
        >{{ t('industry.scanner.batch.saveBpcPrice') }}</button>
        <button
          v-if="item.bpcCostPerRun != null"
          @click="removePrice(item.typeId)"
          :disabled="saving"
          class="px-2.5 py-1.5 bg-red-600/20 hover:bg-red-600/30 text-red-400 disabled:opacity-40 rounded text-table-cell font-semibold transition-colors"
        >{{ t('industry.scanner.batch.removeBpcPrice') }}</button>
      </div>
    </div>
  </div>
</template>
