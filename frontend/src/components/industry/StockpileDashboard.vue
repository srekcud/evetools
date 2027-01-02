<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { useStockpileStore } from '@/stores/industry/stockpile'
import type { StockpileStage } from '@/stores/industry/types'
import { CHART_COLORS } from '@/utils/chartColors'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import IskAmount from '@/components/common/IskAmount.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import PriceSourceBadge from '@/components/industry/PriceSourceBadge.vue'
import StockpileColumn from '@/components/industry/StockpileColumn.vue'
import StockpileImportPanel from '@/components/industry/StockpileImportPanel.vue'
import StockpileItemsImportPanel from '@/components/industry/StockpileItemsImportPanel.vue'
import StockpileShoppingList from '@/components/industry/StockpileShoppingList.vue'
import MissingVolumeWarning from '@/components/appraisal/MissingVolumeWarning.vue'
import { missingVolumeTypeNames } from '@/components/appraisal/missingVolume'

const { t, te } = useI18n()
const stockpileStore = useStockpileStore()

const STAGE_ORDER: StockpileStage[] = ['raw_material', 'intermediate', 'component', 'final_product']

const stageNames = computed(() => ({
  raw_material: t('industry.stockpile.stages.raw_material'),
  intermediate: t('industry.stockpile.stages.intermediate'),
  component: t('industry.stockpile.stages.component'),
  final_product: t('industry.stockpile.stages.final_product'),
}))

const stageColors: Record<StockpileStage, string> = {
  raw_material: 'cyan',
  intermediate: 'blue',
  component: 'violet',
  final_product: 'amber',
}

// Health ring SVG constants
const RING_RADIUS = 24
const CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS // ~150.8

const pipelineHealth = computed((): number | null => stockpileStore.stockpileStatus?.kpis.pipelineHealth ?? null)

const dashOffset = computed(() => CIRCUMFERENCE * (1 - (pipelineHealth.value === null ? 0 : pipelineHealth.value / 100)))

const healthRingColor = computed(() => {
  if (pipelineHealth.value === null) return CHART_COLORS.neutral
  if (pipelineHealth.value >= 80) return CHART_COLORS.profit
  if (pipelineHealth.value >= 50) return CHART_COLORS.warning
  return CHART_COLORS.loss
})

const healthTextColor = computed(() => {
  if (pipelineHealth.value === null) return 'text-slate-500'
  if (pipelineHealth.value >= 80) return 'text-emerald-400'
  if (pipelineHealth.value >= 50) return 'text-amber-400'
  return 'text-red-400'
})

const kpis = computed(() => stockpileStore.stockpileStatus?.kpis)
const targetCount = computed(() => stockpileStore.stockpileStatus?.targetCount ?? 0)
const hasTargets = computed(() => targetCount.value > 0)
const priceSources = computed(() => stockpileStore.stockpileStatus?.priceSources)

const targetsMet = computed(() => {
  if (!stockpileStore.stockpileStatus) return 0
  return Object.values(stockpileStore.stockpileStatus.stages)
    .flatMap(s => s.items)
    .filter(i => i.percent >= 100).length
})

const totalTargets = computed(() => {
  if (!stockpileStore.stockpileStatus) return 0
  return Object.values(stockpileStore.stockpileStatus.stages)
    .flatMap(s => s.items).length
})

const assetsBannerMessage = computed((): string | null => {
  const status = stockpileStore.stockpileStatus
  if (!status) return null
  if (status.assetsReadState === 'never_synced') return t('industry.stockpile.assetsBanner.neverSynced')
  if (status.assetsReadState === 'stale') return t('industry.stockpile.assetsBanner.stale', { hours: status.assetsStaleAfterHours })
  return null
})

const incomingSources = computed(() => stockpileStore.stockpileStatus?.incomingSources)
const charactersToReconnect = computed(() => incomingSources.value?.charactersToReconnect ?? [])
const jobsWithUnknownOutput = computed(() => incomingSources.value?.jobsWithUnknownOutput ?? 0)

function onToggleRunningJobs(event: Event): void {
  void stockpileStore.setIncomingSources((event.target as HTMLInputElement).checked, stockpileStore.countSellOrders)
}

function onToggleSellOrders(event: Event): void {
  void stockpileStore.setIncomingSources(stockpileStore.countRunningJobs, (event.target as HTMLInputElement).checked)
}

const hasBottleneck = computed(() => kpis.value?.bottleneck != null)

const shoppingItems = computed(() =>
  stockpileStore.stockpileStatus?.shoppingList.filter(i => i.deficit > 0) ?? [],
)

const productNameByTypeId = computed(() => new Map(
  (stockpileStore.stockpileStatus?.stages.final_product.items ?? []).map(item => [item.typeId, item.typeName]),
))

function productName(typeId: number): string {
  return productNameByTypeId.value.get(typeId) ?? t('industry.stockpile.importWarnings.unknownProduct', { typeId })
}

const FALLBACK_FAILURE_REASON = 'plan_failed'

function failureReasonLabel(reason: string): string {
  const knownReason = te(`industry.stockpile.importWarnings.reason.${reason}`) ? reason : FALLBACK_FAILURE_REASON
  return t(`industry.stockpile.importWarnings.reason.${knownReason}`)
}

const missingPriceTypeNames = computed(() => {
  if (!stockpileStore.stockpileStatus) return ''
  const targets = Object.values(stockpileStore.stockpileStatus.stages).flatMap(stage => stage.items)
  return missingVolumeTypeNames(targets, stockpileStore.stockpileStatus.missingPriceTypeIds)
})

const importsWithoutPlan = computed(() => stockpileStore.stockpileStatus?.importsWithoutPlan ?? [])
const failedProducts = computed(() => stockpileStore.stockpileStatus?.failedProducts ?? [])
const hasImportWarnings = computed(() => importsWithoutPlan.value.length > 0 || failedProducts.value.length > 0)

const clearing = ref(false)
const showConfirmModal = ref(false)
const pendingAction = ref<(() => Promise<void>) | null>(null)
const confirmTitle = ref('')
const confirmMessage = ref<string | undefined>(undefined)

function requestDeleteTarget(targetId: string): void {
  confirmTitle.value = t('industry.stockpile.confirmDelete')
  confirmMessage.value = undefined
  pendingAction.value = async () => {
    await stockpileStore.deleteTarget(targetId)
  }
  showConfirmModal.value = true
}

function requestClearAll(): void {
  confirmTitle.value = t('industry.stockpile.confirmClearAll', { count: targetCount.value })
  confirmMessage.value = undefined
  pendingAction.value = async () => {
    clearing.value = true
    await stockpileStore.clearAllTargets()
    clearing.value = false
  }
  showConfirmModal.value = true
}

async function onConfirmAction(): Promise<void> {
  await pendingAction.value?.()
  showConfirmModal.value = false
  pendingAction.value = null
}

function onCancelAction(): void {
  showConfirmModal.value = false
  pendingAction.value = null
}

onMounted(async () => {
  await stockpileStore.fetchStockpileStatus()
})
</script>

<template>
  <!-- Loading state -->
  <div v-if="stockpileStore.statusLoading && !stockpileStore.stockpileStatus" class="space-y-6">
    <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
      <SkeletonRows :count="6" :columns="4" :label="t('common.actions.loading')" />
    </div>
  </div>

  <!-- Error state -->
  <div v-else-if="stockpileStore.error && !stockpileStore.stockpileStatus" class="space-y-6">
    <div class="bg-slate-900 rounded-xl border border-red-800/30 p-6 text-center">
      <p class="text-red-400 text-sm">{{ stockpileStore.error }}</p>
      <button
        class="mt-3 px-4 py-2 bg-slate-700 hover:bg-slate-600 text-slate-300 text-sm rounded-lg transition-colors"
        @click="stockpileStore.fetchStockpileStatus()"
      >
        {{ t('common.actions.retry') }}
      </button>
    </div>
  </div>

  <!-- Empty state: no targets -->
  <div v-else-if="!hasTargets && !stockpileStore.statusLoading" class="space-y-6">
    <div class="bg-slate-900 rounded-xl border border-slate-800 p-8 text-center">
      <svg class="w-12 h-12 text-slate-500 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
      </svg>
      <h3 class="text-lg font-semibold text-slate-300 mb-2">{{ t('industry.stockpile.empty.title') }}</h3>
      <p class="text-sm text-slate-500 mb-4">{{ t('industry.stockpile.empty.description') }}</p>
    </div>

    <!-- Import panel always shown to allow importing -->
    <StockpileImportPanel />
    <StockpileItemsImportPanel />
  </div>

  <!-- Full dashboard with targets -->
  <div v-else class="space-y-6">
    <!-- Page Header Card -->
    <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
      <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <svg class="w-6 h-6 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
          </svg>
          <h2 class="text-2xl font-bold text-slate-100">{{ t('industry.stockpile.title') }}</h2>
          <span class="text-xs px-2 py-0.5 rounded bg-cyan-500/20 text-cyan-400 font-medium">
            {{ targetCount }} {{ t('industry.stockpile.targets') }}
          </span>
        </div>
        <button
          class="text-xs text-slate-500 hover:text-red-400 transition-colors"
          :disabled="clearing"
          @click="requestClearAll"
        >
          {{ clearing ? t('common.actions.loading') : t('industry.stockpile.clearAll') }}
        </button>
      </div>

      <div class="px-6 py-3 border-b border-slate-800 flex flex-wrap items-center gap-x-6 gap-y-2" data-testid="stockpile-incoming-sources">
        <span class="text-xs uppercase tracking-wider text-slate-500">{{ t('industry.stockpile.incoming.title') }}</span>
        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
          <input
            type="checkbox"
            class="accent-cyan-400"
            data-testid="stockpile-count-running-jobs"
            :checked="stockpileStore.countRunningJobs"
            @change="onToggleRunningJobs"
          />
          {{ t('industry.stockpile.incoming.runningJobs') }}
        </label>
        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
          <input
            type="checkbox"
            class="accent-cyan-400"
            data-testid="stockpile-count-sell-orders"
            :checked="stockpileStore.countSellOrders"
            @change="onToggleSellOrders"
          />
          {{ t('industry.stockpile.incoming.sellOrders') }}
        </label>
      </div>
      <div
        v-if="charactersToReconnect.length > 0"
        class="px-6 py-2 border-b border-slate-800 text-xs text-amber-400"
        data-testid="stockpile-orders-to-reconnect"
      >
        {{ t('industry.stockpile.incoming.charactersToReconnect', { names: charactersToReconnect.join(', ') }) }}
      </div>
      <div
        v-if="jobsWithUnknownOutput > 0"
        class="px-6 py-2 border-b border-slate-800 text-xs text-amber-400"
        data-testid="stockpile-jobs-unknown-output"
      >
        {{ t('industry.stockpile.incoming.jobsWithUnknownOutput', { count: jobsWithUnknownOutput }) }}
      </div>

      <!-- KPI Summary Bar -->
      <div class="px-6 py-4" v-if="kpis">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <!-- KPI 1: Pipeline Health -->
          <div class="bg-slate-800 rounded-lg p-4 flex items-center gap-4">
            <div class="flex-shrink-0 relative">
              <svg viewBox="0 0 56 56" class="w-14 h-14" style="transform: rotate(-90deg)">
                <circle cx="28" cy="28" :r="RING_RADIUS" fill="none" stroke="var(--color-surface)" stroke-width="4" />
                <circle
                  cx="28" cy="28" :r="RING_RADIUS" fill="none"
                  :stroke="healthRingColor" stroke-width="4"
                  :stroke-dasharray="CIRCUMFERENCE"
                  :stroke-dashoffset="dashOffset"
                  stroke-linecap="round"
                />
              </svg>
              <div class="absolute inset-0 flex items-center justify-center">
                <span class="font-mono text-sm font-bold" :class="healthTextColor">
                  <UnknownValue v-if="pipelineHealth === null" />
                  <template v-else>{{ pipelineHealth }}%</template>
                </span>
              </div>
            </div>
            <div>
              <div class="text-xs uppercase tracking-wider text-slate-500 mb-1">
                {{ t('industry.stockpile.kpi.pipelineHealth') }}
              </div>
              <div class="text-lg font-bold" :class="healthTextColor">
                <UnknownValue v-if="pipelineHealth === null" />
                <template v-else>{{ pipelineHealth }}%</template>
              </div>
              <div class="text-xs text-slate-500">
                {{ t('industry.stockpile.kpi.targetsMet', { met: targetsMet, total: totalTargets }) }}
              </div>
            </div>
          </div>

          <!-- KPI 2: Total Invested -->
          <div class="bg-slate-800 rounded-lg p-4 flex items-center gap-4">
            <div class="w-14 h-14 rounded-lg bg-cyan-500/10 flex items-center justify-center flex-shrink-0">
              <svg class="w-7 h-7 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </div>
            <div class="min-w-0">
              <div class="text-xs uppercase tracking-wider text-slate-500 mb-1">
                {{ t('industry.stockpile.kpi.totalInvested') }}
              </div>
              <div class="text-lg font-bold text-cyan-400 font-mono"><IskAmount :value="kpis.totalInvested" /> ISK</div>
              <PriceSourceBadge :source="priceSources?.stockValue" />
              <div class="text-xs text-slate-500">{{ t('industry.stockpile.kpi.acrossStages') }}</div>
            </div>
          </div>

          <!-- KPI 3: Bottleneck -->
          <div
            class="bg-slate-800 rounded-lg p-4 flex items-center gap-4"
            :class="{ 'bottleneck-highlight': hasBottleneck }"
          >
            <div
              class="w-14 h-14 rounded-lg flex items-center justify-center flex-shrink-0"
              :class="hasBottleneck ? 'bg-red-500/10' : 'bg-emerald-500/10'"
            >
              <svg
                v-if="hasBottleneck"
                class="w-7 h-7 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4.5c-.77-.833-2.694-.833-3.464 0L3.34 16.5c-.77.833.192 2.5 1.732 2.5z" />
              </svg>
              <svg
                v-else
                class="w-7 h-7 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
              </svg>
            </div>
            <div>
              <div class="text-xs uppercase tracking-wider text-slate-500 mb-1">
                {{ t('industry.stockpile.kpi.bottleneck') }}
              </div>
              <div v-if="hasBottleneck" class="text-lg font-bold text-red-400">
                {{ kpis!.bottleneck!.typeName }}
              </div>
              <div v-if="hasBottleneck" class="text-xs text-red-400/70">
                {{ t('industry.stockpile.kpi.blocksProducts', {
                  percent: kpis!.bottleneck!.percent,
                  count: kpis!.bottleneck!.blocksProducts,
                }) }}
              </div>
              <div v-else class="text-lg font-bold text-emerald-400">
                {{ t('industry.stockpile.kpi.noBottleneck') }}
              </div>
            </div>
          </div>

          <!-- KPI 4: Est. Output -->
          <div class="bg-slate-800 rounded-lg p-4 flex items-center gap-4">
            <div class="w-14 h-14 rounded-lg bg-emerald-500/10 flex items-center justify-center flex-shrink-0">
              <svg class="w-7 h-7 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />
              </svg>
            </div>
            <div>
              <div class="text-xs uppercase tracking-wider text-slate-500 mb-1">
                {{ t('industry.stockpile.kpi.estOutput') }}
              </div>
              <div class="text-lg font-bold text-emerald-400 font-mono">
                {{ kpis!.estOutput.ready }} / {{ kpis!.estOutput.total }}
              </div>
              <div class="text-xs text-slate-500">
                {{ kpis!.estOutput.readyNames?.length > 0
                  ? kpis!.estOutput.readyNames.join(', ') + ' ' + t('industry.stockpile.kpi.buildable')
                  : t('industry.stockpile.kpi.buildable')
                }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <MissingVolumeWarning
      v-if="assetsBannerMessage !== null"
      data-testid="stockpile-assets-banner"
      :message="assetsBannerMessage"
    >
      <RouterLink :to="{ name: 'assets' }" class="text-sm text-cyan-400 hover:text-cyan-300 underline shrink-0">
        {{ t('industry.stockpile.assetsBanner.refresh') }}
      </RouterLink>
    </MissingVolumeWarning>

    <MissingVolumeWarning
      v-if="missingPriceTypeNames !== ''"
      :message="t('industry.inventionUnknown.missingPriceTypes', { types: missingPriceTypeNames })"
    />

    <div
      v-if="hasImportWarnings"
      data-testid="stockpile-import-warnings"
      class="bg-amber-500/5 rounded-xl border border-amber-500/30 px-6 py-4 space-y-3 text-sm"
    >
      <h2 class="font-semibold text-amber-400">{{ t('industry.stockpile.importWarnings.title') }}</h2>
      <div v-if="importsWithoutPlan.length > 0">
        <p class="text-slate-300">{{ t('industry.stockpile.importWarnings.withoutPlan') }}</p>
        <ul class="mt-1 list-disc list-inside text-slate-400">
          <li v-for="typeId in importsWithoutPlan" :key="typeId">{{ productName(typeId) }}</li>
        </ul>
      </div>
      <div v-if="failedProducts.length > 0">
        <p class="text-slate-300">{{ t('industry.stockpile.importWarnings.failedProducts') }}</p>
        <ul class="mt-1 list-disc list-inside text-slate-400">
          <li v-for="failed in failedProducts" :key="failed.typeId">
            {{ productName(failed.typeId) }}: <span class="text-xs text-slate-500">{{ failureReasonLabel(failed.reason) }}</span>
          </li>
        </ul>
      </div>
    </div>

    <!-- Pipeline Columns -->
    <div
      v-if="stockpileStore.stockpileStatus"
      class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5"
    >
      <StockpileColumn
        v-for="(stage, idx) in STAGE_ORDER"
        :key="stage"
        :stage="stage"
        :stage-data="stockpileStore.stockpileStatus.stages[stage]"
        :is-last-column="idx === STAGE_ORDER.length - 1"
        :stage-color="stageColors[stage]"
        :stage-name="stageNames[stage]"
        @delete-target="requestDeleteTarget"
      />
    </div>

    <!-- Import Panel -->
    <StockpileImportPanel />
    <StockpileItemsImportPanel />

    <!-- Shopping List -->
    <StockpileShoppingList
      v-if="shoppingItems.length > 0"
      :shopping-list="shoppingItems"
      :deficit-cost-source="priceSources?.deficitCost"
    />

    <!-- Confirm Modal (delete target / clear all) -->
    <ConfirmModal
      :show="showConfirmModal"
      :title="confirmTitle"
      :message="confirmMessage"
      :confirm-label="t('common.actions.delete')"
      confirm-color="red"
      icon="delete"
      @confirm="onConfirmAction"
      @cancel="onCancelAction"
    />
  </div>
</template>

<style scoped>
@keyframes bottleneck-pulse {
  0%, 100% { box-shadow: inset 0 0 0 1px rgba(248,113,113,0.15); }
  50% { box-shadow: inset 0 0 0 1px rgba(248,113,113,0.35); }
}
.bottleneck-highlight {
  animation: bottleneck-pulse 3s ease-in-out infinite;
}
</style>
