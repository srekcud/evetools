<script setup lang="ts">
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { useLedgerStore, type MiningEntry } from '@/stores/ledger'
import { useMiningValuationSettings } from '@/composables/useMiningValuationSettings'
import DataFreshness from '@/components/common/DataFreshness.vue'
import SyncButton from '@/components/common/SyncButton.vue'
import { MINING_SYNC_INTERVAL_SECONDS, syncedAtFreshness } from '@/utils/dataFreshness'
import ValuationSourceLabel from '@/components/mining-module/ValuationSourceLabel.vue'
import MiningRevenueGrid from '@/components/revenue/MiningRevenueGrid.vue'
import MiningStatsCards from './MiningStatsCards.vue'
import MiningEntriesTable from './MiningEntriesTable.vue'

const props = defineProps<{
  selectedDays: number
}>()

const emit = defineEmits<{
  sync: []
}>()

const { t } = useI18n()
const ledgerStore = useLedgerStore()

const { selectedStructure, selectedStructureId } = useMiningValuationSettings()

// Store data
const miningEntries = computed(() => ledgerStore.miningEntries)
const miningStats = computed(() => ledgerStore.miningStats)
const settings = computed(() => ledgerStore.settings)
const isSyncing = computed(() => ledgerStore.isSyncing)
const statsCardsLoading = computed(() => ledgerStore.isLoading && !(ledgerStore.isShowingKeptMining && miningStats.value !== null))

// Derived stats
const activeDays = computed(() => {
  const uniqueDays = new Set(miningEntries.value.map(e => e.date.split('T')[0]))
  return uniqueDays.size
})

const iskPerActiveDay = computed((): number | null => {
  if (miningStats.value === null) return null
  const totalValue = miningStats.value.totals.totalValue
  if (totalValue === null) return null
  if (activeDays.value === 0) return 0
  return totalValue / activeDays.value
})

const missingPriceTypeLabels = computed((): string[] => {
  if (ledgerStore.miningGrid === null) return []
  const typeNamesById = new Map(miningEntries.value.map(entry => [entry.typeId, entry.typeName]))
  return ledgerStore.miningGrid.missingPriceTypeIds.map(typeId => typeNamesById.get(typeId) ?? `#${typeId}`)
})

const mainSystem = computed(() => {
  const systemCounts: Record<string, { name: string; value: number }> = {}
  for (const entry of miningEntries.value) {
    if (!systemCounts[entry.solarSystemId]) {
      systemCounts[entry.solarSystemId] = { name: entry.solarSystemName, value: 0 }
    }
    systemCounts[entry.solarSystemId].value += entry.totalValue || 0
  }

  let maxSystem: { name: string | null; value: number } = { name: null, value: 0 }
  for (const sys of Object.values(systemCounts)) {
    if (sys.value > maxSystem.value) {
      maxSystem = { ...sys }
    }
  }

  if (maxSystem.name === null || miningStats.value === null) return { ...maxSystem, percent: null }
  const backendTotal = miningStats.value.totals.totalValue
  if (backendTotal === null) return { ...maxSystem, percent: null }
  return { ...maxSystem, percent: backendTotal > 0 ? (maxSystem.value / backendTotal) * 100 : 0 }
})

// Table ref for page reset
const tableRef = ref<InstanceType<typeof MiningEntriesTable> | null>(null)
const entriesSection = ref<HTMLElement | null>(null)

// Fetch mining data
async function fetchMiningData() {
  await Promise.all([
    ledgerStore.fetchMiningEntries(props.selectedDays),
    ledgerStore.fetchMiningStats(props.selectedDays),
    ledgerStore.fetchMiningGrid(props.selectedDays),
  ])
}

function showEntriesToCategorise() {
  entriesSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// Sync mining
async function syncMining() {
  const synced = await ledgerStore.syncMining(props.selectedDays).then(() => true, () => false)
  if (synced) emit('sync')
}

// Usage update
async function handleUpdateUsage(entryId: string, usage: MiningEntry['usage']) {
  const updated = await ledgerStore.updateMiningEntryUsage(entryId, usage).then(() => true, () => false)
  if (updated) await ledgerStore.fetchMiningGrid(props.selectedDays)
}

// Watch for days changes
watch(() => props.selectedDays, () => fetchMiningData())

// Reset page when entries change
watch(miningEntries, () => {
  tableRef.value?.resetPage()
})

onBeforeUnmount(() => ledgerStore.dropKeptMining())

// Initial fetch
ledgerStore.showKeptMining(props.selectedDays)
fetchMiningData()

// Expose for parent
defineExpose({
  refresh: fetchMiningData,
})
</script>

<template>
  <div class="space-y-6">
    <!-- Header with sync and structure selector -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <p class="text-slate-400">{{ t('ledger.mining.subtitle') }}</p>
        <p v-if="ledgerStore.isShowingKeptMining" data-testid="mining-refreshing" role="status" class="text-xs text-cyan-300">{{ t('ledger.mining.refreshing') }}</p>
        <DataFreshness
          class="mt-1"
          source="mining"
          :freshness="syncedAtFreshness(settings?.lastMiningSyncAt, MINING_SYNC_INTERVAL_SECONDS)"
        />
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <SyncButton :loading="isSyncing" @click="syncMining" />
      </div>
    </div>

    <!-- Stats Cards -->
    <div v-if="miningStats !== null" class="-mb-3 text-right"><ValuationSourceLabel :source="miningStats.valuationSource ?? null" /></div>
    <MiningRevenueGrid :missing-price-labels="missingPriceTypeLabels" @categorise="showEntriesToCategorise" />

    <MiningStatsCards
      :isk-per-active-day="iskPerActiveDay"
      :active-days="activeDays"
      :mining-stats="miningStats"
      :loading="statsCardsLoading"
      :main-system="mainSystem"
    />

    <!-- Entries Table -->
    <div ref="entriesSection">
      <MiningEntriesTable
        ref="tableRef"
        :entries="miningEntries"
        :selected-structure-id="selectedStructureId"
        :selected-structure-name="selectedStructure.name"
        @update-usage="handleUpdateUsage"
      />
    </div>
  </div>
</template>
