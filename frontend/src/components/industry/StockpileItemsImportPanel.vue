<script setup lang="ts">
import { ref, computed, watch, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { useStockpileStore } from '@/stores/industry/stockpile'
import { useDoctrinesStore } from '@/stores/industry/doctrines'
import type { StockpileImportMode, StockpileItemsRequest, StockpileItemsSource } from '@/stores/industry/types'
import IskAmount from '@/components/common/IskAmount.vue'
import PriceSourceBadge from '@/components/industry/PriceSourceBadge.vue'
import MissingVolumeWarning from '@/components/appraisal/MissingVolumeWarning.vue'
import { missingVolumeTypeNames } from '@/components/appraisal/missingVolume'

const SOURCES: readonly StockpileItemsSource[] = ['eft', 'multibuy', 'doctrine']
const MAXIMUM_MULTIPLIER = 1000

const { t } = useI18n()
const uid = useId()
const { formatNumber } = useFormatters()
const stockpileStore = useStockpileStore()
const doctrinesStore = useDoctrinesStore()

const source = ref<StockpileItemsSource>('eft')
const text = ref('')
const doctrineId = ref('')
const multiplier = ref(1)

const isDoctrine = computed(() => source.value === 'doctrine')

const request = computed<StockpileItemsRequest>(() => (
  isDoctrine.value
    ? { source: source.value, doctrineId: doctrineId.value, multiplier: multiplier.value }
    : { source: source.value, text: text.value, multiplier: multiplier.value }
))

const canSubmit = computed(() => {
  const validMultiplier = Number.isInteger(multiplier.value)
    && multiplier.value >= 1
    && multiplier.value <= MAXIMUM_MULTIPLIER
  const hasInput = isDoctrine.value ? doctrineId.value !== '' : text.value.trim() !== ''
  return validMultiplier && hasInput && !stockpileStore.importLoading
})

const preview = computed(() => stockpileStore.itemsImportPreview)

const missingPriceTypeNames = computed(() => {
  if (!preview.value) return ''
  return missingVolumeTypeNames(preview.value.stages.final_product, preview.value.missingPriceTypeIds)
})

const unresolvedNames = computed(() => preview.value?.unresolvedNames ?? stockpileStore.itemsImportUnresolvedNames ?? [])

watch(source, (next) => {
  stockpileStore.clearItemsImport()
  if (next === 'doctrine' && doctrinesStore.doctrines.length === 0) {
    void doctrinesStore.fetchDoctrines()
  }
})

async function calculate(): Promise<void> {
  await stockpileStore.previewItems(request.value)
}

async function doImport(mode: StockpileImportMode): Promise<void> {
  await stockpileStore.importItems(request.value, mode)
}
</script>

<template>
  <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden" data-testid="stockpile-items-import">
    <div class="px-6 py-4 border-b border-slate-800 flex items-center gap-3">
      <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
      </svg>
      <div>
        <h2 class="text-lg font-bold text-slate-100">{{ t('industry.stockpile.itemsImport.title') }}</h2>
        <p class="text-xs text-slate-500">{{ t('industry.stockpile.itemsImport.hint') }}</p>
      </div>
    </div>

    <div class="p-6">
      <div class="grid grid-cols-12 gap-6">
        <div class="col-span-12 lg:col-span-5 space-y-4">
          <div>
            <label :for="`${uid}-source`" class="block text-xs uppercase tracking-wider text-slate-500 mb-2">
              {{ t('industry.stockpile.itemsImport.source') }}
            </label>
            <select
              :id="`${uid}-source`"
              v-model="source"
              class="w-full bg-slate-800 border border-slate-700 text-slate-200 text-sm rounded-lg px-3 py-2.5 focus:outline-none focus:border-cyan-500/50 focus:ring-1 focus:ring-cyan-500/30"
            >
              <option v-for="option in SOURCES" :key="option" :value="option">
                {{ t(`industry.stockpile.itemsImport.sources.${option}`) }}
              </option>
            </select>
          </div>

          <div v-if="isDoctrine">
            <label :for="`${uid}-doctrine`" class="block text-xs uppercase tracking-wider text-slate-500 mb-2">
              {{ t('industry.stockpile.itemsImport.doctrine') }}
            </label>
            <select
              :id="`${uid}-doctrine`"
              v-model="doctrineId"
              class="w-full bg-slate-800 border border-slate-700 text-slate-200 text-sm rounded-lg px-3 py-2.5 focus:outline-none focus:border-cyan-500/50 focus:ring-1 focus:ring-cyan-500/30"
            >
              <option value="" disabled>{{ t('industry.stockpile.itemsImport.selectDoctrine') }}</option>
              <option v-for="doctrine in doctrinesStore.doctrines" :key="doctrine.id" :value="doctrine.id">
                {{ doctrine.name }}
              </option>
            </select>
            <p v-if="!doctrinesStore.loading && doctrinesStore.doctrines.length === 0" class="mt-2 text-xs text-slate-500">
              {{ t('industry.stockpile.itemsImport.noDoctrine') }}
            </p>
          </div>

          <div v-else>
            <label :for="`${uid}-text`" class="block text-xs uppercase tracking-wider text-slate-500 mb-2">
              {{ t(`industry.stockpile.itemsImport.text.${source}`) }}
            </label>
            <textarea
              :id="`${uid}-text`"
              v-model="text"
              rows="8"
              maxlength="20000"
              spellcheck="false"
              class="w-full bg-slate-800 border border-slate-700 text-slate-200 text-sm rounded-lg px-3 py-2.5 font-mono focus:outline-none focus:border-cyan-500/50 focus:ring-1 focus:ring-cyan-500/30"
            ></textarea>
          </div>

          <div>
            <label :for="`${uid}-multiplier`" class="block text-xs uppercase tracking-wider text-slate-500 mb-2">
              {{ t('industry.stockpile.itemsImport.multiplier') }}
            </label>
            <input
              :id="`${uid}-multiplier`"
              v-model.number="multiplier"
              type="number"
              min="1"
              :max="MAXIMUM_MULTIPLIER"
              class="w-full bg-slate-800 border border-slate-700 text-slate-200 text-sm rounded-lg px-3 py-2.5 font-mono focus:outline-none focus:border-cyan-500/50 focus:ring-1 focus:ring-cyan-500/30"
            />
          </div>

          <button
            :disabled="!canSubmit"
            class="w-full px-4 py-2.5 btn-primary disabled:bg-slate-700 disabled:text-slate-500 text-sm font-semibold transition-colors"
            @click="calculate"
          >
            {{ t('industry.stockpile.import.calculate') }}
          </button>
        </div>

        <div class="col-span-12 lg:col-span-7">
          <div class="bg-slate-800 rounded-lg p-4 h-full">
            <div v-if="preview" class="h-full flex flex-col">
              <div class="flex items-center justify-between mb-3">
                <span class="text-xs uppercase tracking-wider text-slate-500">
                  {{ t('industry.stockpile.import.preview') }} x{{ multiplier }}
                </span>
                <span class="text-xs font-mono text-slate-500">
                  {{ t('industry.stockpile.itemsImport.itemCount', { count: preview.totalItems }) }}
                </span>
              </div>

              <div class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs flex-1 overflow-y-auto content-start">
                <div
                  v-for="item in preview.stages.final_product"
                  :key="item.typeId"
                  class="flex justify-between"
                >
                  <span class="text-slate-400">{{ item.typeName }}</span>
                  <span class="font-mono text-slate-300">{{ formatNumber(item.quantity, 0) }}</span>
                </div>
              </div>

              <MissingVolumeWarning
                v-if="missingPriceTypeNames !== ''"
                class="mt-3"
                :message="t('industry.inventionUnknown.missingPriceTypes', { types: missingPriceTypeNames })"
              />

              <div class="flex items-center gap-3 mt-4 pt-3 border-t border-slate-700">
                <button
                  :disabled="!canSubmit"
                  class="px-4 py-2 btn-primary disabled:bg-slate-700 disabled:text-slate-500 text-sm font-semibold transition-colors"
                  @click="doImport('replace')"
                >
                  {{ t('industry.stockpile.import.addToStockpile') }}
                </button>
                <button
                  :disabled="!canSubmit"
                  class="px-4 py-2 bg-slate-700 hover:bg-slate-600 disabled:opacity-50 text-slate-300 text-sm font-medium rounded-lg transition-colors"
                  @click="doImport('merge')"
                >
                  {{ t('industry.stockpile.import.mergeWithExisting') }}
                </button>
                <div class="flex-1"></div>
                <span class="text-xs font-mono text-slate-500">
                  {{ t('industry.stockpile.import.estTotalCost') }}:
                  <span class="text-cyan-400"><IskAmount :value="preview.estimatedCost" /> ISK</span>
                </span>
                <PriceSourceBadge :source="preview.priceSources?.estimatedCost" />
              </div>
            </div>

            <div v-else class="h-full flex items-center justify-center min-h-[200px]">
              <p class="text-sm text-slate-500">{{ t('industry.stockpile.itemsImport.empty') }}</p>
            </div>
          </div>

          <div
            v-if="unresolvedNames.length > 0"
            class="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-300"
            role="status"
            data-testid="stockpile-items-unresolved"
          >
            <p class="font-semibold">{{ t('industry.stockpile.itemsImport.unresolved') }}</p>
            <p class="mt-1 font-mono">{{ unresolvedNames.join(', ') }}</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
