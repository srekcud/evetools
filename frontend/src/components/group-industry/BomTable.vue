<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { useLastKnownCount } from '@/composables/useLastKnownCount'
import MultibuyBridgeActions from '@/components/appraisal/MultibuyBridgeActions.vue'
import IskAmount from '@/components/common/IskAmount.vue'
import OpenInGameButton from '@/components/common/OpenInGameButton.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import PriceSourceBadge from '@/components/industry/PriceSourceBadge.vue'
import ContainerLineStations from './ContainerLineStations.vue'
import ContainerLineStatus from './ContainerLineStatus.vue'
import UnclaimedStockBadge from './UnclaimedStockBadge.vue'
import { itemIdsNotAtJobStation, LINE_VERIFICATION_STATUSES, MATERIAL_FILTERS, materialNeedsAction, materialsOfFilter, type MaterialFilter } from './sourcingToAct'
import LinePurchases from './LinePurchases.vue'
import LineReservation from './LineReservation.vue'
import SafetyMarginBadge from './SafetyMarginBadge.vue'
import type { BomItem, ContainerVerification, TypeStationQuantities } from '@/stores/group-industry/types'
import { CHART_COLORS } from '@/utils/chartColors'
import type { SkeletonColumn } from '@/utils/skeleton'

const { t } = useI18n()
const projectStore = useGroupProjectStore()
const stationQuantitiesStore = useGroupStationQuantitiesStore()
const isSoloProject = computed(() => projectStore.currentProject?.solo === true)
const { getTypeIconUrl, onImageError } = useEveImages()
const { formatIsk, formatNumber } = useFormatters()

const emit = defineEmits<{
  contribute: [bomItem: BomItem]
}>()

const skeletonHeaders = computed<SkeletonColumn[]>(() => [
  { label: '', kind: 'thumb' },
  { label: t('groupIndustry.bom.item'), width: '55%' },
  { label: t('groupIndustry.bom.required'), align: 'end', width: '48px' },
  { label: t('groupIndustry.bom.fulfilled'), align: 'end', width: '48px' },
  { label: t('groupIndustry.bom.remaining'), align: 'end', width: '48px' },
  { label: t('groupIndustry.bom.progress'), width: '90px', cellClass: 'w-36' },
  { label: t('groupIndustry.bom.statusColumn'), width: '70px' },
  { label: isSoloProject.value ? '' : t('groupIndustry.reservation.reservedBy'), width: '70px' },
  { label: t('groupIndustry.bom.remainingEstCost'), align: 'end', width: '72px' },
])

const materials = computed(() => projectStore.materials)
const knownMaterialCount = useLastKnownCount('bom-materials', () => materials.value.length)
const verificationMap = computed(() => {
  const map = new Map<string, ContainerVerification>()
  for (const v of projectStore.containerVerification) {
    if (LINE_VERIFICATION_STATUSES.includes(v.status)) {
      map.set(v.bomItemId, v)
    }
  }
  return map
})

function stationQuantitiesOf(typeId: number): TypeStationQuantities | null {
  if (stationQuantitiesStore.error !== null) return null
  return stationQuantitiesStore.quantities.find(quantity => quantity.typeId === typeId) ?? null
}

const materialFilter = defineModel<MaterialFilter>('filter', { default: 'toAct' })
const expandedItemIds = ref<ReadonlySet<string>>(new Set())

const notAtJobStationIds = computed(() => itemIdsNotAtJobStation(
  materials.value,
  projectStore.containerVerification,
  stationQuantitiesStore.error === null ? stationQuantitiesStore.quantities : null,
))
const visibleMaterials = computed(() => materialsOfFilter(materials.value, materialFilter.value, notAtJobStationIds.value))
const toActCount = computed(() => materials.value.filter(item => materialNeedsAction(item, notAtJobStationIds.value)).length)
const coveredCount = computed(() => materials.value.length - toActCount.value)
const filterCounts = computed<Record<MaterialFilter, number>>(() => ({ toAct: toActCount.value, covered: coveredCount.value, all: materials.value.length }))
const foldedCoveredCount = computed(() => (materialFilter.value === 'toAct' ? coveredCount.value : 0))

function toggleDetail(itemId: string): void {
  const next = new Set(expandedItemIds.value)
  if (!next.delete(itemId)) next.add(itemId)
  expandedItemIds.value = next
}

function statusOf(item: BomItem): 'notAtJobStation' | 'toSource' | 'covered' {
  if (notAtJobStationIds.value.has(item.id)) return 'notAtJobStation'
  return item.remainingQuantity > 0 ? 'toSource' : 'covered'
}

const STATUS_CLASS: Record<ReturnType<typeof statusOf>, string> = {
  notAtJobStation: 'border-amber-500/40 text-amber-300',
  toSource: 'border-slate-600 text-slate-400',
  covered: 'border-emerald-500/40 text-emerald-400',
}

const multibuyLines = computed(() =>
  materials.value
    .filter(item => item.remainingQuantity > 0)
    .map(item => ({ typeName: item.typeName, quantity: item.remainingQuantity })),
)

function remainingCost(item: BomItem): number | null {
  return item.estimatedPrice === null ? null : item.estimatedPrice * item.remainingQuantity
}

const totalItems = computed(() => materials.value.length)
const totalBomValue = computed(() => projectStore.currentProject?.totalBomValue ?? null)
const overallFulfillment = computed(() => {
  const project = projectStore.currentProject
  return project === null ? null : Math.round(project.fulfillmentPercent)
})

const MAX_UNFILLED_LINE_PERCENT = 99

function lineFulfillmentLabel(item: BomItem): string {
  const rounded = Math.round(item.fulfillmentPercent)
  const displayed = item.isFulfilled ? rounded : Math.min(rounded, MAX_UNFILLED_LINE_PERCENT)
  return `${displayed}%`
}

const RING_RADIUS = 16
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS

function ringOffset(percent: number): number {
  return RING_CIRCUMFERENCE * (1 - percent / 100)
}

// Maps fulfillment percent to a color tier: emerald (done), amber (partial), red (empty)
function fulfillmentColor(percent: number): 'emerald' | 'amber' | 'red' {
  if (percent >= 100) return 'emerald'
  if (percent > 0) return 'amber'
  return 'red'
}

const BAR_CLASS: Record<string, string> = { emerald: 'bg-emerald-500/70', amber: 'bg-amber-500/70', red: 'bg-red-500/70' }
const TEXT_CLASS: Record<string, string> = { emerald: 'text-emerald-400', amber: 'text-amber-400', red: 'text-red-400' }

function progressBarClass(percent: number): string {
  return BAR_CLASS[fulfillmentColor(percent)]
}

function fulfillmentTextClass(percent: number): string {
  return TEXT_CLASS[fulfillmentColor(percent)]
}

function percentTextClass(percent: number): string {
  if (percent >= 100) return 'text-emerald-400'
  if (percent > 0) return 'text-slate-500'
  return 'text-red-400'
}

function ringGlowClass(percent: number): string {
  return percent >= 100 ? 'ring-glow-emerald' : 'ring-glow-amber'
}

function ringStrokeColor(percent: number): string {
  return percent >= 100 ? CHART_COLORS.profit : CHART_COLORS.warning
}
</script>

<template>
  <!-- Materials to Source -->
  <div id="sourcing-materials" class="mb-6 scroll-mt-16">
    <div class="flex items-center justify-between gap-3 mb-3">
      <div class="flex flex-wrap items-center gap-3">
        <h2 class="text-sm font-semibold text-slate-200 uppercase tracking-wider">
          {{ t('groupIndustry.bom.materialsToSource') }}
        </h2>
        <SafetyMarginBadge />
      </div>
      <MultibuyBridgeActions :lines="multibuyLines" :show-copy="false" />
    </div>
    <div v-if="materials.length > 0" data-testid="bom-filters" class="mb-2 flex flex-wrap gap-1">
      <button
        v-for="filter in MATERIAL_FILTERS"
        :key="filter"
        type="button"
        :data-testid="`bom-filter-${filter}`"
        :aria-pressed="materialFilter === filter"
        class="rounded-full border px-3 py-1 text-xs transition-colors"
        :class="materialFilter === filter ? 'border-cyan-500/50 bg-cyan-500/10 text-cyan-300' : 'border-slate-700 text-slate-300 hover:text-cyan-300'"
        @click="materialFilter = filter"
      >{{ t(`groupIndustry.bom.filters.${filter}`) }} · {{ filterCounts[filter] }}</button>
    </div>
    <div class="bg-slate-900/80 rounded-xl border border-slate-800 overflow-hidden">
      <SkeletonRows
        v-if="projectStore.bomLoading && materials.length === 0"
        :headers="skeletonHeaders"
        :count="knownMaterialCount"
        compact
        :label="t('common.status.loading')"
      />

      <!-- Table -->
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800/50">
              <th class="text-left py-2.5 px-6 w-8"></th>
              <th class="text-left py-2.5 px-3">{{ t('groupIndustry.bom.item') }}</th>
              <th class="text-right py-2.5 px-3">{{ t('groupIndustry.bom.required') }}</th>
              <th class="text-right py-2.5 px-3">{{ t('groupIndustry.bom.fulfilled') }}</th>
              <th class="text-right py-2.5 px-3">{{ t('groupIndustry.bom.remaining') }}</th>
              <th class="text-left py-2.5 px-3 w-36">{{ t('groupIndustry.bom.progress') }}</th>
              <th class="text-left py-2.5 px-3">{{ t('groupIndustry.bom.statusColumn') }}</th>
              <th class="text-left py-2.5 px-3">{{ isSoloProject ? '' : t('groupIndustry.reservation.reservedBy') }}</th>
              <th class="text-right py-2.5 px-6">
                <div class="flex items-center justify-end gap-1">
                  {{ t('groupIndustry.bom.remainingEstCost') }}
                  <svg class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </div>
                <div class="text-xs text-slate-500 font-normal normal-case tracking-normal mt-0.5">{{ t('groupIndustry.bom.priceBasisHint') }}</div>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-800/30">
            <template v-for="item in visibleMaterials" :key="item.id">
            <tr
              :data-testid="`bom-row-${item.id}`"
              class="hover:bg-slate-800/30"
            >
              <td class="py-2.5 px-6">
                <div class="w-7 h-7 rounded bg-slate-800 border border-slate-700 overflow-hidden">
                  <img
                    loading="lazy"
                    decoding="async"
                    :src="getTypeIconUrl(item.typeId, 32)"
                    :alt="item.typeName"
                    class="w-full h-full"
                    @error="onImageError"
                  />
                </div>
              </td>

              <td class="py-2.5 px-3 max-w-[16rem]">
                <span class="flex items-center gap-1.5 min-w-0">
                  <button
                    type="button"
                    :data-testid="`bom-row-toggle-${item.id}`"
                    :aria-expanded="expandedItemIds.has(item.id)"
                    :title="item.typeName"
                    class="flex min-w-0 items-center gap-1.5 text-left"
                    @click="toggleDetail(item.id)"
                  >
                    <svg class="h-3 w-3 flex-none text-slate-500 transition-transform" :class="{ 'rotate-90': expandedItemIds.has(item.id) }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                    <span class="truncate text-slate-200">{{ item.typeName }}</span>
                  </button>
                  <OpenInGameButton type="market" :target-id="item.typeId" />
                </span>
              </td>

              <td :data-testid="`bom-required-${item.id}`" class="py-2.5 px-3 text-right font-mono text-slate-300 whitespace-nowrap" style="font-variant-numeric: tabular-nums;">
                {{ formatNumber(item.requiredQuantity - item.safetyMarginQuantity, 0) }}<span
                  v-if="item.safetyMarginQuantity > 0"
                  :data-testid="`bom-safety-margin-${item.id}`"
                  class="ml-1.5 text-xs font-sans text-cyan-400"
                  :title="t('groupIndustry.safetyMargin.lineTitle', { required: formatNumber(item.requiredQuantity - item.safetyMarginQuantity, 0), total: formatNumber(item.requiredQuantity, 0) })"
                >{{ t('groupIndustry.safetyMargin.line', { quantity: formatNumber(item.safetyMarginQuantity, 0) }) }}</span>
              </td>

              <td data-testid="fulfilled-quantity" class="py-2.5 px-3 text-right font-mono whitespace-nowrap" :class="fulfillmentTextClass(item.fulfillmentPercent)" style="font-variant-numeric: tabular-nums;">
                <template v-if="item.containerStockState === 'unknown'">≥ </template>{{ formatNumber(item.fulfilledQuantity, 0) }}
                <span
                  v-if="item.containerStockState === 'unknown'"
                  data-testid="container-stock-unknown"
                  class="ml-1 text-xs font-sans text-amber-400"
                  :title="t('groupIndustry.bom.containerStockUnknown')"
                >{{ t('groupIndustry.container.statuses.unknown') }}</span>
              </td>

              <td data-testid="remaining-quantity" class="py-2.5 px-3 text-right font-mono" :class="fulfillmentTextClass(item.fulfillmentPercent)" style="font-variant-numeric: tabular-nums;">
                <template v-if="item.containerStockState === 'unknown' && item.remainingQuantity > 0">≤ </template>{{ formatNumber(item.remainingQuantity, 0) }}
              </td>

              <td class="py-2.5 px-3">
                <div class="flex items-center gap-2">
                  <div class="flex-1 h-1.5 bg-slate-700 rounded-full overflow-hidden">
                    <div
                      class="h-full rounded-full"
                      :class="progressBarClass(item.fulfillmentPercent)"
                      :style="{ width: Math.min(item.fulfillmentPercent, 100) + '%' }"
                    ></div>
                  </div>
                  <span data-testid="line-fulfillment-percent" class="text-xs font-mono min-w-8 shrink-0 text-right whitespace-nowrap" :class="percentTextClass(item.fulfillmentPercent)">
                    {{ lineFulfillmentLabel(item) }}
                  </span>
                  <svg
                    v-if="item.isFulfilled"
                    class="w-3 h-3 text-slate-500 inline ml-1"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24"
                  >
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                  </svg>
                </div>
              </td>

              <td class="py-2.5 px-3 whitespace-nowrap">
                <span
                  :data-testid="`bom-row-status-${item.id}`"
                  class="rounded border px-1.5 py-0.5 text-xs uppercase tracking-wider"
                  :class="STATUS_CLASS[statusOf(item)]"
                >{{ t(`groupIndustry.bom.status.${statusOf(item)}`) }}</span>
              </td>

              <td class="py-2.5 px-3 whitespace-nowrap">
                <LineReservation :item="item" @contribute="emit('contribute', $event)" />
              </td>

              <td class="py-2.5 px-6 text-right font-mono text-slate-400 max-w-[10rem]" style="font-variant-numeric: tabular-nums;">
                {{ formatIsk(remainingCost(item), 1) }}
                <div v-if="remainingCost(item) !== null"><PriceSourceBadge :source="item.estimatedPriceSource" /></div>
              </td>
            </tr>
            <tr v-if="expandedItemIds.has(item.id)" :data-testid="`bom-row-detail-${item.id}`" class="bg-cyan-500/5">
              <td></td>
              <td colspan="7" class="px-3 pb-3 pt-1 text-xs">
                <ContainerLineStatus v-if="verificationMap.has(item.id)" :verification="verificationMap.get(item.id)!" />
                <ContainerLineStations v-if="verificationMap.has(item.id)" :verification="verificationMap.get(item.id)!" :quantities="stationQuantitiesOf(item.typeId)" />
                <UnclaimedStockBadge :item="item" />
                <span
                  v-if="item.purchasedQuantity !== undefined"
                  data-testid="purchased-quantity"
                  class="mt-1 block text-xs text-slate-500"
                >{{ t('groupIndustry.bom.purchasedQuantity', { quantity: formatNumber(item.purchasedQuantity, 0) }) }}</span>
                <LinePurchases :item="item" class="mt-1" @contribute="emit('contribute', $event)" />
              </td>
            </tr>
            </template>
            <tr v-if="foldedCoveredCount > 0" data-testid="bom-covered-fold" class="bg-emerald-500/5">
              <td colspan="8" class="px-6 py-2.5 text-xs text-emerald-400">
                {{ t('groupIndustry.sourcingDone.summary', { count: foldedCoveredCount }, foldedCoveredCount) }}
                <button type="button" data-testid="bom-covered-show" class="ml-2 rounded-lg border border-slate-600 px-3 py-1 text-xs text-slate-300 hover:bg-slate-700/40" @click="materialFilter = 'all'">{{ t('groupIndustry.bom.showCovered') }}</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Footer Summary -->
  <div class="bg-slate-900/80 rounded-xl border border-slate-800 p-5 mb-6">
    <div class="flex items-center justify-between">
      <div class="flex items-center gap-6">
        <div>
          <p class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('groupIndustry.bom.totalItems') }}</p>
          <p class="text-lg font-mono font-semibold text-slate-200" style="font-variant-numeric: tabular-nums;">{{ totalItems }}</p>
        </div>
        <div class="w-px h-8 bg-slate-800"></div>
        <div>
          <p class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('groupIndustry.bom.totalEstCost') }}</p>
          <p class="text-lg font-mono font-semibold text-slate-200" style="font-variant-numeric: tabular-nums;"><IskAmount :value="totalBomValue" /></p>
        </div>
        <div class="w-px h-8 bg-slate-800"></div>
        <div>
          <p class="text-xs text-slate-500 uppercase tracking-wider mb-1">{{ t('groupIndustry.bom.overallFulfillment') }}</p>
          <UnknownValue v-if="overallFulfillment === null" />
          <div v-else class="flex items-center gap-3">
            <!-- Ring chart -->
            <div class="relative w-10 h-10 flex-shrink-0" :class="ringGlowClass(overallFulfillment)">
              <svg viewBox="0 0 40 40" class="w-10 h-10" style="transform: rotate(-90deg)">
                <circle cx="20" cy="20" :r="RING_RADIUS" fill="none" stroke="rgb(30 41 59)" stroke-width="4" />
                <circle
                  cx="20" cy="20" :r="RING_RADIUS" fill="none"
                  :stroke="ringStrokeColor(overallFulfillment)"
                  stroke-width="4" stroke-linecap="round"
                  :stroke-dasharray="RING_CIRCUMFERENCE"
                  :stroke-dashoffset="ringOffset(overallFulfillment)"
                />
              </svg>
              <div class="absolute inset-0 flex items-center justify-center">
                <span class="text-[9px] font-mono font-bold" :class="fulfillmentTextClass(overallFulfillment)">
                  {{ overallFulfillment }}%
                </span>
              </div>
            </div>
            <p class="text-lg font-mono font-semibold" :class="fulfillmentTextClass(overallFulfillment)" style="font-variant-numeric: tabular-nums;">
              {{ overallFulfillment }}%
            </p>
          </div>
        </div>
      </div>
    </div>
    <p class="text-xs text-slate-500 mt-3">
      {{ t('groupIndustry.bom.pricesNote') }}
    </p>
  </div>
</template>

<style scoped>
.ring-glow-amber { filter: drop-shadow(0 0 6px rgba(251,191,36,0.15)); }
.ring-glow-emerald { filter: drop-shadow(0 0 6px rgba(52,211,153,0.15)); }
</style>
