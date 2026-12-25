<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'

export interface NetWorthFigures {
  characterCount: number
  inventoryCharactersSynced: number
  inventoryCharactersNeverSynced: number
  inventoryValue: number
  inventoryUnpricedTypeCount: number
  sellOrdersValue: number
  buyOrdersValue: number
}

const ASSETS_LINK = '/assets'
const UNKNOWN_AMOUNT = '—'

const props = defineProps<{
  walletTotal: number | null
  unknownBalanceCount: number
  walletsLoading: boolean
  walletsFailed: boolean
  netWorth: NetWorthFigures | null
  netWorthLoading: boolean
  netWorthFailed: boolean
}>()

const emit = defineEmits<{
  retryWallets: []
  retryNetWorth: []
}>()

const { t } = useI18n()
const { formatIsk } = useFormatters()

interface NetWorthLine {
  id: 'wallets' | 'inventory' | 'sell-orders' | 'buy-orders'
  label: string
  amount: number | null
  dotClass: string
}

const isLoading = computed(() => props.walletsLoading || props.netWorthLoading)

const inventoryIsKnown = computed(() => {
  const figures = props.netWorth
  if (figures === null) return false
  return figures.characterCount === 0 || figures.inventoryCharactersSynced > 0
})

const lines = computed<NetWorthLine[]>(() => {
  const figures = props.netWorth
  return [
    {
      id: 'wallets',
      label: t('dashboard.kpi.lineWallets'),
      amount: props.walletsFailed ? null : props.walletTotal,
      dotClass: 'bg-amber-400',
    },
    {
      id: 'inventory',
      label: t('dashboard.kpi.lineInventory'),
      amount: figures !== null && inventoryIsKnown.value ? figures.inventoryValue : null,
      dotClass: 'bg-emerald-400',
    },
    {
      id: 'sell-orders',
      label: t('dashboard.kpi.lineSellOrders'),
      amount: figures === null ? null : figures.sellOrdersValue,
      dotClass: 'bg-blue-400',
    },
    {
      id: 'buy-orders',
      label: t('dashboard.kpi.lineBuyOrders'),
      amount: figures === null ? null : figures.buyOrdersValue,
      dotClass: 'bg-violet-400',
    },
  ]
})

const knownLines = computed(() => lines.value.filter((line): line is NetWorthLine & { amount: number } => line.amount !== null))
const total = computed(() => knownLines.value.reduce((sum, line) => sum + line.amount, 0))
const barSegments = computed(() => knownLines.value.filter(line => line.amount > 0))

const inventoryNeverSyncedCount = computed(() => (props.netWorth === null ? 0 : props.netWorth.inventoryCharactersNeverSynced))
const unpricedTypeCount = computed(() => (props.netWorth === null ? 0 : props.netWorth.inventoryUnpricedTypeCount))
const showsInventorySyncProgress = computed(() => props.netWorth !== null && props.netWorth.characterCount > 0 && props.netWorth.inventoryCharactersNeverSynced > 0)

const partialMessages = computed(() => {
  const messages: string[] = []
  if (props.unknownBalanceCount > 0) messages.push(t('dashboard.kpi.partialTotal', props.unknownBalanceCount))
  if (inventoryNeverSyncedCount.value > 0) messages.push(t('dashboard.kpi.partialInventoryNeverSynced', inventoryNeverSyncedCount.value))
  if (unpricedTypeCount.value > 0) messages.push(t('dashboard.kpi.partialUnpricedTypes'))
  if (props.walletsFailed || props.netWorthFailed) messages.push(t('dashboard.kpi.partialSourceUnavailable'))
  return messages
})

function segmentWidth(amount: number): string {
  return `${(amount / total.value) * 100}%`
}

function amountText(line: NetWorthLine): string {
  return line.amount === null ? UNKNOWN_AMOUNT : formatIsk(line.amount)
}
</script>

<template>
  <div data-testid="net-worth-card" class="bg-slate-900 rounded-2xl p-6 border border-slate-800 hover:border-emerald-500/30 transition-colors group">
    <div class="flex items-center justify-between mb-4">
      <div class="w-12 h-12 rounded-xl bg-emerald-500/20 flex items-center justify-center">
        <svg class="w-6 h-6 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
        </svg>
      </div>
      <span class="text-xs text-slate-500 uppercase tracking-wider">{{ t('dashboard.kpi.netWorth') }}</span>
    </div>

    <p v-if="isLoading" class="text-4xl font-bold text-slate-100 mb-1">
      <LoadingSpinner size="sm" />
    </p>
    <template v-else>
      <p data-testid="net-worth-total" class="text-4xl font-bold font-mono text-emerald-400 mb-1">{{ formatIsk(total) }}</p>
      <p class="text-sm text-slate-500">{{ t('dashboard.kpi.netWorthSubtitle') }}</p>

      <ErrorBanner v-if="walletsFailed" data-testid="dashboard-wallet-error" class="mt-3" :message="t('dashboard.walletLoadError')">
        <template #action>
          <button type="button" class="btn-secondary px-3 py-1 text-xs" @click="emit('retryWallets')">{{ t('common.actions.retry') }}</button>
        </template>
      </ErrorBanner>
      <ErrorBanner v-if="netWorthFailed" data-testid="dashboard-net-worth-error" class="mt-3" :message="t('dashboard.netWorthLoadError')">
        <template #action>
          <button type="button" class="btn-secondary px-3 py-1 text-xs" @click="emit('retryNetWorth')">{{ t('common.actions.retry') }}</button>
        </template>
      </ErrorBanner>

      <div v-if="barSegments.length > 0" data-testid="net-worth-bar" class="flex h-1.5 rounded-full overflow-hidden bg-slate-800 mt-4 mb-3" aria-hidden="true">
        <span v-for="segment in barSegments" :key="segment.id" :class="['block h-full', segment.dotClass]" :style="{ width: segmentWidth(segment.amount) }" />
      </div>

      <ul class="mt-3 space-y-1.5">
        <li
          v-for="line in lines"
          :key="line.id"
          :data-testid="`net-worth-line-${line.id}`"
          class="flex items-center gap-2 text-xs text-slate-400"
        >
          <span :class="['w-2 h-2 rounded-sm shrink-0', line.dotClass]" aria-hidden="true" />
          <span class="min-w-0 truncate">{{ line.label }}</span>
          <template v-if="line.id === 'inventory' && netWorth !== null && showsInventorySyncProgress">
            <span class="font-mono text-slate-500">{{ netWorth.inventoryCharactersSynced }}/{{ netWorth.characterCount }}</span>
            <RouterLink data-testid="net-worth-inventory-sync-link" :to="ASSETS_LINK" class="text-cyan-400 hover:text-cyan-300">{{ t('dashboard.kpi.syncInventory') }}</RouterLink>
          </template>
          <span v-if="line.id === 'inventory' && unpricedTypeCount > 0" class="text-amber-500/80">{{ t('dashboard.kpi.inventoryUnpriced', unpricedTypeCount) }}</span>
          <span :class="['ml-auto font-mono', line.amount === null ? 'text-amber-500/80' : 'text-slate-200']">{{ amountText(line) }}</span>
        </li>
      </ul>

      <p v-for="message in partialMessages" :key="message" data-testid="net-worth-partial" class="text-xs text-amber-500/80 mt-1">{{ message }}</p>
    </template>
  </div>
</template>
