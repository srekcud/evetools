<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { authFetch, safeJsonParse } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { useFormatters } from '@/composables/useFormatters'
import { usePveExpenseScanning } from '@/composables/usePveExpenseScanning'
import { usePveTypeSettings } from '@/composables/usePveTypeSettings'
import AddExpenseDialog from '@/components/ledger/pve/AddExpenseDialog.vue'
import AddLootSaleDialog from '@/components/ledger/pve/AddLootSaleDialog.vue'
import TypeConfigDialog from '@/components/ledger/pve/TypeConfigDialog.vue'
import ContractScanDialog from '@/components/ledger/pve/ContractScanDialog.vue'
import LootSaleScanDialog from '@/components/ledger/pve/LootSaleScanDialog.vue'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import DataFreshness from '@/components/common/DataFreshness.vue'
import SyncButton from '@/components/common/SyncButton.vue'
import { PVE_SYNC_INTERVAL_SECONDS, syncedAtFreshness } from '@/utils/dataFreshness'
import PveRevenueGrid from '@/components/revenue/PveRevenueGrid.vue'
import type { PveData, Expense } from '@/types/pve'

const props = defineProps<{
  selectedDays: number
}>()

const emit = defineEmits<{
  sync: []
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const { formatIskFull, formatDate, formatDateTime } = useFormatters()

// Template refs for child components
const addExpenseDialogRef = ref<InstanceType<typeof AddExpenseDialog> | null>(null)
const addLootSaleDialogRef = ref<InstanceType<typeof AddLootSaleDialog> | null>(null)

// Core state
const pveData = ref<PveData | null>(null)
const expenses = ref<Expense[]>([])
const isLoading = ref(false)
const isSyncing = ref(false)
const error = ref('')
const expensesLoadFailed = ref(false)
const syncWarning = ref('')

// Dialog visibility
const showAddForm = ref(false)
const showAddLootSaleForm = ref(false)
const showAmmoConfig = ref(false)
const showLootConfig = ref(false)

// Submitting states
const isSubmitting = ref(false)
const isSubmittingLootSale = ref(false)

interface PendingDeletion {
  kind: 'lootSale' | 'expense'
  id: string
  description: string
}

const pendingDeletion = ref<PendingDeletion | null>(null)
const isDeleting = ref(false)

function askDeletion(kind: PendingDeletion['kind'], id: string, description: string): void {
  pendingDeletion.value = { kind, id, description }
}

function cancelDeletion(): void {
  pendingDeletion.value = null
}

async function confirmDeletion(): Promise<void> {
  const pending = pendingDeletion.value
  if (pending === null || isDeleting.value) return
  isDeleting.value = true
  try {
    if (pending.kind === 'lootSale') await deleteLootSale(pending.id)
    else await deleteExpense(pending.id)
  } finally {
    isDeleting.value = false
    pendingDeletion.value = null
  }
}

const expenseTypes = computed(() => [
  { value: 'fuel', label: 'Fuel' },
  { value: 'ammo', label: t('pve.expenseTypes.ammo') },
  { value: 'crab_beacon', label: 'Crab Beacon' },
  { value: 'other', label: t('pve.expenseTypes.other') },
])

// Composables
const scanning = usePveExpenseScanning(
  async () => { await Promise.all([fetchPveData(), fetchExpenses()]) },
  (message: string) => { error.value = message },
  () => { showLootConfig.value = true },
)

const scanCompletions = ref(0)
watch([scanning.isScanning, scanning.isScanningLoot], ([isScanningExpenses, isScanningLoot], [wasScanningExpenses, wasScanningLoot]) => {
  if ((wasScanningExpenses && !isScanningExpenses) || (wasScanningLoot && !isScanningLoot)) scanCompletions.value++
})
const gridRefreshToken = computed(() => [pveData.value, scanCompletions.value])

const typeSettings = usePveTypeSettings(
  (contracts: number, transactions: number) => {
    scanning.setDeclinedCounts(contracts, transactions)
  },
)

// --- Data fetching ---

async function fetchPveData() {
  isLoading.value = true
  error.value = ''

  try {
    const response = await authFetch(`/api/pve/income?days=${props.selectedDays}`, {
      headers: { 'Authorization': `Bearer ${authStore.token}` }
    })

    if (!response.ok) throw new Error('Failed to fetch PVE data')

    pveData.value = await safeJsonParse(response)
  } catch (e) {
    error.value = t('pve.errors.loadFailed')
    console.error(e)
  } finally {
    isLoading.value = false
  }
}

async function fetchExpenses() {
  expensesLoadFailed.value = false
  try {
    const response = await authFetch(`/api/pve/expenses?days=${props.selectedDays}`, {
      headers: { 'Authorization': `Bearer ${authStore.token}` }
    })

    if (!response.ok) throw new Error('Failed to fetch expenses')

    expenses.value = await safeJsonParse(response)
  } catch (e) {
    expensesLoadFailed.value = true
    error.value = t('pve.errors.expensesLoadFailed')
    console.error('Failed to fetch expenses:', e)
  }
}

// --- Sync ---

async function syncPveData() {
  isSyncing.value = true
  error.value = ''
  syncWarning.value = ''

  try {
    const response = await authFetch('/api/pve/sync', {
      method: 'POST',
      headers: {
        'Authorization': `Bearer ${authStore.token}`,
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({})
    })

    if (!response.ok) {
      const data = await safeJsonParse<{ error?: string }>(response)
      throw new Error(data.error || 'Failed to sync')
    }

    const result = await safeJsonParse<{ status: 'success' | 'partial' | 'error'; message: string }>(response)
    if (result.status === 'error') {
      error.value = result.message
      return
    }
    if (result.status === 'partial') {
      syncWarning.value = t('pve.warnings.syncPartial', { details: result.message })
    }

    await Promise.all([fetchPveData(), fetchExpenses()])
    emit('sync')
  } catch (e: unknown) {
    error.value = e instanceof Error ? e.message : t('common.errors.syncFailed')
    console.error(e)
  } finally {
    isSyncing.value = false
  }
}

// --- Expense CRUD ---

async function handleAddExpense(payload: { type: string; description: string; amount: number; date: string }) {
  isSubmitting.value = true

  try {
    const response = await authFetch('/api/pve/expenses', {
      method: 'POST',
      headers: {
        'Authorization': `Bearer ${authStore.token}`,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(payload),
    })

    if (!response.ok) throw new Error('Failed to add expense')

    addExpenseDialogRef.value?.resetForm()
    showAddForm.value = false

    await Promise.all([fetchPveData(), fetchExpenses()])
  } catch (e) {
    error.value = t('pve.errors.addExpenseFailed')
    console.error(e)
  } finally {
    isSubmitting.value = false
  }
}

async function deleteExpense(id: string) {
  try {
    const response = await authFetch(`/api/pve/expenses/${id}`, {
      method: 'DELETE',
      headers: {
        'Authorization': `Bearer ${authStore.token}`,
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({})
    })

    if (!response.ok) throw new Error('Failed to delete expense')

    await Promise.all([fetchPveData(), fetchExpenses()])
  } catch (e) {
    error.value = t('common.errors.deleteFailed')
    console.error(e)
  }
}

function getExpenseTypeLabel(type: string): string {
  return expenseTypes.value.find(et => et.value === type)?.label || type
}

function getExpenseTypeColor(type: string): string {
  switch (type) {
    case 'fuel': return 'bg-orange-500/20 text-orange-400'
    case 'ammo': return 'bg-red-500/20 text-red-400'
    case 'crab_beacon': return 'bg-purple-500/20 text-purple-400'
    default: return 'bg-slate-500/20 text-slate-400'
  }
}

// --- Loot sale CRUD ---

async function handleAddLootSale(payload: { description: string; amount: number; date: string }) {
  isSubmittingLootSale.value = true

  try {
    const response = await authFetch('/api/pve/loot-sales', {
      method: 'POST',
      headers: {
        'Authorization': `Bearer ${authStore.token}`,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(payload),
    })

    if (!response.ok) throw new Error('Failed to add loot sale')

    addLootSaleDialogRef.value?.resetForm()
    showAddLootSaleForm.value = false

    await fetchPveData()
  } catch (e) {
    error.value = t('pve.errors.addLootSaleFailed')
    console.error(e)
  } finally {
    isSubmittingLootSale.value = false
  }
}

async function deleteLootSale(id: string) {
  try {
    const response = await authFetch(`/api/pve/loot-sales/${id}`, {
      method: 'DELETE',
      headers: {
        'Authorization': `Bearer ${authStore.token}`,
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({})
    })

    if (!response.ok) throw new Error('Failed to delete loot sale')

    await fetchPveData()
  } catch (e) {
    error.value = t('common.errors.deleteFailed')
    console.error(e)
  }
}

// Watch for days change
watch(() => props.selectedDays, () => {
  fetchPveData()
  fetchExpenses()
})

onMounted(() => {
  fetchPveData()
  fetchExpenses()
  typeSettings.fetchSettings()
})

// Expose for parent
defineExpose({
  refresh: () => Promise.all([fetchPveData(), fetchExpenses()])
})
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <p class="text-slate-400">{{ t('pve.subtitle') }}</p>
        <DataFreshness
          class="mt-1"
          source="pve"
          :freshness="syncedAtFreshness(pveData?.lastSyncAt, PVE_SYNC_INTERVAL_SECONDS)"
        />
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <button
          type="button"
          @click="showAmmoConfig = true"
          class="btn-secondary p-2"
          :aria-label="t('pve.configAmmo')"
          :title="t('pve.configAmmo')"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
          </svg>
        </button>
        <SyncButton :loading="isSyncing" :title="t('pve.syncTooltip')" @click="syncPveData" />
        <button
          type="button"
          @click="scanning.scanContracts(selectedDays)"
          :disabled="scanning.isScanning.value"
          class="px-4 py-2 btn-secondary text-sm flex items-center gap-2"
        >
          <svg v-if="scanning.isScanning.value" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
          </svg>
          <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
          </svg>
          {{ scanning.isScanning.value ? t('pve.scanning') : t('pve.scanPurchases') }}
        </button>
        <button
          type="button"
          @click="showAddForm = true"
          class="px-4 py-2 btn-primary text-sm flex items-center gap-2"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
          </svg>
          {{ t('pve.addExpense') }}
        </button>
      </div>
    </div>

    <!-- Error -->
    <ErrorBanner v-if="error" :message="error" dismissible @dismiss="error = ''" />

    <!-- Partial sync warning -->
    <div v-if="syncWarning" class="bg-amber-500/10 border border-amber-500/30 rounded-xl p-4 flex items-center gap-3">
      <p class="text-sm text-amber-400 flex-1">{{ syncWarning }}</p>
      <button @click="syncWarning = ''" class="p-1 hover:bg-amber-500/20 rounded-lg transition-colors text-amber-400" :aria-label="t('common.actions.close')">
        <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
    </div>

    <!-- Loading -->
    <div v-if="isLoading" class="flex flex-col items-center justify-center py-20">
      <svg class="w-10 h-10 animate-spin text-cyan-500 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
      </svg>
      <p class="text-slate-400">{{ t('common.status.loading') }}</p>
    </div>

    <template v-else-if="pveData">
      <div class="mb-8">
        <PveRevenueGrid
          :days="selectedDays"
          :never-synced="pveData.lastSyncAt === null"
          :refresh-token="gridRefreshToken"
          @sync="syncPveData"
          @scan-loot="scanning.scanLootSales(selectedDays)"
          @scan-expenses="scanning.scanContracts(selectedDays)"
        />
      </div>

      <!-- Bounties, Loot Sales, Escalations and Expenses -->
      <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-4 gap-6">
        <!-- Bounties list -->
        <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
          <div class="px-5 py-4 border-b border-slate-800">
            <h3 class="font-semibold">{{ t('pve.recentBounties') }}</h3>
            <p class="text-sm text-slate-500">{{ t('pve.npcRevenueLastDays', { days: pveData.period.days }) }}</p>
          </div>
          <div v-if="pveData.bounties.entries.length > 0" class="divide-y divide-slate-800 max-h-96 overflow-y-auto">
            <div
              v-for="entry in pveData.bounties.entries"
              :key="entry.id"
              class="px-5 py-3 flex items-center justify-between"
            >
              <div class="flex items-center gap-2">
                <span :class="[
                  'text-xs px-2 py-0.5 rounded-sm',
                  entry.refType === 'ess' ? 'bg-violet-500/20 text-violet-400' :
                  entry.refType === 'mission' ? 'bg-sky-500/20 text-sky-400' :
                  'bg-emerald-500/20 text-emerald-400'
                ]">{{ entry.refTypeLabel }}</span>
                <div>
                  <p class="text-sm text-slate-200">{{ entry.characterName }}</p>
                  <p class="text-xs text-slate-500">{{ formatDateTime(entry.date) }}</p>
                </div>
              </div>
              <span class="text-emerald-400 font-mono text-sm">+{{ formatIskFull(entry.amount) }}</span>
            </div>
          </div>
          <div v-else class="px-5 py-8 text-center text-slate-500">
            {{ t('pve.noBounties') }}
          </div>
        </div>

        <!-- Loot Sales list -->
        <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
          <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <div>
              <h3 class="font-semibold">{{ t('pve.lootSales') }}</h3>
            </div>
            <div class="flex gap-2">
              <button
                @click="showLootConfig = true"
                class="p-1.5 bg-slate-700 hover:bg-slate-600 rounded-sm text-white"
                :title="t('pve.configLootTypes')"
                :aria-label="t('pve.configLootTypes')"
              >
                <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
              </button>
              <button
                @click="scanning.scanLootSales(selectedDays)"
                :disabled="scanning.isScanningLoot.value"
                class="p-1.5 btn-warning rounded-sm disabled:opacity-50 font-normal"
                :title="t('pve.scanSales')"
                :aria-label="t('pve.scanSales')"
              >
                <svg aria-hidden="true" v-if="scanning.isScanningLoot.value" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                <svg aria-hidden="true" v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
              </button>
              <button
                v-if="scanning.declinedContractsCount.value > 0 || scanning.declinedTransactionsCount.value > 0"
                @click="scanning.resetSeenContracts()"
                class="p-1.5 bg-slate-700 hover:bg-red-600 rounded-sm text-slate-400 hover:text-white"
                :title="t('pve.resetFilter', { count: scanning.declinedContractsCount.value + scanning.declinedTransactionsCount.value })"
                :aria-label="t('pve.resetFilter', { count: scanning.declinedContractsCount.value + scanning.declinedTransactionsCount.value })"
              >
                <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
              </button>
              <button
                type="button"
                @click="showAddLootSaleForm = true"
                class="p-1.5 bg-slate-700 hover:bg-slate-600 rounded-sm text-white"
                :title="t('pve.addManually')"
                :aria-label="t('pve.addManually')"
              >
                <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
              </button>
            </div>
          </div>
          <div v-if="pveData.lootSales.entries.length > 0" class="divide-y divide-slate-800 max-h-96 overflow-y-auto">
            <div
              v-for="sale in pveData.lootSales.entries"
              :key="sale.id"
              class="px-5 py-3 flex items-center justify-between group"
            >
              <div class="flex items-center gap-3">
                <span
                  class="text-xs px-2 py-1 rounded-sm"
                  :class="sale.type === 'corp_project' ? 'bg-cyan-500/20 text-cyan-400' : 'bg-amber-500/20 text-amber-400'"
                >
                  {{ sale.type === 'corp_project' ? t('pve.project') : t('pve.lootSaleBadge') }}
                </span>
                <div>
                  <p class="text-sm text-slate-200">{{ sale.description }}</p>
                  <p class="text-xs text-slate-500">{{ formatDate(sale.date) }}</p>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <span class="text-amber-400 font-mono text-sm">+{{ formatIskFull(sale.amount) }}</span>
                <button
                  @click="askDeletion('lootSale', sale.id, sale.description)"
                  class="p-1 hover:bg-red-500/20 rounded-sm text-slate-400 hover:text-red-400 transition-colors"
                  :title="t('common.actions.delete')"
                  :aria-label="t('common.actions.delete')"
                >
                  <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>
          <div v-else class="px-5 py-8 text-center text-slate-500">
            {{ t('pve.noSales') }}
          </div>
        </div>

        <!-- Escalations list -->
        <div v-if="pveData.escalations" class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
          <div class="px-5 py-4 border-b border-slate-800">
            <h3 class="font-semibold">{{ t('pve.soldEscalations') }}</h3>
            <p class="text-sm text-slate-500">{{ t('pve.soldEscalationsDescription') }}</p>
          </div>
          <div v-if="pveData.escalations.entries.length > 0" class="divide-y divide-slate-800 max-h-96 overflow-y-auto">
            <div
              v-for="entry in pveData.escalations.entries"
              :key="entry.id"
              class="px-5 py-3 flex items-center justify-between gap-3"
            >
              <div class="min-w-0">
                <p class="truncate text-sm text-slate-200" :title="entry.description">{{ entry.description }}</p>
                <p class="text-xs text-slate-500">{{ formatDate(entry.date) }}</p>
              </div>
              <span class="shrink-0 text-emerald-400 font-mono text-sm">+{{ formatIskFull(entry.amount) }}</span>
            </div>
          </div>
          <div v-else class="px-5 py-8 text-center text-slate-500">
            {{ t('pve.noSoldEscalations') }}
          </div>
        </div>

        <!-- Expenses list -->
        <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
          <div class="px-5 py-4 border-b border-slate-800">
            <h3 class="font-semibold">{{ t('pve.expenses') }}</h3>
            <p class="text-sm text-slate-500">{{ t('pve.expensesDescription') }}</p>
          </div>
          <div v-if="expensesLoadFailed" data-testid="pve-expenses-unknown" class="px-5 py-8 text-center text-slate-500">
            <UnknownValue :reason="t('pve.errors.expensesLoadFailed')" />
            <p class="mt-2 text-xs">{{ t('pve.errors.expensesLoadFailed') }}</p>
          </div>
          <div v-else-if="expenses.length > 0" class="divide-y divide-slate-800 max-h-96 overflow-y-auto">
            <div
              v-for="expense in expenses"
              :key="expense.id"
              class="px-5 py-3 flex items-center justify-between group"
            >
              <div class="flex items-center gap-3">
                <span :class="['text-xs px-2 py-1 rounded-sm', getExpenseTypeColor(expense.type)]">
                  {{ getExpenseTypeLabel(expense.type) }}
                </span>
                <div>
                  <p class="text-sm text-slate-200">{{ expense.description }}</p>
                  <p class="text-xs text-slate-500">{{ formatDate(expense.date) }}</p>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <span class="text-red-400 font-mono text-sm">-{{ formatIskFull(expense.amount) }}</span>
                <button
                  @click="askDeletion('expense', expense.id, expense.description)"
                  class="p-1 hover:bg-red-500/20 rounded-sm text-slate-400 hover:text-red-400 transition-colors"
                  :title="t('common.actions.delete')"
                  :aria-label="t('common.actions.delete')"
                >
                  <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>
          <div v-else class="px-5 py-8 text-center text-slate-500">
            {{ t('pve.noExpenses') }}
          </div>
        </div>
      </div>
    </template>

    <ConfirmModal
      :show="pendingDeletion !== null"
      :title="pendingDeletion?.kind === 'lootSale' ? t('pve.deleteConfirm.lootSaleTitle') : t('pve.deleteConfirm.expenseTitle')"
      :subtitle="pendingDeletion?.description"
      :message="t('pve.deleteConfirm.message')"
      :confirm-label="t('common.actions.delete')"
      :is-loading="isDeleting"
      confirm-color="red"
      icon="delete"
      @confirm="confirmDeletion"
      @cancel="cancelDeletion"
    />

    <!-- Dialogs -->
    <AddExpenseDialog
      ref="addExpenseDialogRef"
      :visible="showAddForm"
      :is-submitting="isSubmitting"
      @close="showAddForm = false"
      @submit="handleAddExpense"
    />

    <AddLootSaleDialog
      ref="addLootSaleDialogRef"
      :visible="showAddLootSaleForm"
      :is-submitting="isSubmittingLootSale"
      @close="showAddLootSaleForm = false"
      @submit="handleAddLootSale"
    />

    <TypeConfigDialog
      :visible="showAmmoConfig"
      :title="t('pve.ammoConfigTitle')"
      :description="t('pve.ammoConfigDescription')"
      :search-placeholder="t('pve.searchAmmoPlaceholder')"
      accent-color="cyan"
      :configured-types="typeSettings.ammoTypes.value"
      :is-searching="typeSettings.isSearchingAmmo.value"
      :is-adding="typeSettings.isAddingAmmo.value"
      :search-results="typeSettings.ammoSearchResults.value"
      @close="showAmmoConfig = false"
      @search="typeSettings.searchAmmoTypes"
      @add="typeSettings.addAmmoType"
      @remove="typeSettings.removeAmmoType"
    />

    <TypeConfigDialog
      :visible="showLootConfig"
      :title="t('pve.lootTypesTitle')"
      :description="t('pve.lootTypesDescription')"
      :search-placeholder="t('pve.searchLootPlaceholder')"
      accent-color="amber"
      :configured-types="typeSettings.lootTypes.value"
      :is-searching="typeSettings.isSearchingLoot.value"
      :is-adding="typeSettings.isAddingLootType.value"
      :search-results="typeSettings.lootSearchResults.value"
      @close="showLootConfig = false"
      @search="typeSettings.searchLootTypes"
      @add="typeSettings.addLootType"
      @remove="typeSettings.removeLootType"
    >
      <template #empty-message>
        {{ t('pve.noLootTypeConfigured') }}
      </template>
    </TypeConfigDialog>

    <ContractScanDialog
      :visible="scanning.showScanResults.value"
      :scan-results="scanning.scanResults.value"
      :is-importing="scanning.isImporting.value"
      :expense-types="expenseTypes"
      @close="scanning.showScanResults.value = false"
      @import="scanning.importSelectedExpenses"
      @toggle-selection="scanning.toggleExpenseSelection"
      @select-all="scanning.selectAllExpenses"
      @deselect-all="scanning.deselectAllExpenses"
    />

    <LootSaleScanDialog
      :visible="scanning.showLootScanResults.value"
      :scan-results="scanning.lootScanResults.value"
      :is-importing="scanning.isImportingLoot.value"
      @close="scanning.showLootScanResults.value = false"
      @import-sale="scanning.importSingleLootSale"
      @ignore-sale="scanning.ignoreLootSale"
      @open-loot-config="showLootConfig = true"
    />
  </div>
</template>
