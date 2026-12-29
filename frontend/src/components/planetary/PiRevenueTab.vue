<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatIskShort } from '@/composables/useIskParser'
import { usePlanetaryStore } from '@/stores/planetary'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import LedgerPeriodSelector from '@/components/ledger/LedgerPeriodSelector.vue'
import { useLedgerPeriod } from '@/composables/useLedgerPeriod'
import PiRevenuePlanLine from '@/components/planetary/PiRevenuePlanLine.vue'
import RevenueLineGrid from '@/components/revenue/RevenueLineGrid.vue'
import RevenueTodoPanel from '@/components/revenue/RevenueTodoPanel.vue'
import ProjectSellOrdersCard from '@/components/group-industry/ProjectSellOrdersCard.vue'
import PiProductionProfitGrid from './PiProductionProfitGrid.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import type { RevenueTodoItem } from '@/types/revenueGrid'
import {
  ESTIMATE_NET,
  buildEstimateColumn,
  buildRealisedColumns,
  buildRealisedNet,
  groupColoniesWithoutSale,
  type PlanetaryRevenueLabels,
} from '@/utils/planetaryRevenue'

const MAXIMUM_REVENUE_DAYS = 365

const emit = defineEmits<{ 'open-planner': [] }>()
const { t } = useI18n()
const planetaryStore = usePlanetaryStore()
const plannerStore = usePlanetaryPlannerStore()

const { selectedDays, periodOptions, yearToDateDays } = useLedgerPeriod()
const requestedDays = computed(() => Math.min(selectedDays.value, MAXIMUM_REVENUE_DAYS))
const revenue = computed(() => planetaryStore.revenue)
const now = ref(Date.now())
const productionProfit = computed(() => planetaryStore.productionProfit)

const estimateProfit = computed(() => {
  const profit = productionProfit.value
  if (profit === null) return null

  const total = profit.profitPerDay * period.value.days
  return {
    amount: total < 0 ? `-${formatIskShort(-total)}` : formatIskShort(total),
    purchase: t(`pi.revenue.profit.source.${profit.sources.purchase}`),
    sale: t(`pi.revenue.profit.source.${profit.sources.sale}`),
    unknownLineCount: profit.unknownLineCount,
  }
})

const estimateSub = computed(() => {
  const estimate = revenue.value?.estimate
  if (!estimate) return ''

  const source = t(`pi.revenue.profit.source.${estimate.source}`)
  return t(estimate.feeRate === null ? 'pi.revenue.estimateSubGross' : 'pi.revenue.estimateSub', { source })
})

const labels = computed<PlanetaryRevenueLabels>(() => ({
  tier: tier => t(`pi.revenue.tiers.${tier}`),
  offMarket: t('pi.revenue.offMarket'),
  walletUnsynced: t('pi.revenue.walletUnsynced'),
  estimate: t('pi.revenue.estimateColumn'),
}))

const period = computed(() => ({ to: revenue.value?.periodEnd ?? '', days: revenue.value?.days ?? requestedDays.value }))
const realisedColumns = computed(() => (revenue.value ? buildRealisedColumns(revenue.value, labels.value) : []))
const estimateColumns = computed(() => (revenue.value ? [buildEstimateColumn(revenue.value, labels.value)] : []))
const realisedNet = computed(() => (revenue.value ? buildRealisedNet(revenue.value) : ESTIMATE_NET))

const walletTodoItems = computed<RevenueTodoItem[]>(() =>
  (revenue.value?.unsyncedWallets ?? []).map(wallet => ({
    text: t('pi.revenue.walletTodo.text', { character: wallet.characterName, reason: t(`pi.revenue.walletTodo.status.${wallet.status}`) }),
    effect: t('pi.revenue.walletTodo.effect'),
    actionLabel: t('pi.revenue.walletTodo.action'),
    to: { name: 'characters' },
  })),
)

const unsoldColoniesTodoItems = computed<RevenueTodoItem[]>(() =>
  groupColoniesWithoutSale(revenue.value?.toFix ?? []).map(group => ({
    text: t('pi.revenue.todo.text', { character: group.characterName, n: group.planetNames.length, planets: group.planetNames.join(', ') }, group.planetNames.length),
    effect: t('pi.revenue.todo.effect'),
    actionLabel: t('pi.revenue.todo.action'),
    to: { name: 'planetary' },
  })),
)

const todoItems = computed<RevenueTodoItem[]>(() => [...walletTodoItems.value, ...unsoldColoniesTodoItems.value])

watch(revenue, () => {
  now.value = Date.now()
})
onMounted(() => {
  void plannerStore.loadFollowContext()
  planetaryStore.fetchProductionProfit()
  return planetaryStore.fetchRevenue(requestedDays.value)
})
watch(requestedDays, days => planetaryStore.fetchRevenue(days))
</script>

<template>
  <div class="space-y-6" data-testid="pi-revenue-tab">
    <LedgerPeriodSelector v-model="selectedDays" :options="periodOptions" :ytd-days="yearToDateDays" :all-days="null" />

    <ErrorBanner v-if="planetaryStore.error" :message="planetaryStore.error" dismissible @dismiss="planetaryStore.clearError()" />

    <div v-if="revenue === null && planetaryStore.error === null" class="overflow-hidden rounded-xl border border-slate-800 bg-slate-900">
      <SkeletonRows :label="t('common.actions.loading')" :lead="false" />
    </div>

    <template v-else-if="revenue !== null">
      <PiRevenuePlanLine />

      <RevenueLineGrid
        :title="t('pi.revenue.realisedTitle')"
        :row-label="t('pi.revenue.rowLabel')"
        :row-sub="t('pi.revenue.rowSub')"
        :net-label="t('pi.revenue.realisedNet')"
        :columns="realisedColumns"
        :net="realisedNet"
        :period="period"
      />

      <RevenueLineGrid
        :title="t('pi.revenue.estimateTitle')"
        :row-label="t('pi.revenue.rowLabel')"
        :row-sub="estimateSub"
        :net-label="t('pi.revenue.estimateNet')"
        :columns="estimateColumns"
        :net="ESTIMATE_NET"
        :period="period"
      />

      <p v-if="revenue.estimate.unpricedTypeCount > 0" class="text-sm text-amber-300" data-testid="estimate-unpriced">
        {{ t('pi.revenue.estimateUnpriced', { n: revenue.estimate.unpricedTypeCount }, revenue.estimate.unpricedTypeCount) }}
      </p>

      <p v-if="estimateProfit !== null" class="text-sm text-slate-300" data-testid="estimate-profit" :data-incomplete="estimateProfit.unknownLineCount > 0">
        {{ t('pi.revenue.estimateProfit', { n: period.days, profit: estimateProfit.amount, purchase: estimateProfit.purchase, sale: estimateProfit.sale }) }}
        <span v-if="estimateProfit.unknownLineCount > 0" class="text-amber-300">{{ t('pi.revenue.estimateProfitUnknown', { n: estimateProfit.unknownLineCount }, estimateProfit.unknownLineCount) }}</span>
      </p>

      <ProjectSellOrdersCard
        :sell-orders="revenue.sellOrders"
        :now="now"
        :title="t('pi.revenue.sellOrders.title')"
        :empty="t('pi.revenue.sellOrders.empty')"
      />
      <PiProductionProfitGrid v-if="productionProfit !== null" :profit="productionProfit" @open-planner="emit('open-planner')" />

      <RevenueTodoPanel :items="todoItems" />
    </template>
  </div>
</template>
