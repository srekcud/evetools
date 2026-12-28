<script setup lang="ts">
import DataTable from '@/components/common/DataTable.vue'
import { ref, computed, watch, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useIndustryStore, type SearchResult, type ProfitMarginResult, type ProfitMarginInventionOption, type MarginEntry } from '@/stores/industry'
import type { ProductionCostUnknownReason } from '@/stores/industry/types'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { useFavoriteSystems } from '@/composables/useFavoriteSystems'
import { useMarginSuggestions } from '@/composables/useMarginSuggestions'
import { useUnknownInstallCostReasons } from '@/composables/useUnknownInstallCostReasons'
import { usePartialPriceCoverages } from '@/composables/usePartialPriceCoverages'
import ProductSearch from '@/components/industry/ProductSearch.vue'
import PartialPriceMarker from '@/components/industry/PartialPriceMarker.vue'
import PartialPriceNotice from '@/components/industry/PartialPriceNotice.vue'
import PriceSourceBadge from '@/components/industry/PriceSourceBadge.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import MarginBridgeActions from '@/components/industry/MarginBridgeActions.vue'
import CostSummaryCards from '@/components/industry/profit/CostSummaryCards.vue'
import VenueComparisonTable from '@/components/industry/profit/VenueComparisonTable.vue'
import SellMarketsCard from '@/components/industry/SellMarketsCard.vue'
import type { SellRow } from '@/components/industry/profit/VenueComparisonTable.vue'
import InventionOptionsPanel from '@/components/industry/profit/InventionOptionsPanel.vue'
import { venueLabel } from '@/components/industry/venueLabel'
import type { SellVenue } from '@/components/industry/venueMargin'

const props = defineProps<{
  initialTypeId?: number
}>()

const { t } = useI18n()
const uid = useId()
const store = useIndustryStore()
const { formatIsk, formatIskFull, formatNumber } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()

// Item selection
const selectedProduct = ref<SearchResult | null>(null)
const productSearchRef = ref<{ clear: () => void } | null>(null)

const STANDARD_ME_LEVEL = 10
const STANDARD_TE_LEVEL = 20
const T2_ME_LEVEL = 2
const T2_TE_LEVEL = 4

// Config
const runs = ref(1)
const meLevel = ref(STANDARD_ME_LEVEL)
const teLevel = ref(STANDARD_TE_LEVEL)
const selectedSolarSystemId = ref<number | null>(null)
const selectedDecryptorTypeId = ref<number | null | undefined>(undefined)
const authStore = useAuthStore()
const inventorChoices = computed(() => (authStore.user?.characters ?? []).map(character => ({ id: character.id, name: character.name })))
const selectedRelicTypeId = ref<number | null>(null)
const selectedInventorId = ref<string | null>(authStore.user?.characters.find(character => character.isMain)?.id ?? null)

// UI state
const materialsExpanded = ref(false)

const MATERIALS_COLLAPSED_LIMIT = 6

// Computed
const typeLookupLoading = ref(false)
const typeLookupFailedTypeId = ref<number | null>(null)
let latestTypeLookupId = 0

const result = computed((): ProfitMarginResult | null => typeLookupFailedTypeId.value === null ? store.marginResult : null)
const loading = computed(() => store.marginLoading || typeLookupLoading.value)
const marginError = computed(() => typeLookupFailedTypeId.value === null ? store.marginError : null)

const isT2 = computed(() => selectedProduct.value?.isT2 ?? false)

const favoriteSystems = useFavoriteSystems()

const unknownInstallCostReasons = useUnknownInstallCostReasons(() => result.value?.missingData ?? [])

const partialPriceCoverages = usePartialPriceCoverages(() => result.value?.warnings ?? [])

const noticeCoverages = computed((): Map<number, number> => {
  const coverages = new Map(partialPriceCoverages.value)
  const jitaSellCoveragePercent = result.value?.sellPrices.jitaSellCoveragePercent
  if (result.value && jitaSellCoveragePercent != null) coverages.set(result.value.typeId, jitaSellCoveragePercent)
  return coverages
})

const noticeTypeNames = computed((): Map<number, string> => {
  const names = new Map((result.value?.materials ?? []).map(material => [material.typeId, material.typeName]))
  if (result.value?.typeName != null) names.set(result.value.typeId, result.value.typeName)
  return names
})

const productionCostUnknownReasons = computed((): ProductionCostUnknownReason[] => {
  if (!result.value) return []
  const pricingUnknownReason = result.value.materialCost == null ? 'missing_material_price' : result.value.invention?.unknownReason
  if (pricingUnknownReason == null) return unknownInstallCostReasons.value
  return [pricingUnknownReason, ...unknownInstallCostReasons.value]
})

const missingPriceTypeNames = computed((): string => {
  if (!result.value) return ''
  const missingPriceTypeIds = result.value.missingData
    .filter(missing => missing.reason === 'market_price')
    .map(missing => missing.typeId)
  return result.value.materials
    .filter(material => missingPriceTypeIds.includes(material.typeId))
    .map(material => material.typeName)
    .join(', ')
})

// Null when the production cost is unknown.
const effectiveTotalCost = computed((): number | null => {
  if (!result.value) return 0
  return result.value.totalCost
})

const effectiveCostPerUnit = computed((): number | null => {
  if (!result.value) return 0
  if (effectiveTotalCost.value == null) return null
  const outputQty = result.value.outputQuantity || 1
  return effectiveTotalCost.value / outputQty
})

const effectiveMaterialCost = computed((): number | null => {
  if (!result.value) return 0
  return result.value.materialCost
})

const effectiveJobInstallCost = computed((): number | null => {
  if (!result.value) return 0
  return result.value.jobInstallCost
})

const effectiveInventionCost = computed((): number | null => {
  if (!result.value) return 0
  return result.value.inventionCost
})

// Summary cards
const totalCost = computed(() => effectiveTotalCost.value)
const costPerUnit = computed(() => effectiveCostPerUnit.value)

const bestVenue = computed(() => {
  if (!result.value) return null
  const r = result.value
  const totalCost = effectiveTotalCost.value
  // No margin can be computed against an unknown production cost
  if (totalCost == null) return null

  let best: { key: string; margin: number; revenue: number; profit: number | null; fees: number | null; unitPrice: number } | null = null
  for (const [key, entry] of Object.entries(r.margins)) {
    if (entry != null && entry.margin != null && (best == null || entry.margin > best.margin)) {
      const unitPrice = r.sellPrices[key as SellVenue]
      if (unitPrice == null) continue
      best = { key, margin: entry.margin, revenue: entry.revenue, profit: entry.profit, fees: entry.fees, unitPrice }
    }
  }
  return best
})

const productionCostUnknown = computed(() => result.value != null && effectiveTotalCost.value == null)

const bestSellRevenue = computed((): number | null => bestVenue.value?.revenue ?? null)
const bestProfit = computed((): number | null => productionCostUnknown.value ? null : (bestVenue.value?.profit ?? null))
const bestMargin = computed((): number | null => bestVenue.value?.margin ?? null)
const bestUnitPrice = computed((): number | null => bestVenue.value?.unitPrice ?? null)

const bestVenueLabel = computed(() => {
  if (!bestVenue.value || !result.value) return ''
  return venueLabel(bestVenue.value.key, result.value.sellPrices.structureName, t)
})

const profitPerUnit = computed((): number | null => {
  if (!result.value || bestProfit.value == null || result.value.outputQuantity === 0) return null
  return bestProfit.value / result.value.outputQuantity
})

const sellRows = computed((): SellRow[] => {
  if (!result.value || productionCostUnknown.value) return []
  const r = result.value
  const rows: SellRow[] = []
  const sp = r.sellPrices
  const m = r.margins
  const structureName = sp.structureName || 'Structure'
  const bestKey = bestVenue.value?.key ?? null

  function buildRow(key: SellVenue, venue: string, tag: string, unitPrice: number, entry: MarginEntry, dailyVolume: number | null, contractCount: number | null = null, coveragePercent: number | null = null): SellRow {
    return {
      key, venue, tag, unitPrice,
      source: r.priceSources?.sale?.[key],
      revenue: entry.revenue,
      fees: entry.fees,
      profit: entry.profit,
      margin: entry.margin,
      dailyVolume,
      contractCount,
      coveragePercent,
      isBest: bestKey === key,
    }
  }

  const jitaSellMargin = m['jitaSell']
  if (sp.jitaSell != null && jitaSellMargin != null) {
    rows.push(buildRow('jitaSell', 'Jita', t('industry.margins.sellTag'), sp.jitaSell, jitaSellMargin, r.dailyVolume, null, sp.jitaSellCoveragePercent))
  }
  const structureSellMargin = m['structureSell']
  if (sp.structureSell != null && structureSellMargin != null) {
    rows.push(buildRow('structureSell', structureName, t('industry.margins.undercutTag'), sp.structureSell, structureSellMargin, null))
  }
  const structureBuyMargin = m['structureBuy']
  if (sp.structureBuy != null && structureBuyMargin != null) {
    rows.push(buildRow('structureBuy', structureName, t('industry.margins.instantSellTag'), sp.structureBuy, structureBuyMargin, null))
  }
  // Public contract sell (0% fees)
  const contractSellMargin = m['contractSell']
  if (sp.contractSell != null && contractSellMargin != null) {
    rows.push(buildRow('contractSell', 'The Forge', t('industry.margins.contractTag'), sp.contractSell, contractSellMargin, null, sp.contractCount))
  }
  return rows
})

// Materials display
const displayedMaterials = computed(() => {
  if (!result.value) return []
  if (materialsExpanded.value || result.value.materials.length <= MATERIALS_COLLAPSED_LIMIT) {
    return result.value.materials
  }
  return result.value.materials.slice(0, MATERIALS_COLLAPSED_LIMIT)
})

const hiddenMaterialsCount = computed(() => {
  if (!result.value) return 0
  const total = result.value.materials.length
  if (total <= MATERIALS_COLLAPSED_LIMIT) return 0
  return total - MATERIALS_COLLAPSED_LIMIT
})

const hiddenMaterialsTotal = computed((): number | null => {
  if (!result.value || hiddenMaterialsCount.value === 0) return 0
  let total = 0
  for (const material of result.value.materials.slice(MATERIALS_COLLAPSED_LIMIT)) {
    if (material.totalPrice == null) return null
    total += material.totalPrice
  }
  return total
})

// Cost breakdown percentages (use effective values for invention); null when the total cost is unknown
const materialPercent = computed((): number | null => {
  if (!result.value || effectiveTotalCost.value === 0) return 0
  if (effectiveTotalCost.value == null || effectiveMaterialCost.value == null) return null
  return (effectiveMaterialCost.value / effectiveTotalCost.value) * 100
})

const jobInstallPercent = computed((): number | null => {
  if (!result.value || effectiveTotalCost.value === 0) return 0
  if (effectiveTotalCost.value == null || effectiveJobInstallCost.value == null) return null
  return (effectiveJobInstallCost.value / effectiveTotalCost.value) * 100
})

const inventionPercent = computed((): number | null => {
  if (!result.value || effectiveTotalCost.value === 0) return 0
  if (effectiveTotalCost.value == null || effectiveInventionCost.value == null) return null
  return (effectiveInventionCost.value / effectiveTotalCost.value) * 100
})

function formatPercent(percent: number | null): string {
  if (percent == null) return t('industry.inventionUnknown.label')
  return `${percent.toFixed(1)}%`
}

function formatCost(cost: number | null): string {
  if (cost == null) return t('industry.inventionUnknown.label')
  return formatIsk(cost)
}

function formatFullCost(cost: number | null): string {
  if (cost == null) return t('industry.inventionUnknown.label')
  return formatIskFull(cost)
}

function formatAmount(amount: number | null, options: Intl.NumberFormatOptions): string {
  if (amount == null) return t('industry.inventionUnknown.label')
  return amount.toLocaleString(undefined, options)
}

// Invention
const inventionData = computed(() => result.value?.invention ?? null)

const inventionOptions = computed((): ProfitMarginInventionOption[] => {
  return inventionData.value?.options ?? []
})

// Options with an unknown margin cannot be ranked; -1 when none is known
const bestDecryptorIndex = computed(() => {
  let bestIdx = -1
  let bestMarginVal: number | null = null
  inventionOptions.value.forEach((option, i) => {
    if (option.bestMargin != null && (bestMarginVal == null || option.bestMargin > bestMarginVal)) {
      bestMarginVal = option.bestMargin
      bestIdx = i
    }
  })
  return bestIdx
})

const decryptorForTheProject = computed((): ProfitMarginInventionOption | null => {
  const chosenTypeId = selectedDecryptorTypeId.value
  const option = chosenTypeId === undefined
    ? inventionOptions.value[bestDecryptorIndex.value]
    : inventionOptions.value.find(candidate => candidate.decryptorTypeId === chosenTypeId)
  return option?.decryptorTypeId == null ? null : option
})

// Actions
function applyDefaultLevels(isProductT2: boolean) {
  meLevel.value = isProductT2 ? T2_ME_LEVEL : STANDARD_ME_LEVEL
  teLevel.value = isProductT2 ? T2_TE_LEVEL : STANDARD_TE_LEVEL
}

function supersedeTypeLookup() {
  latestTypeLookupId++
  typeLookupLoading.value = false
  typeLookupFailedTypeId.value = null
}

function onProductSelect(product: SearchResult) {
  supersedeTypeLookup()
  selectedProduct.value = product
  applyDefaultLevels(product.isT2)
  // Reset state
  selectedDecryptorTypeId.value = undefined
  selectedRelicTypeId.value = null
}

function clearProduct() {
  selectedProduct.value = null
  productSearchRef.value?.clear()
}

async function analyzeType(typeId: number): Promise<ProfitMarginResult | null> {
  return store.analyzeMargin(typeId, {
    runs: runs.value,
    me: meLevel.value,
    te: teLevel.value,
    solarSystemId: selectedSolarSystemId.value ?? undefined,
    decryptorTypeId: selectedDecryptorTypeId.value,
    inventorCharacterId: selectedInventorId.value,
    relicTypeId: selectedRelicTypeId.value,
  })
}

async function analyze() {
  if (!selectedProduct.value) return
  await analyzeType(selectedProduct.value.typeId)
}

async function openType(typeId: number) {
  supersedeTypeLookup()
  const lookupId = latestTypeLookupId
  typeLookupLoading.value = true
  selectedProduct.value = null
  let product: SearchResult
  try {
    product = await store.fetchManufacturableType(typeId)
  } catch {
    if (lookupId !== latestTypeLookupId) return
    typeLookupLoading.value = false
    typeLookupFailedTypeId.value = typeId
    return
  }
  if (lookupId !== latestTypeLookupId) return
  onProductSelect(product)
  await analyzeType(product.typeId)
}

function retryTypeLookup() {
  if (typeLookupFailedTypeId.value === null) return
  return openType(typeLookupFailedTypeId.value)
}

watch(() => props.initialTypeId, (typeId) => {
  if (typeId === undefined) return
  return openType(typeId)
}, { immediate: true })

function selectInventor(characterId: string | null) {
  selectedInventorId.value = characterId
  return analyze()
}

function selectRelic(relicTypeId: number) {
  selectedRelicTypeId.value = relicTypeId
  return analyze()
}

function selectDecryptor(option: ProfitMarginInventionOption) {
  selectedDecryptorTypeId.value = option.decryptorTypeId
  // Update ME/TE display from the selected decryptor (for reference only)
  meLevel.value = option.me
  teLevel.value = option.te
  if (result.value == null) return
  return analyzeType(result.value.typeId)
}

async function refreshPrices() {
  await analyze()
}

// Load user settings on mount for solar system options
store.fetchUserSettings()

const { suggestions: marginSuggestions, load: loadMarginSuggestions } = useMarginSuggestions()
void loadMarginSuggestions()

const suggestionGroups = computed(() => [
  { key: 'projects', title: t('industry.margins.suggestionsProjects'), products: marginSuggestions.value.projectProducts },
  { key: 'ranking', title: t('industry.margins.suggestionsRanking'), products: marginSuggestions.value.opportunities },
].filter(group => group.products.length > 0))
</script>

<template>
  <div class="space-y-4">

    <!-- SECTION A: Item Selection & Config -->
    <div class="eve-card p-4">
      <div class="flex items-center gap-2 mb-4">
        <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.margins.analyzeTitle') }}</h4>
      </div>

      <!-- Product search -->
      <div class="mb-4">
        <ProductSearch ref="productSearchRef" @select="onProductSelect" />
        <!-- Selected product pill -->
        <div v-if="selectedProduct" class="mt-2 flex items-center gap-2">
          <div class="flex items-center gap-2 bg-slate-800 border border-slate-700 rounded-lg px-3 py-1.5">
            <img
              loading="lazy"
              decoding="async"
              width="20"
              height="20"
              :src="getTypeIconUrl(selectedProduct.typeId, 32)"
              :alt="selectedProduct.typeName"
              class="w-5 h-5 rounded-sm"
              @error="onImageError"
            />
            <span class="text-sm text-slate-200">{{ selectedProduct.typeName }}</span>
            <span
              v-if="selectedProduct.isT2"
              class="text-xs font-semibold uppercase tracking-wider px-1.5 py-0.5 bg-blue-500/20 text-blue-400 rounded-sm"
            >T2</span>
            <button class="ml-1 text-slate-500 hover:text-slate-300" @click="clearProduct" :aria-label="t('common.actions.clear')">
              <svg aria-hidden="true" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </div>
      </div>

      <!-- Config row -->
      <div class="flex flex-wrap items-end gap-4">
        <div>
          <label :for="`${uid}-runs`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.createProject.runs') }}</label>
          <input
            v-model.number="runs"
            :id="`${uid}-runs`"
            type="number"
            min="1"
            class="w-20 bg-slate-800 border border-slate-700 rounded-sm px-3 py-1.5 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500"
          />
        </div>
        <div>
          <label :for="`${uid}-me`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.createProject.me') }}</label>
          <div class="relative">
            <input
              v-model.number="meLevel"
              :id="`${uid}-me`"
              type="number"
              min="0"
              max="10"
              :disabled="isT2"
              :class="[
                'w-20 bg-slate-800 border border-slate-700 rounded-sm px-3 py-1.5 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500',
                isT2 ? 'opacity-50 cursor-not-allowed' : '',
              ]"
            />
            <svg v-if="isT2" class="absolute right-2 top-2 w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
          </div>
        </div>
        <div>
          <label :for="`${uid}-te`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.createProject.te') }}</label>
          <div class="relative">
            <input
              v-model.number="teLevel"
              :id="`${uid}-te`"
              type="number"
              min="0"
              max="20"
              step="2"
              :disabled="isT2"
              :class="[
                'w-20 bg-slate-800 border border-slate-700 rounded-sm px-3 py-1.5 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500',
                isT2 ? 'opacity-50 cursor-not-allowed' : '',
              ]"
            />
            <svg v-if="isT2" class="absolute right-2 top-2 w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
          </div>
        </div>
        <div>
          <label :for="`${uid}-system`" class="block text-xs text-slate-500 uppercase tracking-wider mb-1.5">{{ t('industry.margins.solarSystem') }}</label>
          <select
            v-model="selectedSolarSystemId"
            :id="`${uid}-system`"
            class="bg-slate-800 border border-slate-700 rounded-sm px-3 py-1.5 text-sm text-slate-200 focus:outline-none focus:border-cyan-500"
          >
            <option :value="null">{{ t('industry.margins.defaultSystem') }}</option>
            <option v-for="sys in favoriteSystems" :key="sys.id" :value="sys.id">{{ sys.name }}</option>
          </select>
        </div>
        <button
          @click="analyze"
          :disabled="!selectedProduct || loading"
          class="px-5 py-1.5 btn-primary disabled:opacity-50 disabled:cursor-not-allowed text-sm flex items-center gap-2 transition-colors"
        >
          <LoadingSpinner v-if="loading" size="sm" />
          <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
          </svg>
          {{ t('industry.margins.analyze') }}
        </button>
      </div>

      <!-- T2 note -->
      <div v-if="isT2" class="mt-3 flex items-center gap-2 text-xs text-slate-500">
        <svg class="w-3.5 h-3.5 text-blue-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        {{ t('industry.margins.t2Note') }}
      </div>
    </div>

    <div v-if="typeLookupFailedTypeId !== null" data-testid="type-lookup-error" class="p-4 bg-red-500/20 border border-red-500/50 rounded-lg text-red-400 flex items-center justify-between gap-4">
      <span>{{ t('industry.margins.typeLookupFailed', { typeId: typeLookupFailedTypeId }) }}</span>
      <button class="px-3 py-1 bg-red-500/30 hover:bg-red-500/40 rounded-lg text-sm" @click="retryTypeLookup">{{ t('common.actions.retry') }}</button>
    </div>

    <div v-if="marginError" data-testid="margin-error" class="p-4 bg-red-500/20 border border-red-500/50 rounded-lg text-red-400">
      {{ marginError }}
    </div>

    <!-- Empty state -->
    <div v-if="!result && !loading && !marginError && typeLookupFailedTypeId === null" class="eve-card p-12 text-center">
      <svg class="w-12 h-12 text-slate-500 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
      </svg>
      <p class="text-sm text-slate-500">{{ t('industry.margins.selectItem') }}</p>
      <div
        v-for="group in suggestionGroups"
        :key="group.key"
        :data-testid="`margin-suggestions-${group.key}`"
        class="mt-5"
      >
        <h5 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ group.title }}</h5>
        <div class="flex flex-wrap justify-center gap-2">
          <button
            v-for="product in group.products"
            :key="product.typeId"
            type="button"
            data-testid="margin-suggestion"
            class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-sm text-slate-200 transition-colors hover:border-cyan-500/40 hover:text-cyan-300"
            @click="openType(product.typeId)"
          >
            <img loading="lazy" decoding="async" width="20" height="20" :src="getTypeIconUrl(product.typeId, 32)" alt="" class="h-5 w-5 shrink-0" @error="onImageError">
            {{ product.typeName }}
          </button>
        </div>
      </div>
    </div>

    <!-- Loading state (initial) -->
    <div v-if="loading && !result" class="text-center py-8 text-slate-500">
      <svg class="w-6 h-6 animate-spin mx-auto mb-2 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
      </svg>
      {{ t('common.status.loading') }}
    </div>

    <!-- Results -->
    <template v-if="result">

      <!-- Loading overlay for re-fetch -->
      <div v-if="loading" class="flex items-center gap-2 text-sm text-slate-500 px-1">
        <svg class="w-4 h-4 animate-spin text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
        {{ t('common.status.loading') }}
      </div>

      <MarginBridgeActions :result="result" :me-level="meLevel" :decryptor="decryptorForTheProject" />

      <!-- SECTION B: Summary Cards -->
      <CostSummaryCards
        :total-cost="totalCost"
        :cost-per-unit="costPerUnit"
        :best-sell-revenue="bestSellRevenue"
        :best-unit-price="bestUnitPrice"
        :best-profit="bestProfit"
        :profit-per-unit="profitPerUnit"
        :best-margin="bestMargin"
        :best-venue-label="bestVenueLabel"
      />

      <PartialPriceNotice :coverages="noticeCoverages" :type-names="noticeTypeNames" />

      <!-- SECTION C: Sell Price Comparison Table -->
      <VenueComparisonTable
        v-if="sellRows.length > 0"
        :rows="sellRows"
        :runs="result.runs"
        :broker-fee-rate="result.brokerFeeRate"
      />

      <!-- Unknown production cost: margins cannot be computed even if sell prices exist -->
      <div v-else-if="!loading && productionCostUnknownReasons.length > 0" class="eve-card p-6 text-center">
        <p v-for="reason in productionCostUnknownReasons" :key="reason" class="text-sm text-amber-400">{{ t(`industry.inventionUnknown.${reason}`) }}</p>
        <p v-if="missingPriceTypeNames !== ''" class="mt-1 text-xs text-amber-400/80">{{ t('industry.inventionUnknown.missingPriceTypes', { types: missingPriceTypeNames }) }}</p>
      </div>

      <!-- No market data -->
      <div v-else-if="!loading" class="eve-card p-6 text-center">
        <p class="text-sm text-slate-500">{{ t('industry.margins.noData') }}</p>
      </div>

      <SellMarketsCard :type-id="result.typeId" :quantity="result.outputQuantity" />

      <!-- SECTION D: Invention (T2 only) -->
      <InventionOptionsPanel
        v-if="result.isT2 && inventionData && inventionOptions.length > 0"
        :base-probability="inventionData.baseProbability"
        :unknown-reason="inventionData.unknownReason"
        :datacores="inventionData.datacores"
        :datacores-cost-per-attempt="inventionData.datacoresCostPerAttempt"
        :inventors="inventorChoices"
        :selected-inventor-id="selectedInventorId"
        :relics="inventionData.relics ?? []"
        :selected-relic-type-id="inventionData.selectedRelicTypeId ?? null"
        :options="inventionOptions"
        :best-decryptor-index="bestDecryptorIndex"
        :selected-decryptor-type-id="selectedDecryptorTypeId"
        :effective-invention-cost="effectiveInventionCost"
        :effective-total-cost="effectiveTotalCost"
        :best-margin="bestMargin"
        @select-decryptor="selectDecryptor"
        @select-inventor="selectInventor"
        @select-relic="selectRelic"
      />

      <!-- SECTION E1: Material Cost Breakdown -->
      <div class="eve-card overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between">
          <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
            </svg>
            <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.margins.materialCostBreakdown') }}</h4>
          </div>
          <span class="text-xs text-slate-500">{{ t('industry.costEstimation.pricesFromJita') }}</span>
        </div>

        <DataTable>
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-700 text-slate-400 text-xs uppercase tracking-wider">
                <th class="text-left py-2.5 px-4">{{ t('industry.costEstimation.material') }}</th>
                <th class="text-right py-2.5 px-3">{{ t('industry.costEstimation.quantity') }}</th>
                <th class="text-right py-2.5 px-3">
                  <div class="flex flex-col items-end gap-0.5">
                    <span>{{ t('industry.margins.unitPrice') }}</span>
                    <PriceSourceBadge :source="result.priceSources?.materials" :show-coverage="false" />
                  </div>
                </th>
                <th class="text-right py-2.5 px-4">{{ t('industry.costEstimation.total') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
              <tr
                v-for="mat in displayedMaterials"
                :key="mat.typeId"
                class="hover:bg-slate-800/50"
              >
                <td class="py-2.5 px-4">
                  <div class="flex items-center gap-2">
                    <div class="w-5 h-5 rounded-sm bg-slate-800 border border-slate-700 overflow-hidden shrink-0">
                      <img
                        loading="lazy"
                        decoding="async"
                        :src="getTypeIconUrl(mat.typeId, 32)"
                        alt=""
                        class="w-full h-full"
                        @error="onImageError"
                      />
                    </div>
                    <span class="text-slate-200">{{ mat.typeName }}</span>
                  </div>
                </td>
                <td class="py-2.5 px-3 text-right font-mono text-slate-300 tabular-nums">{{ formatNumber(mat.quantity) }}</td>
                <td class="py-2.5 px-3 text-right font-mono text-slate-400 tabular-nums">{{ formatAmount(mat.unitPrice, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</td>
                <td class="py-2.5 px-4 text-right font-mono text-slate-200 tabular-nums">
                  {{ formatAmount(mat.totalPrice, { maximumFractionDigits: 0 }) }}
                  <PartialPriceMarker :percent="partialPriceCoverages.get(mat.typeId)" />
                </td>
              </tr>
              <!-- Collapsed items hint -->
              <tr v-if="hiddenMaterialsCount > 0 && !materialsExpanded" class="hover:bg-slate-800/50">
                <td class="py-2 px-4" colspan="3">
                  <button
                    @click="materialsExpanded = true"
                    class="flex items-center gap-1.5 text-xs text-slate-500 hover:text-slate-400 transition-colors"
                  >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                    {{ t('industry.costEstimation.moreItems', { count: hiddenMaterialsCount }) }}
                  </button>
                </td>
                <td class="py-2 px-4 text-right font-mono text-slate-500 tabular-nums">{{ formatAmount(hiddenMaterialsTotal, { maximumFractionDigits: 0 }) }}</td>
              </tr>
              <!-- Collapse button when expanded -->
              <tr v-if="materialsExpanded && result.materials.length > MATERIALS_COLLAPSED_LIMIT" class="hover:bg-slate-800/50">
                <td class="py-2 px-4" colspan="4">
                  <button
                    @click="materialsExpanded = false"
                    class="flex items-center gap-1.5 text-xs text-slate-500 hover:text-slate-400 transition-colors"
                  >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                    </svg>
                    {{ t('industry.costEstimation.collapse') }}
                  </button>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="border-t border-slate-700 bg-slate-800/30">
                <td colspan="3" class="py-3 px-4 text-right text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.costEstimation.totalMaterialCost') }}</td>
                <td class="py-3 px-4 text-right font-mono text-slate-100 font-bold text-base tabular-nums">{{ formatFullCost(result.materialCost) }}</td>
              </tr>
            </tfoot>
          </table>
        </DataTable>
      </div>

      <!-- SECTION E2: Job Install Costs -->
      <div v-if="result.jobInstallSteps.length > 0" class="eve-card overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-800 flex items-center gap-2">
          <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
          </svg>
          <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.margins.jobInstallCost') }}</h4>
        </div>

        <DataTable>
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-700 text-slate-400 text-xs uppercase tracking-wider">
                <th class="text-center py-2.5 px-3 w-12">#</th>
                <th class="text-left py-2.5 px-3">{{ t('industry.costEstimation.product') }}</th>
                <th class="text-left py-2.5 px-3">{{ t('industry.costEstimation.activity') }}</th>
                <th class="text-right py-2.5 px-3">{{ t('industry.costEstimation.runs') }}</th>
                <th class="text-right py-2.5 px-4">{{ t('industry.costEstimation.installCost') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
              <tr
                v-for="(step, index) in result.jobInstallSteps"
                :key="`${step.productTypeId}-${index}`"
                class="hover:bg-slate-800/50"
              >
                <td class="py-2.5 px-3 text-center text-slate-500 font-mono text-xs tabular-nums">{{ index + 1 }}</td>
                <td class="py-2.5 px-3">
                  <div class="flex items-center gap-2">
                    <div class="w-5 h-5 rounded-sm bg-slate-800 border border-slate-700 overflow-hidden shrink-0">
                      <img
                        loading="lazy"
                        decoding="async"
                        :src="getTypeIconUrl(step.productTypeId, 32)"
                        alt=""
                        class="w-full h-full"
                        @error="onImageError"
                      />
                    </div>
                    <span class="text-slate-200">{{ step.productName }}</span>
                  </div>
                </td>
                <td class="py-2.5 px-3">
                  <span
                    :class="[
                      'text-xs px-1.5 py-0.5 rounded-sm',
                      step.activityType === 'reaction'
                        ? 'bg-purple-500/10 text-purple-400'
                        : 'bg-cyan-500/10 text-cyan-400'
                    ]"
                  >
                    {{ step.activityType === 'reaction'
                      ? t('industry.costEstimation.reaction')
                      : t('industry.costEstimation.manufacturing')
                    }}
                  </span>
                </td>
                <td class="py-2.5 px-3 text-right font-mono text-slate-300 tabular-nums">{{ formatNumber(step.runs) }}</td>
                <td class="py-2.5 px-4 text-right font-mono text-slate-200 tabular-nums">{{ formatAmount(step.installCost, { maximumFractionDigits: 0 }) }}</td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="border-t border-slate-700 bg-slate-800/30">
                <td colspan="4" class="py-3 px-4 text-right text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.margins.totalJobInstallCost') }}</td>
                <td class="py-3 px-4 text-right font-mono text-slate-100 font-bold text-base tabular-nums">{{ formatFullCost(result.jobInstallCost) }}</td>
              </tr>
            </tfoot>
          </table>
        </DataTable>

        <!-- Info note -->
        <div class="px-4 py-3 bg-cyan-900/10 border-t border-slate-800 flex items-center gap-2">
          <svg class="w-4 h-4 text-cyan-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <p class="text-xs text-cyan-300/70">{{ t('industry.costEstimation.jobInstallNote') }}</p>
        </div>
      </div>

      <!-- SECTION E3: Invention Cost (T2 only) -->
      <div v-if="result.isT2 && (effectiveInventionCost == null || effectiveInventionCost > 0)" class="eve-card p-4">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-3">
            <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <div>
              <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.margins.inventionCostLabel') }}</h4>
              <p class="text-xs text-slate-500">{{ inventionData?.selectedDecryptorName ?? t('industry.bpcKitTab.none') }}</p>
            </div>
          </div>
          <span class="font-mono text-lg text-slate-100 font-semibold">{{ effectiveInventionCost != null ? formatIskFull(effectiveInventionCost) : t('industry.inventionUnknown.label') }}</span>
        </div>
      </div>

      <!-- SECTION E4: Cost Summary -->
      <div class="eve-card overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-800 flex items-center gap-2">
          <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
          </svg>
          <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.margins.costSummary') }}</h4>
        </div>
        <div class="p-4">
          <div class="grid grid-cols-4 gap-6 text-center mb-4">
            <div>
              <div class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('industry.costEstimation.materials') }}</div>
              <div class="font-mono text-slate-200 text-lg">{{ formatCost(effectiveMaterialCost) }}</div>
              <div class="text-xs text-slate-500 font-mono">{{ formatPercent(materialPercent) }}</div>
            </div>
            <div>
              <div class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('industry.costEstimation.jobInstall') }}</div>
              <div class="font-mono text-slate-200 text-lg">{{ formatCost(effectiveJobInstallCost) }}</div>
              <div class="text-xs text-slate-500 font-mono">{{ formatPercent(jobInstallPercent) }}</div>
            </div>
            <div v-if="result.isT2">
              <div class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('industry.margins.inventionCostLabel') }}</div>
              <div class="font-mono text-slate-200 text-lg">{{ formatCost(effectiveInventionCost) }}</div>
              <div class="text-xs text-slate-500 font-mono">{{ formatPercent(inventionPercent) }}</div>
            </div>
            <div>
              <div class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('industry.margins.totalProductionCost') }}</div>
              <div class="font-mono text-cyan-400 text-xl font-bold">{{ formatCost(effectiveTotalCost) }}</div>
              <div class="text-xs text-slate-500 font-mono">{{ formatCost(effectiveCostPerUnit) }} / unit</div>
            </div>
          </div>

          <!-- Breakdown bar (only meaningful when the total cost is known) -->
          <div v-if="materialPercent != null && jobInstallPercent != null && inventionPercent != null" class="h-3 rounded-full overflow-hidden flex bg-slate-800">
            <div class="bg-blue-500/60" :style="{ width: materialPercent + '%' }" :title="`Materials: ${formatCost(effectiveMaterialCost)} (${materialPercent.toFixed(1)}%)`"></div>
            <div class="bg-amber-500/60" :style="{ width: jobInstallPercent + '%' }" :title="`Job Install: ${formatCost(effectiveJobInstallCost)} (${jobInstallPercent.toFixed(1)}%)`"></div>
            <div v-if="result.isT2" class="bg-purple-500/60" :style="{ width: inventionPercent + '%' }" :title="`Invention: ${formatCost(effectiveInventionCost)} (${inventionPercent.toFixed(1)}%)`"></div>
          </div>
          <div class="flex items-center gap-4 mt-2 text-xs">
            <span class="flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-blue-500/60"></span>
              <span class="text-slate-500">{{ t('industry.costEstimation.materials') }}</span>
              <span class="font-mono text-slate-400">{{ formatPercent(materialPercent) }}</span>
            </span>
            <span class="flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-amber-500/60"></span>
              <span class="text-slate-500">{{ t('industry.costEstimation.jobInstall') }}</span>
              <span class="font-mono text-slate-400">{{ formatPercent(jobInstallPercent) }}</span>
            </span>
            <span v-if="result.isT2" class="flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-purple-500/60"></span>
              <span class="text-slate-500">{{ t('industry.margins.inventionCostLabel') }}</span>
              <span class="font-mono text-slate-400">{{ formatPercent(inventionPercent) }}</span>
            </span>
          </div>
        </div>
      </div>

      <!-- Bottom action bar -->
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
          <button
            @click="refreshPrices"
            :disabled="loading"
            class="px-4 py-2 bg-slate-700 hover:bg-slate-600 disabled:opacity-50 rounded-lg text-slate-200 text-sm font-medium flex items-center gap-2 transition-colors"
          >
            <svg
              class="w-4 h-4"
              :class="{ 'animate-spin': loading }"
              fill="none" stroke="currentColor" viewBox="0 0 24 24"
            >
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            {{ t('industry.margins.refreshPrices') }}
          </button>
        </div>
      </div>

    </template>
  </div>
</template>
