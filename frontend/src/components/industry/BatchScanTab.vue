<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount, useId, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { useScannerStore } from '@/stores/industry/scanner'
import { useIndustryStore } from '@/stores/industry'
import { useStructuresStore } from '@/stores/industry/structures'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { useTypeNames } from '@/composables/useTypeNames'
import { apiRequest } from '@/services/api'
import { diagnoseBatchScan } from '@/utils/batchScanDiagnosis'
import { buildScanPrefillItems } from '@/utils/scanProjectPrefill'
import type { BatchScanContractSales, BatchScanItem } from '@/stores/industry/types'
import IskInput from '@/components/common/IskInput.vue'
import PriceSourceBadge from './PriceSourceBadge.vue'
import ProductionCalculator from './ProductionCalculator.vue'

type UserSettingsResponse = {
  preferredMarketStructureId: number | null
  preferredMarketStructureName: string | null
  marketStructures: Array<{ id: number; name: string }>
}

const { t } = useI18n()
const uid = useId()
const scannerStore = useScannerStore()
const industryStore = useIndustryStore()
const structuresStore = useStructuresStore()
const blueprintsStore = useBlueprintsStore()
const { formatIsk, formatNumber, formatDateTime } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const { typeNameLabel } = useTypeNames()

function skillsWarningTitle(item: BatchScanItem): string {
  return [
    item.missingSkillCount > 0 ? t('industry.scanner.batch.missingSkills', { count: item.missingSkillCount }) : null,
    item.unknownSkillCount > 0 ? t('industry.scanner.batch.unknownSkills', { count: item.unknownSkillCount }) : null,
  ].filter(title => title !== null).join(' · ')
}

// Filters
const ALL_CATEGORIES = 'all'
const FAVORITES_CATEGORY = 'favorites'
const categoryFilter = ref(ALL_CATEGORIES)
const scannedCategory = computed((): string => categoryFilter.value === FAVORITES_CATEGORY ? ALL_CATEGORIES : categoryFilter.value)
const minMarginFilter = ref<number | null>(5)
const minDailyVolFilter = ref<number | null>(50)
const sellVenueFilter = ref('structure')
const structureIdFilter = ref<number | null>(null)
const marketStructures = ref<Array<{ id: number; name: string }>>([])
const appliedMinMargin = computed((): number | null =>
  typeof minMarginFilter.value === 'number' && Number.isFinite(minMarginFilter.value) ? minMarginFilter.value : null,
)
const appliedMinDailyVolume = computed((): number | null =>
  typeof minDailyVolFilter.value === 'number' && Number.isFinite(minDailyVolFilter.value) ? minDailyVolFilter.value : null,
)
const filtersChangedSinceScan = computed((): boolean => {
  if (scannerStore.lastScanAt === null || scannerStore.scanLoading) return false
  const scanned = scannerStore.scanFilters
  return scanned.category !== scannedCategory.value
    || scanned.minMargin !== appliedMinMargin.value
    || scanned.minDailyVolume !== appliedMinDailyVolume.value
    || scanned.sellVenue !== sellVenueFilter.value
    || scanned.structureId !== structureIdFilter.value
})

// Sorting
type SortKey = 'typeName' | 'categoryLabel' | 'marginPercent' | 'profitPerUnit' | 'dailyVolume' | 'iskPerDay' | 'materialCost' | 'exportCost' | 'importCost' | 'sellPrice' | 'meUsed' | 'activityType'
const sortKey = ref<SortKey>('iskPerDay')
const sortAsc = ref(false)

// Copy to clipboard
const copied = ref(false)

// Pagination
const PAGE_SIZE = 50
const currentPage = ref(1)

const CATEGORY_OPTIONS = [
  { value: 'all', label: 'All' },
  { value: 't1_ships', label: 'T1 Ships' },
  { value: 't2_ships', label: 'T2 Ships' },
  { value: 't1_modules', label: 'T1 Modules' },
  { value: 't2_modules', label: 'T2 Modules' },
  { value: 'capitals', label: 'Capitals' },
  { value: 'components', label: 'Components' },
  { value: 'ammo_charges', label: 'Ammo & Charges' },
  { value: 'drones', label: 'Drones' },
  { value: 'rigs', label: 'Rigs' },
  { value: 'reactions', label: 'Reactions' },
]

const SPECIFIC_CATEGORY_OPTIONS = CATEGORY_OPTIONS.filter(o => o.value !== ALL_CATEGORIES)

const CATEGORY_LABEL_MAP: Record<string, string> = Object.fromEntries(
  CATEGORY_OPTIONS.map(o => [o.value, o.label]),
)

const CONTRACTS_VENUE = 'contracts'
const DAYS_PER_MONTH = 30
const PERCENT = 100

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

const SELL_VENUE_OPTIONS = [
  { value: 'jita', label: 'Jita' },
  { value: 'structure', label: 'Structure' },
  { value: CONTRACTS_VENUE, label: 'Public Contracts' },
]

function sortValue(item: BatchScanItem): BatchScanItem[SortKey] {
  return sortKey.value === 'typeName' ? typeNameLabel(item.typeName, item.typeId) : item[sortKey.value]
}

// Client-side filtered + sorted results
const filteredResults = computed((): BatchScanItem[] => {
  let items = [...(scannerStore.scanResults ?? [])]

  if (categoryFilter.value === FAVORITES_CATEGORY) {
    items = items.filter(i => scannerStore.isFavorite(i.typeId))
  } else if (categoryFilter.value !== ALL_CATEGORIES) {
    const label = CATEGORY_LABEL_MAP[categoryFilter.value]
    items = items.filter(i => i.categoryLabel === label)
  }
  const minMargin = appliedMinMargin.value
  if (minMargin != null) {
    // An unknown margin never satisfies a minimum margin
    items = items.filter(i => i.marginPercent != null && i.marginPercent >= minMargin)
  }
  const minDailyVol = minDailyVolFilter.value
  if (minDailyVol != null) {
    items = items.filter(i => i.dailyVolume != null && i.dailyVolume >= minDailyVol)
  }

  items.sort((a, b) => {
    const aVal = sortValue(a)
    const bVal = sortValue(b)
    // Unknown amounts stay last whatever the sort direction
    if (aVal == null || bVal == null) {
      return Number(aVal == null) - Number(bVal == null)
    }
    if (typeof aVal === 'string' && typeof bVal === 'string') {
      return sortAsc.value ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal)
    }
    const diff = (aVal as number) - (bVal as number)
    return sortAsc.value ? diff : -diff
  })

  return items
})

type ScanDiagnosisLine = { text: string; linksToIndustrySettings: boolean }

const UNKNOWN_MARGIN_LINE_KEYS: Record<string, string> = {
  missing_cost_index: 'unknownCostIndex',
  missing_adjusted_price: 'unknownAdjustedPrice',
  missing_sales_fees: 'unknownSalesFees',
  missing_invention_probability: 'unknownInventionProbability',
  missing_market_price: 'unknownMarketPrice',
  missing_volume: 'unknownTransportVolume',
}

function plainLine(text: string): ScanDiagnosisLine {
  return { text, linksToIndustrySettings: false }
}

const scanDiagnosisLines = computed((): ScanDiagnosisLine[] => {
  if (filtersChangedSinceScan.value) return []
  if (scannerStore.scanDiagnosisFailed) return [plainLine(t('industry.scanner.batchDiagnosis.failed'))]
  const rows = scannerStore.scanDiagnosisRows
  if (rows === null) return []

  const diagnosis = diagnoseBatchScan(rows, scannerStore.scanFilters.minMargin, scannerStore.scanFilters.minDailyVolume)
  if (diagnosis.scanned === 0) return [plainLine(t('industry.scanner.batchDiagnosis.nothingScanned'))]

  const prefix = 'industry.scanner.batchDiagnosis.'
  const lines = [plainLine(t(`${prefix}scanned`, { count: diagnosis.scanned }))]
  if (diagnosis.withoutSalePrice > 0) lines.push(plainLine(t(`${prefix}noSalePrice`, { count: diagnosis.withoutSalePrice })))
  if (diagnosis.withoutMaterialPrice > 0) lines.push(plainLine(t(`${prefix}noMaterialPrice`, { count: diagnosis.withoutMaterialPrice })))
  if (diagnosis.withoutDailyVolume > 0) lines.push(plainLine(t(`${prefix}noDailyVolume`, { count: diagnosis.withoutDailyVolume })))
  if (diagnosis.belowMinMargin > 0) lines.push(plainLine(t(`${prefix}belowMargin`, { count: diagnosis.belowMinMargin, min: scannerStore.scanFilters.minMargin })))
  if (diagnosis.belowMinDailyVolume > 0) lines.push(plainLine(t(`${prefix}belowVolume`, { count: diagnosis.belowMinDailyVolume, min: scannerStore.scanFilters.minDailyVolume })))

  for (const [reason, lineKey] of Object.entries(UNKNOWN_MARGIN_LINE_KEYS)) {
    const count = diagnosis.unknownMargin.byReason[reason] ?? 0
    if (count > 0) lines.push(plainLine(t(`${prefix}${lineKey}`, { count })))
  }
  for (const [structureId, count] of Object.entries(diagnosis.unknownMargin.facilityTaxByStructure)) {
    const structureName = structuresStore.structures.find(structure => structure.id === structureId)?.name
    const text = structureName === undefined
      ? t(`${prefix}unknownFacilityTaxUnnamed`, { count })
      : t(`${prefix}unknownFacilityTax`, { count, structure: structureName })
    lines.push({ text, linksToIndustrySettings: true })
  }
  if (diagnosis.unknownMargin.other > 0) lines.push(plainLine(t(`${prefix}unknownOther`, { count: diagnosis.unknownMargin.other })))
  return lines
})

watch(() => scannerStore.scanDiagnosisRows, async rows => {
  const hasMissingFacilityTax = rows?.some(row => row.marginPercent === null && row.unknownReason === 'missing_facility_tax') ?? false
  if (!hasMissingFacilityTax || structuresStore.structures.length > 0) return
  try {
    await structuresStore.fetchStructures()
  } catch (error) {
    console.error('Failed to fetch structures for the scan diagnosis:', error)
  }
})

const totalPages = computed(() => Math.max(1, Math.ceil(filteredResults.value.length / PAGE_SIZE)))

const paginatedResults = computed(() => {
  const start = (currentPage.value - 1) * PAGE_SIZE
  return filteredResults.value.slice(start, start + PAGE_SIZE)
})

// KPI computations
const profitableCount = computed(() => filteredResults.value.filter(i => i.marginPercent != null && i.marginPercent > 0).length)
const profitablePercent = computed(() => {
  if (filteredResults.value.length === 0) return 0
  return Math.round((profitableCount.value / filteredResults.value.length) * 100)
})

const bestMarginItem = computed(() => {
  let best: { item: BatchScanItem; marginPercent: number } | null = null
  for (const item of filteredResults.value) {
    if (item.marginPercent != null && (best === null || item.marginPercent > best.marginPercent)) {
      best = { item, marginPercent: item.marginPercent }
    }
  }
  return best
})

const bestIskDayItem = computed(() => {
  let best: { item: BatchScanItem; iskPerDay: number } | null = null
  for (const item of filteredResults.value) {
    if (item.iskPerDay != null && (best === null || item.iskPerDay > best.iskPerDay)) {
      best = { item, iskPerDay: item.iskPerDay }
    }
  }
  return best
})

// Visible pagination buttons
const visiblePages = computed(() => {
  const pages: (number | '...')[] = []
  const total = totalPages.value
  const current = currentPage.value

  if (total <= 7) {
    for (let i = 1; i <= total; i++) pages.push(i)
  } else {
    pages.push(1)
    if (current > 3) pages.push('...')
    const start = Math.max(2, current - 1)
    const end = Math.min(total - 1, current + 1)
    for (let i = start; i <= end; i++) pages.push(i)
    if (current < total - 2) pages.push('...')
    pages.push(total)
  }
  return pages
})

function sortAriaOf(key: SortKey): 'ascending' | 'descending' | 'none' {
  if (sortKey.value !== key) return 'none'
  return sortAsc.value ? 'ascending' : 'descending'
}

function toggleSort(key: SortKey): void {
  if (sortKey.value === key) {
    sortAsc.value = !sortAsc.value
  } else {
    sortKey.value = key
    sortAsc.value = false
  }
  currentPage.value = 1
}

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

async function copyToMultibuy(): Promise<void> {
  const lines = filteredResults.value
    .filter(item => item.marginPercent != null && item.marginPercent > 0 && item.typeName !== null)
    .map(item => `${item.typeName}\t1`)
    .join('\n')

  try {
    await navigator.clipboard.writeText(lines)
    copied.value = true
    setTimeout(() => { copied.value = false }, 2000)
  } catch {
    // silently fail
  }
}

const selectedTypeIds = ref<Set<number>>(new Set())
const startProjectError = ref<string | null>(null)

const selectedProducts = computed((): BatchScanItem[] =>
  filteredResults.value.filter(item => selectedTypeIds.value.has(item.typeId)),
)
const allVisibleSelected = computed((): boolean =>
  filteredResults.value.length > 0 && selectedProducts.value.length === filteredResults.value.length,
)

watch(() => scannerStore.scanResults, () => {
  selectedTypeIds.value = new Set()
  startProjectError.value = null
})

function toggleRowSelection(typeId: number): void {
  const next = new Set(selectedTypeIds.value)
  if (next.has(typeId)) next.delete(typeId)
  else next.add(typeId)
  selectedTypeIds.value = next
}

function toggleAllVisibleSelection(): void {
  const next = new Set(selectedTypeIds.value)
  for (const item of filteredResults.value) {
    if (allVisibleSelected.value) next.delete(item.typeId)
    else next.add(item.typeId)
  }
  selectedTypeIds.value = next
}

async function startProjectFromSelection(): Promise<void> {
  startProjectError.value = null
  if (blueprintsStore.library === null) {
    await blueprintsStore.fetchLibrary()
    if (blueprintsStore.error !== null) {
      startProjectError.value = t('industry.scanner.batch.startProjectError', { error: blueprintsStore.error })
      return
    }
  }
  const library = blueprintsStore.library
  if (library === null) {
    startProjectError.value = t('industry.scanner.batch.startProjectLibraryMissing')
    return
  }
  industryStore.navigationIntent = {
    target: 'projects',
    prefillItems: buildScanPrefillItems(selectedProducts.value, library.blueprints, product => typeNameLabel(product.typeName, product.typeId)),
  }
}

function onRowClick(item: BatchScanItem): void {
  industryStore.navigationIntent = { target: 'margins', typeId: item.typeId }
}

// The scan does not return material names: the unpriced materials are identified by typeId
function unknownCostTooltip(item: BatchScanItem): string {
  const reason = t(`industry.inventionUnknown.${item.unknownReason}`)
  if (item.missingPriceTypeIds.length === 0) return reason
  const types = item.missingPriceTypeIds.map(typeId => `Type #${typeId}`).join(', ')
  return `${reason}\n${t('industry.inventionUnknown.missingPriceTypes', { types })}`
}

function formatMargin(percent: number): string {
  const sign = percent >= 0 ? '+' : ''
  return `${sign}${percent.toFixed(1)}%`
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

// BPC price popover state
const bpcPopoverTypeId = ref<number | null>(null)
const bpcPriceInput = ref<number | null>(null)
const bpcSaving = ref(false)

const bpcTriggerButton = ref<HTMLElement | null>(null)

function bpcPopoverId(typeId: number): string {
  return `${uid}-bpc-popover-${typeId}`
}

function openBpcPopover(event: Event, item: BatchScanItem): void {
  event.stopPropagation()
  if (bpcPopoverTypeId.value === item.typeId) {
    closeBpcPopover()
    return
  }
  bpcTriggerButton.value = event.currentTarget instanceof HTMLElement ? event.currentTarget : null
  bpcPopoverTypeId.value = item.typeId
  bpcPriceInput.value = item.bpcCostPerRun
  void nextTick(() => document.getElementById(`${uid}-bpc-price`)?.focus())
}

function onDocumentKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && bpcPopoverTypeId.value != null) {
    const trigger = bpcTriggerButton.value
    closeBpcPopover()
    trigger?.focus()
  }
}

function closeBpcPopover(): void {
  bpcPopoverTypeId.value = null
  bpcPriceInput.value = null
  bpcSaving.value = false
}

async function saveBpcPrice(blueprintTypeId: number): Promise<void> {
  if (bpcPriceInput.value == null || bpcPriceInput.value <= 0) return
  bpcSaving.value = true
  try {
    await scannerStore.upsertBpcPrice(blueprintTypeId, bpcPriceInput.value)
    closeBpcPopover()
  } catch {
    // keep popover open on error
    bpcSaving.value = false
  }
}

async function removeBpcPrice(blueprintTypeId: number): Promise<void> {
  bpcSaving.value = true
  try {
    await scannerStore.deleteBpcPrice(blueprintTypeId)
    closeBpcPopover()
  } catch {
    bpcSaving.value = false
  }
}

async function toggleFavorite(event: Event, typeId: number): Promise<void> {
  event.stopPropagation()
  if (scannerStore.isFavorite(typeId)) {
    await scannerStore.removeFavorite(typeId)
  } else {
    await scannerStore.addFavorite(typeId)
  }
}

function onFavoriteClick(typeId: number): void {
  industryStore.navigationIntent = { target: 'buy-vs-build', typeId }
}

function onDocumentClick(event: MouseEvent): void {
  const target = event.target as HTMLElement
  if (bpcPopoverTypeId.value != null && !target.closest('[data-bpc-popover]')) {
    closeBpcPopover()
  }
}

onMounted(async () => {
  document.addEventListener('click', onDocumentClick)
  document.addEventListener('keydown', onDocumentKeydown)
  try {
    const settings = await apiRequest<UserSettingsResponse>('/me/settings')
    if (settings.marketStructures?.length > 0) {
      marketStructures.value = settings.marketStructures
      structureIdFilter.value = settings.preferredMarketStructureId ?? settings.marketStructures[0].id
    } else if (settings.preferredMarketStructureId) {
      marketStructures.value = [{ id: settings.preferredMarketStructureId, name: settings.preferredMarketStructureName ?? 'Unknown' }]
      structureIdFilter.value = settings.preferredMarketStructureId
    }
  } catch { /* best-effort */ }

  scannerStore.fetchBpcPrices()
  scannerStore.fetchFavorites()

  if (scannerStore.scanResults?.length === 0 && !scannerStore.scanLoading) {
    onScan()
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('click', onDocumentClick)
  document.removeEventListener('keydown', onDocumentKeydown)
})
</script>

<template>
  <div class="space-y-5">
    <!-- Header with scan button -->
    <div class="flex items-center justify-between">
      <div>
        <h3 class="text-lg font-bold text-slate-100 flex items-center gap-2">
          <svg class="w-5 h-5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
          </svg>
          {{ t('industry.scanner.batch.title') }}
        </h3>
        <p class="text-sm text-slate-500 mt-0.5">{{ t('industry.scanner.batch.subtitle') }}</p>
      </div>
      <div class="flex items-center gap-4">
        <div v-if="scannerStore.lastScanAt && !isNaN(scannerStore.lastScanAt.getTime())" class="text-xs text-slate-500 text-right">
          <div>{{ t('industry.scanner.batch.lastScan') }}</div>
          <div class="font-mono text-slate-400">{{ formatDateTime(scannerStore.lastScanAt.toISOString()) }}</div>
        </div>
        <button
          @click="onScan"
          :disabled="scannerStore.scanLoading"
          class="px-5 py-2.5 btn-primary text-sm font-semibold flex items-center gap-2 transition-colors shadow-lg shadow-cyan-600/20 disabled:opacity-50"
        >
          <svg v-if="scannerStore.scanLoading" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          {{ t('industry.scanner.batch.scanNow') }}
        </button>
      </div>
    </div>

    <!-- Filter bar -->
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
            <option :value="FAVORITES_CATEGORY" :disabled="scannerStore.favorites.length === 0">{{ t('industry.scanner.batch.favorites') }}</option>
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
      <!-- KPI cards -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Items Scanned -->
        <div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
          <div class="flex items-center gap-2 mb-2">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
            </svg>
            <p class="text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.scanner.batch.itemsScanned') }}</p>
          </div>
          <p class="text-2xl font-mono text-slate-100 font-bold">{{ formatNumber(scannerStore.scanResults.length, 0) }}</p>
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
            {{ bestMarginItem ? formatMargin(bestMarginItem.marginPercent) : '---' }}
          </p>
          <div v-if="bestMarginItem" class="flex items-center gap-1.5 mt-1">
            <img
              loading="lazy"
              decoding="async"
              width="16"
              height="16"
              :src="getTypeIconUrl(bestMarginItem.item.typeId, 32)"
              :alt="typeNameLabel(bestMarginItem.item.typeName, bestMarginItem.item.typeId)"
              class="w-4 h-4 rounded-sm"
              @error="onImageError"
            />
            <p class="text-body text-slate-400">{{ typeNameLabel(bestMarginItem.item.typeName, bestMarginItem.item.typeId) }}</p>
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
            {{ bestIskDayItem ? formatIsk(bestIskDayItem.iskPerDay) : '---' }}
          </p>
          <div v-if="bestIskDayItem" class="flex items-center gap-1.5 mt-1">
            <img
              loading="lazy"
              decoding="async"
              width="16"
              height="16"
              :src="getTypeIconUrl(bestIskDayItem.item.typeId, 32)"
              :alt="typeNameLabel(bestIskDayItem.item.typeName, bestIskDayItem.item.typeId)"
              class="w-4 h-4 rounded-sm"
              @error="onImageError"
            />
            <p class="text-body text-slate-400">{{ typeNameLabel(bestIskDayItem.item.typeName, bestIskDayItem.item.typeId) }}</p>
          </div>
        </div>
      </div>

      <!-- Favorites section -->
      <div v-if="scannerStore.favorites.length > 0" class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
        <div class="flex items-center gap-2 mb-3">
          <svg class="w-4 h-4 text-amber-400" fill="currentColor" viewBox="0 0 24 24">
            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
          </svg>
          <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.scanner.batch.favorites') }}</h4>
          <span class="text-xs px-2 py-0.5 bg-amber-500/10 text-amber-400 rounded-full font-mono">{{ scannerStore.favorites.length }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="fav in scannerStore.favorites"
            :key="fav.typeId"
            @click="onFavoriteClick(fav.typeId)"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 hover:bg-slate-700 border border-slate-700 hover:border-amber-500/30 rounded-lg transition-colors group"
          >
            <img loading="lazy" decoding="async" width="20" height="20" :src="getTypeIconUrl(fav.typeId, 32)" alt="" class="w-5 h-5 rounded-sm" @error="onImageError" />
            <span class="text-table-cell text-slate-300 group-hover:text-slate-100">
              {{ scannerStore.scanResults?.find(r => r.typeId === fav.typeId)?.typeName ?? `#${fav.typeId}` }}
            </span>
            <svg class="w-3 h-3 text-amber-400" fill="currentColor" viewBox="0 0 24 24">
              <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
            </svg>
          </button>
        </div>
      </div>

      <!-- Results table -->
      <div class="bg-slate-900/50 border border-slate-800 rounded-xl overflow-hidden">
        <!-- Table header bar -->
        <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between">
          <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
            </svg>
            <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.scanner.batch.results') }}</h4>
            <span class="text-xs px-2 py-0.5 bg-cyan-500/10 text-cyan-400 rounded-full font-mono">{{ formatNumber(filteredResults.length, 0) }}</span>
          </div>
          <div class="flex items-center gap-3">
            <span v-if="startProjectError" class="text-xs text-red-400" data-testid="scan-start-project-error">{{ startProjectError }}</span>
            <button
              type="button"
              class="px-3 py-1.5 btn-primary text-table-cell font-semibold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              :disabled="selectedProducts.length === 0 || blueprintsStore.loading"
              data-testid="scan-start-project"
              @click="startProjectFromSelection"
            >
              {{ t('industry.scanner.batch.startProject', { count: selectedProducts.length }) }}
            </button>
            <button
              class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-table-cell font-medium rounded-lg flex items-center gap-1.5 transition-colors border border-slate-700"
              @click="copyToMultibuy"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
              </svg>
              <span v-if="copied">{{ t('industry.scanner.batch.copied') }}</span>
              <span v-else>{{ t('industry.scanner.batch.copyMultibuy') }}</span>
            </button>
            <span class="text-xs text-slate-500">{{ t('industry.scanner.batch.sortedBy') }} <span class="text-cyan-400 font-medium">{{ t('industry.scanner.batch.estIskDay') }}</span></span>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-700 text-slate-400 text-xs uppercase tracking-wider">
                <th class="text-center py-2.5 px-2 w-8">
                  <input
                    type="checkbox"
                    class="accent-cyan-500 cursor-pointer"
                    :checked="allVisibleSelected"
                    :aria-label="t('industry.scanner.batch.selectAllRows')"
                    data-testid="scan-select-all"
                    @click.stop="toggleAllVisibleSelection"
                  />
                </th>
                <th class="text-center py-2.5 px-2 w-8">{{ t('industry.scanner.batch.rank') }}</th>
                <th class="text-left py-2.5 px-3 w-10"></th>
                <th class="text-left py-2.5 px-3" :aria-sort="sortAriaOf('typeName')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('typeName')">
                    {{ t('industry.scanner.batch.itemName') }}
                    <svg class="w-3 h-3 inline ml-0.5 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" /></svg>
                  </button>
                </th>
                <th class="text-center py-2.5 px-2" :aria-sort="sortAriaOf('categoryLabel')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('categoryLabel')">
                    {{ t('industry.scanner.batch.category') }}
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('marginPercent')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('marginPercent')">
                    {{ t('industry.scanner.batch.marginPercent') }}
                    <svg class="w-3 h-3 inline ml-0.5 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" /></svg>
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('profitPerUnit')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('profitPerUnit')">
                    {{ t('industry.scanner.batch.profitUnit') }}
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('dailyVolume')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('dailyVolume')">
                    {{ t('industry.scanner.batch.dailyVol') }}
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('iskPerDay')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('iskPerDay')">
                    <span class="text-cyan-400">{{ t('industry.scanner.batch.estIskDay') }}</span>
                    <svg v-if="sortKey === 'iskPerDay'" class="w-3 h-3 inline ml-0.5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="sortAsc ? 'M5 10l7-7m0 0l7 7m-7-7v18' : 'M19 14l-7 7m0 0l-7-7m7 7V3'" />
                    </svg>
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('materialCost')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('materialCost')">
                    {{ t('industry.scanner.batch.matCost') }}
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('exportCost')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('exportCost')">
                    {{ t('industry.scanner.batch.exportCost') }}
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('importCost')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('importCost')">
                    {{ t('industry.scanner.batch.importCost') }}
                  </button>
                </th>
                <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('sellPrice')">
                  <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="toggleSort('sellPrice')">
                    {{ t('industry.scanner.batch.sellPrice') }}
                  </button>
                </th>
                <th class="text-center py-2.5 px-2">{{ t('industry.scanner.batch.me') }}</th>
                <th class="text-center py-2.5 px-3">{{ t('industry.scanner.batch.activity') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
              <tr
                v-for="(item, idx) in paginatedResults"
                :key="item.typeId"
                @click="onRowClick(item)"
                :class="[
                  'cursor-pointer transition-colors',
                  idx === 0 && currentPage === 1
                    ? 'hover:bg-emerald-500/5 bg-emerald-500/[0.03]'
                    : item.marginPercent != null && item.marginPercent < 0
                      ? 'hover:bg-slate-800/50 opacity-70'
                      : 'hover:bg-slate-800/50',
                ]"
                :style="idx === 0 && currentPage === 1 ? 'box-shadow: inset 0 0 20px rgba(16, 185, 129, 0.05)' : ''"
              >
                <td class="py-3 px-2 text-center" @click.stop>
                  <input
                    type="checkbox"
                    class="accent-cyan-500 cursor-pointer"
                    :checked="selectedTypeIds.has(item.typeId)"
                    :aria-label="t('industry.scanner.batch.selectRow', { name: typeNameLabel(item.typeName, item.typeId) })"
                    :data-testid="`scan-select-row-${item.typeId}`"
                    @click.stop="toggleRowSelection(item.typeId)"
                  />
                </td>
                <td class="py-3 px-2 text-center font-mono text-table-cell whitespace-nowrap text-slate-500">{{ (currentPage - 1) * PAGE_SIZE + idx + 1 }}</td>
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
                      @click="toggleFavorite($event, item.typeId)"
                      class="shrink-0 transition-colors"
                      :class="scannerStore.isFavorite(item.typeId) ? 'text-amber-400 hover:text-amber-300' : 'text-slate-500 hover:text-amber-400'"
                      :title="scannerStore.isFavorite(item.typeId) ? t('industry.scanner.batch.removeFavorite') : t('industry.scanner.batch.addFavorite')"
                      :aria-label="scannerStore.isFavorite(item.typeId) ? t('industry.scanner.batch.removeFavorite') : t('industry.scanner.batch.addFavorite')"
                    >
                      <svg aria-hidden="true" class="w-4 h-4" :fill="scannerStore.isFavorite(item.typeId) ? 'currentColor' : 'none'" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
                      </svg>
                    </button>
                    <div class="min-w-0 flex-1">
                      <button
                        type="button"
                        :title="typeNameLabel(item.typeName, item.typeId)"
                        :class="[
                          'block max-w-full text-left font-semibold truncate',
                          idx === 0 && currentPage === 1 ? 'text-slate-100' : item.marginPercent != null && item.marginPercent < 0 ? 'text-slate-300' : 'text-slate-200',
                        ]"
                        @click.stop="onRowClick(item)"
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
                    <div v-if="item.isFactionBlueprint" class="relative shrink-0" data-bpc-popover>
                      <button
                        @click="openBpcPopover($event, item)"
                        aria-haspopup="dialog"
                        :aria-expanded="bpcPopoverTypeId === item.typeId ? 'true' : 'false'"
                        :aria-controls="bpcPopoverTypeId === item.typeId ? bpcPopoverId(item.typeId) : undefined"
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
                        v-if="bpcPopoverTypeId === item.typeId"
                        :id="bpcPopoverId(item.typeId)"
                        role="dialog"
                        :aria-label="t('industry.scanner.batch.bpcCostPerRun')"
                        class="absolute left-0 top-full mt-1 z-50 bg-slate-800 border border-slate-700 rounded-lg shadow-xl p-3 w-56"
                        @click.stop
                      >
                        <label :for="`${uid}-bpc-price`" class="block text-xs text-slate-400 mb-1.5">{{ t('industry.scanner.batch.bpcCostPerRun') }}</label>
                        <IskInput
                          v-model="bpcPriceInput"
                          :id="`${uid}-bpc-price`"
                          placeholder="ISK"
                          class="w-full bg-slate-900 border border-slate-600 rounded px-2.5 py-1.5 text-sm font-mono text-slate-200 focus:outline-none focus:border-cyan-500 transition-colors mb-2"
                          @keyup.enter="saveBpcPrice(item.typeId)"
                        />
                        <div class="flex items-center gap-2">
                          <button
                            @click="saveBpcPrice(item.typeId)"
                            :disabled="bpcSaving || bpcPriceInput == null || bpcPriceInput <= 0"
                            class="flex-1 px-2.5 py-1.5 btn-primary disabled:opacity-40 disabled:cursor-not-allowed rounded text-table-cell font-semibold transition-colors"
                          >{{ t('industry.scanner.batch.saveBpcPrice') }}</button>
                          <button
                            v-if="item.bpcCostPerRun != null"
                            @click="removeBpcPrice(item.typeId)"
                            :disabled="bpcSaving"
                            class="px-2.5 py-1.5 bg-red-600/20 hover:bg-red-600/30 text-red-400 disabled:opacity-40 rounded text-table-cell font-semibold transition-colors"
                          >{{ t('industry.scanner.batch.removeBpcPrice') }}</button>
                        </div>
                      </div>
                    </div>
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
                  {{ sellVenueFilter === CONTRACTS_VENUE ? t('industry.scanner.batch.contractMonthlySales', { count: formatNumber(Math.round(item.dailyVolume * DAYS_PER_MONTH), 0) }) : formatNumber(item.dailyVolume, 0) }}
                  <div v-if="sellVenueFilter === CONTRACTS_VENUE && item.contractSales" class="text-xs text-slate-500 whitespace-nowrap">
                    <span>{{ contractSellThroughLabel(item.contractSales) }}</span>
                    <span> · {{ contractMedianDaysLabel(item.contractSales) }}</span>
                    <span :class="item.contractSales.confidence === 'low' ? 'text-amber-400' : 'text-slate-400'"> · {{ contractConfidenceLabel(item.contractSales) }}</span>
                  </div>
                </td>
                <td v-if="item.iskPerDay == null" class="py-3 px-3 text-right font-mono whitespace-nowrap text-amber-400 cursor-help" :title="unknownCostTooltip(item)">
                  {{ t('industry.inventionUnknown.label') }}
                </td>
                <td v-else class="py-3 px-3 text-right font-mono whitespace-nowrap" :class="[
                  item.iskPerDay < 0 ? 'text-red-400/60' : idx === 0 && currentPage === 1 ? 'text-cyan-400 font-bold' : 'text-cyan-400 font-semibold',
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
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div class="px-4 py-3 border-t border-slate-800 flex items-center justify-between">
          <span class="text-xs text-slate-500">
            {{ t('industry.scanner.batch.showing') }}
            <span class="text-slate-400 font-mono">{{ (currentPage - 1) * PAGE_SIZE + 1 }}-{{ Math.min(currentPage * PAGE_SIZE, filteredResults.length) }}</span>
            {{ t('industry.scanner.batch.of') }}
            <span class="text-slate-400 font-mono">{{ formatNumber(filteredResults.length, 0) }}</span>
            {{ t('industry.scanner.batch.profitableItems') }}
          </span>
          <div class="flex items-center gap-1">
            <button
              @click="currentPage = Math.max(1, currentPage - 1)"
              :disabled="currentPage === 1"
              :class="[
                'px-2.5 py-1 border rounded text-table-cell font-mono transition-colors',
                currentPage === 1
                  ? 'bg-slate-800/50 border-slate-700/50 text-slate-500 cursor-not-allowed'
                  : 'bg-slate-800 border-slate-700 text-slate-400 hover:border-cyan-500/30 hover:text-cyan-400',
              ]"
            >&laquo;</button>
            <template v-for="page in visiblePages" :key="page">
              <span v-if="page === '...'" class="text-xs text-slate-500 px-1">...</span>
              <button
                v-else
                @click="currentPage = page"
                :class="[
                  'px-2.5 py-1 border rounded text-table-cell font-mono transition-colors',
                  currentPage === page
                    ? 'bg-cyan-600/20 border-cyan-500/30 text-cyan-400'
                    : 'bg-slate-800 border-slate-700 text-slate-400 hover:border-cyan-500/30 hover:text-cyan-400',
                ]"
              >{{ page }}</button>
            </template>
            <button
              @click="currentPage = Math.min(totalPages, currentPage + 1)"
              :disabled="currentPage === totalPages"
              :class="[
                'px-2.5 py-1 border rounded text-table-cell transition-colors',
                currentPage === totalPages
                  ? 'bg-slate-800/50 border-slate-700/50 text-slate-500 cursor-not-allowed'
                  : 'bg-slate-800 border-slate-700 text-slate-400 hover:border-cyan-500/30',
              ]"
            >&raquo;</button>
          </div>
        </div>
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
    <div v-else-if="!scannerStore.scanLoading" class="bg-slate-900 rounded-xl border border-slate-800 p-8 text-center">
      <svg class="w-12 h-12 mx-auto mb-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
      </svg>
      <p class="text-slate-500">{{ t('industry.scanner.batch.noResults') }}</p>
      <div v-if="scanDiagnosisLines.length > 0" data-test="scan-diagnosis" class="mt-4 text-left max-w-xl mx-auto">
        <p class="text-xs text-slate-500 uppercase tracking-wider mb-2">{{ t('industry.scanner.batchDiagnosis.title') }}</p>
        <ul class="space-y-1 text-sm text-amber-400">
          <li v-for="line in scanDiagnosisLines" :key="line.text">
            <router-link v-if="line.linksToIndustrySettings" :to="{ name: 'settings', params: { section: 'industry' } }" class="underline hover:text-amber-300">{{ line.text }}</router-link>
            <template v-else>{{ line.text }}</template>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
