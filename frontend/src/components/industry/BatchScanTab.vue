<script setup lang="ts">
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useScannerStore } from '@/stores/industry/scanner'
import { useIndustryStore } from '@/stores/industry'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useBatchScanFilters } from '@/composables/useBatchScanFilters'
import { useBatchScanResults } from '@/composables/useBatchScanResults'
import { useBatchScanKpis } from '@/composables/useBatchScanKpis'
import { useBatchScanDiagnosis } from '@/composables/useBatchScanDiagnosis'
import { useBatchScanSelection } from '@/composables/useBatchScanSelection'
import { useBatchScanMultibuyCopy } from '@/composables/useBatchScanMultibuyCopy'
import { provideBpcPricePopover } from '@/composables/useBpcPricePopover'
import type { BatchScanItem } from '@/stores/industry/types'
import { CONTRACTS_VENUE, PAGE_SIZE } from '@/utils/batchScanOptions'
import ProductionCalculator from './ProductionCalculator.vue'
import BatchScanHeader from './batch-scan/BatchScanHeader.vue'
import BatchScanFilterBar from './batch-scan/BatchScanFilterBar.vue'
import BatchScanKpiCards from './batch-scan/BatchScanKpiCards.vue'
import BatchScanFavorites from './batch-scan/BatchScanFavorites.vue'
import BatchScanToolbar from './batch-scan/BatchScanToolbar.vue'
import BatchScanTableHead from './batch-scan/BatchScanTableHead.vue'
import BatchScanResultRow from './batch-scan/BatchScanResultRow.vue'
import BatchScanPagination from './batch-scan/BatchScanPagination.vue'
import BatchScanEmptyState from './batch-scan/BatchScanEmptyState.vue'

const { t } = useI18n()
const scannerStore = useScannerStore()
const industryStore = useIndustryStore()
const blueprintsStore = useBlueprintsStore()

const filters = useBatchScanFilters()
const {
  categoryFilter,
  minMarginFilter,
  minDailyVolFilter,
  sellVenueFilter,
  structureIdFilter,
  marketStructures,
  scannedCategory,
  appliedMinMargin,
  appliedMinDailyVolume,
  filtersChangedSinceScan,
  loadMarketStructures,
} = filters
const { sortKey, sortAsc, currentPage, filteredResults, totalPages, paginatedResults, toggleSort } = useBatchScanResults(filters)
const { profitableCount, profitablePercent, bestMarginItem, bestIskDayItem } = useBatchScanKpis(filteredResults)
const { scanDiagnosisLines } = useBatchScanDiagnosis(filtersChangedSinceScan)
const {
  selectedTypeIds,
  startProjectError,
  selectedProducts,
  allVisibleSelected,
  toggleRowSelection,
  toggleAllVisibleSelection,
  startProjectFromSelection,
} = useBatchScanSelection(filteredResults)
const { copied, copyToMultibuy } = useBatchScanMultibuyCopy(filteredResults)
provideBpcPricePopover()

function onScan(): void {
  currentPage.value = 1
  scannerStore.fetchBatchScan({
    category: scannedCategory.value,
    minMargin: appliedMinMargin.value,
    minDailyVolume: appliedMinDailyVolume.value,
    sellVenue: sellVenueFilter.value,
    structureId: structureIdFilter.value,
  })
}

function onRowClick(item: BatchScanItem): void {
  industryStore.navigationIntent = { target: 'margins', typeId: item.typeId }
}

function onFavoriteClick(typeId: number): void {
  industryStore.navigationIntent = { target: 'buy-vs-build', typeId }
}

async function toggleFavorite(typeId: number): Promise<void> {
  if (scannerStore.isFavorite(typeId)) {
    await scannerStore.removeFavorite(typeId)
  } else {
    await scannerStore.addFavorite(typeId)
  }
}

onMounted(async () => {
  await loadMarketStructures()

  scannerStore.fetchBpcPrices()
  scannerStore.fetchFavorites()

  if (scannerStore.scanResults?.length === 0 && !scannerStore.scanLoading) {
    onScan()
  }
})
</script>

<template>
  <div class="space-y-5">
    <BatchScanHeader :last-scan-at="scannerStore.lastScanAt" :scan-loading="scannerStore.scanLoading" @scan="onScan" />

    <BatchScanFilterBar
      v-model:category="categoryFilter"
      v-model:min-margin="minMarginFilter"
      v-model:min-daily-volume="minDailyVolFilter"
      v-model:sell-venue="sellVenueFilter"
      v-model:structure-id="structureIdFilter"
      :favorites-count="scannerStore.favorites.length"
      :market-structures="marketStructures"
    />

    <div
      v-if="filtersChangedSinceScan"
      data-test="stale-filters"
      class="flex flex-wrap items-center justify-between gap-3 p-3 bg-amber-500/10 border border-amber-500/40 rounded-lg text-sm text-amber-300"
    >
      <span>{{ t('industry.scanner.batch.staleFilters') }}</span>
      <button
        type="button"
        data-test="rescan-stale-filters"
        @click="onScan"
        class="px-3 py-1.5 btn-warning text-xs font-semibold transition-colors"
      >
        {{ t('industry.scanner.batch.rescanStaleFilters') }}
      </button>
    </div>

    <!-- Error -->
    <div v-if="scannerStore.scanError" class="p-4 bg-red-500/20 border border-red-500/50 rounded-lg text-red-400">
      {{ scannerStore.scanError }}
    </div>

    <!-- Loading -->
    <div v-if="scannerStore.scanLoading" class="p-12 text-center">
      <svg class="w-8 h-8 animate-spin text-cyan-500 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
      </svg>
      <p class="text-slate-500">{{ t('industry.scanner.batch.scanNow') }}...</p>
    </div>

    <!-- Results -->
    <template v-else-if="scannerStore.scanResults?.length > 0">
      <BatchScanKpiCards
        :scanned-count="scannerStore.scanResults.length"
        :profitable-count="profitableCount"
        :profitable-percent="profitablePercent"
        :best-margin="bestMarginItem"
        :best-isk-day="bestIskDayItem"
      />

      <BatchScanFavorites
        v-if="scannerStore.favorites.length > 0"
        :favorites="scannerStore.favorites"
        :scan-results="scannerStore.scanResults"
        @select="onFavoriteClick"
      />

      <!-- Results table -->
      <div class="bg-slate-900/50 border border-slate-800 rounded-xl overflow-hidden">
        <BatchScanToolbar
          :result-count="filteredResults.length"
          :selected-count="selectedProducts.length"
          :blueprints-loading="blueprintsStore.loading"
          :start-project-error="startProjectError"
          :copied="copied"
          @start-project="startProjectFromSelection"
          @copy="copyToMultibuy"
        />

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <BatchScanTableHead
              :sort-key="sortKey"
              :sort-asc="sortAsc"
              :all-visible-selected="allVisibleSelected"
              @sort="toggleSort"
              @toggle-all="toggleAllVisibleSelection"
            />
            <tbody class="divide-y divide-slate-800">
              <BatchScanResultRow
                v-for="(item, idx) in paginatedResults"
                :key="item.typeId"
                :item="item"
                :rank="(currentPage - 1) * PAGE_SIZE + idx + 1"
                :is-top-row="idx === 0 && currentPage === 1"
                :selected="selectedTypeIds.has(item.typeId)"
                :favorite="scannerStore.isFavorite(item.typeId)"
                :sell-venue="sellVenueFilter"
                @open="onRowClick(item)"
                @toggle-selection="toggleRowSelection(item.typeId)"
                @toggle-favorite="toggleFavorite(item.typeId)"
              />
            </tbody>
          </table>
        </div>

        <BatchScanPagination
          v-model:current-page="currentPage"
          :total-pages="totalPages"
          :total-items="filteredResults.length"
          :page-size="PAGE_SIZE"
        />
      </div>

      <!-- Info note -->
      <div class="bg-slate-900/50 border border-slate-800 rounded-xl px-4 py-3 flex items-start gap-2">
        <svg class="w-4 h-4 text-cyan-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <div class="text-body text-cyan-300/70 space-y-1">
          <p><strong class="text-cyan-300/90">{{ t('industry.scanner.batch.estIskDay') }}</strong> {{ t('industry.scanner.batch.infoIskDay') }}</p>
          <p>{{ t('industry.scanner.batch.infoPrices') }}</p>
          <p v-if="sellVenueFilter === CONTRACTS_VENUE">{{ t('industry.scanner.batch.contractSalesNotice') }}</p>
        </div>
      </div>

      <!-- Production Calculator -->
      <ProductionCalculator />
    </template>

    <!-- Empty state -->
    <BatchScanEmptyState v-else-if="!scannerStore.scanLoading" :diagnosis-lines="scanDiagnosisLines" />
  </div>
</template>
