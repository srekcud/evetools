<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MarketStructureOption } from '@/composables/useBatchScanFilters'
import { ALL_CATEGORIES, CONTRACTS_VENUE, FAVORITES_CATEGORY, SELL_VENUE_OPTIONS, SPECIFIC_CATEGORY_OPTIONS } from '@/utils/batchScanOptions'

defineProps<{
  favoritesCount: number
  marketStructures: MarketStructureOption[]
}>()

const categoryFilter = defineModel<string>('category', { required: true })
const minMarginFilter = defineModel<number | null>('minMargin', { required: true })
const minDailyVolFilter = defineModel<number | null>('minDailyVolume', { required: true })
const sellVenueFilter = defineModel<string>('sellVenue', { required: true })
const structureIdFilter = defineModel<number | null>('structureId', { required: true })

const { t } = useI18n()
const uid = useId()
</script>

<template>
  <div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
    <div class="flex flex-wrap items-end gap-4">
      <!-- Category -->
      <div class="flex-1 min-w-[180px]">
        <label :for="`${uid}-category`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.scanner.batch.category') }}</label>
        <select
          v-model="categoryFilter"
          :id="`${uid}-category`"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors"
        >
          <option :value="ALL_CATEGORIES">{{ t('industry.scanner.batch.allCategories') }}</option>
          <option :value="FAVORITES_CATEGORY" :disabled="favoritesCount === 0">{{ t('industry.scanner.batch.favorites') }}</option>
          <option v-for="cat in SPECIFIC_CATEGORY_OPTIONS" :key="cat.value" :value="cat.value">
            {{ cat.label }}
          </option>
        </select>
      </div>

      <!-- Min margin -->
      <div class="w-32">
        <label :for="`${uid}-min-margin`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.scanner.batch.minMargin') }}</label>
        <div class="flex items-center gap-1">
          <input
            v-model.number="minMarginFilter"
            :id="`${uid}-min-margin`"
            type="number"
            min="0"
            max="100"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors"
          />
          <span class="text-xs text-slate-500">%</span>
        </div>
      </div>

      <!-- Min daily volume -->
      <div class="w-36">
        <label :for="`${uid}-min-daily-vol`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.scanner.batch.minDailyVol') }}</label>
        <input
          v-model.number="minDailyVolFilter"
          :id="`${uid}-min-daily-vol`"
          type="number"
          min="0"
          placeholder="0"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors"
        />
      </div>

      <!-- Sell venue -->
      <div class="w-40">
        <label :for="`${uid}-sell-venue`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.scanner.batch.sellVenue') }}</label>
        <select
          v-model="sellVenueFilter"
          :id="`${uid}-sell-venue`"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors"
        >
          <option v-for="opt in SELL_VENUE_OPTIONS" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
        </select>
      </div>

      <!-- Structure (shown when venue = structure or contracts) -->
      <div v-if="sellVenueFilter === 'structure' || sellVenueFilter === CONTRACTS_VENUE" class="w-64">
        <label :for="`${uid}-structure`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.scanner.batch.structure') }}</label>
        <select
          v-model="structureIdFilter"
          :id="`${uid}-structure`"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors"
        >
          <option :value="null" disabled>{{ t('industry.scanner.batch.selectStructure') }}</option>
          <option
            v-for="struct in marketStructures"
            :key="struct.id"
            :value="struct.id"
          >
            {{ struct.name }}
          </option>
        </select>
      </div>

      <!-- Buildable only toggle (disabled, soon) -->
      <div class="flex items-center gap-2 pb-1">
        <div class="relative">
          <input type="checkbox" id="buildableToggle" class="sr-only" disabled />
          <div class="w-9 h-5 bg-slate-700 rounded-full opacity-40 cursor-not-allowed"></div>
          <div class="absolute left-0.5 top-0.5 w-4 h-4 bg-slate-500 rounded-full opacity-40"></div>
        </div>
        <label for="buildableToggle" class="text-xs text-slate-500 cursor-not-allowed select-none">
          {{ t('industry.scanner.batch.buildableOnly') }}
          <span class="ml-1 text-xs px-1.5 py-0.5 bg-slate-800 text-slate-500 rounded uppercase tracking-wider">{{ t('industry.scanner.batch.buildableSoon') }}</span>
        </label>
      </div>
    </div>
  </div>
</template>
