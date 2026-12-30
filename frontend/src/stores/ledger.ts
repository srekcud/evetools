import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { ledgerIndustryEndpoint, miningEntriesEndpoint, miningGridEndpoint, miningStatsEndpoint } from '@/services/keptEndpoints'
import type { ValuationSource } from '@/stores/miningValuationProfile'

// Types
export interface LedgerDashboard {
  period: {
    from: string
    to: string
    days: number
  }
  totals: {
    total: number | null
    pve: number
    mining: number | null
    industry: number
    expenses: number
    profit: number | null
  }
  industryBreakdown: {
    profit: number
    projectCount: number
    unknownProjectCount: number
  }
  pveBreakdown: {
    bounties: number
    ess: number
    missions: number
    lootSales: number
    corpProjects: number
    escalations: number
  }
  miningBreakdown: {
    sold: number | null
    corpProject: number | null
    industry: number | null
    unknown: number | null
  }
  expensesByType: Record<string, number>
  iskPerDay: number | null
  pvePercent: number | null
  miningPercent: number | null
  industryPercent: number | null
  missingPriceTypeIds: number[]
  lastSync: {
    pve: string | null
    mining: string | null
  }
  settings: {
    corpProjectAccounting: 'pve' | 'mining'
  }
  oldestEntryDate: string | null
}

export interface LedgerIndustry {
  period: {
    from: string
    to: string
    days: number
  }
  totals: {
    profit: number
    projectCount: number
    unknownProjectCount: number
    capital: number
    slotHours: number | null
    iskPerHour: number | null
    change: number | null
  }
  daily: Record<string, number>
  months: {
    month: string
    projectCount: number
    unknownProjectCount: number
    profit: number
    capital: number
    marginPercent: number | null
    slotHours: number | null
    iskPerHour: number | null
  }[]
  products: {
    typeId: number | null
    typeName: string | null
    projectCount: number
    unknownProjectCount: number
    profit: number
    capital: number
    marginPercent: number | null
  }[]
}

export interface LedgerDailyStats {
  period: {
    from: string
    to: string
    days: number
  }
  daily: {
    date: string
    total: number | null
    pve: number
    mining: number | null
    expenses: number
    profit: number | null
  }[]
  missingPriceTypeIds: number[]
}

export interface MiningEntry {
  id: string
  characterId: number
  characterName: string
  date: string
  typeId: number
  typeName: string | null
  solarSystemId: number
  solarSystemName: string
  quantity: number
  unitPrice: number | null
  totalValue: number | null
  // Compressed ore data
  compressedTypeId: number | null
  compressedTypeName: string | null
  compressedUnitPrice: number | null
  compressedEquivalentPrice: number | null // Price per raw unit based on compressed price
  // Structure prices
  structureUnitPrice: number | null
  structureCompressedUnitPrice: number | null
  structureCompressedEquivalentPrice: number | null
  rawUnitPrice: number | null
  reprocessYield: number | null
  // Reprocess value
  reprocessValue: number | null
  // Structure reprocess value
  structureReprocessValue: number | null
  usage: 'unknown' | 'sold' | 'corp_project' | 'industry'
  linkedProjectId: string | null
  linkedCorpProjectId: number | null
  unitValue: number | null
  valuationSource: ValuationSource | null
  syncedAt: string
}

export interface MiningStats {
  period: {
    from: string
    to: string
    days: number
  }
  totals: {
    totalValue: number | null
    totalQuantity: number
  }
  byUsage: Record<string, { totalValue: number | null; totalQuantity: number; missingPriceTypeIds: number[] }>
  iskPerDay: number | null
  missingPriceTypeIds: number[]
  valuationSource?: ValuationSource | null
}

export const MINING_GRID_COLUMN_IDS = ['sold', 'corp_project', 'unknown'] as const

export type MiningGridColumnId = (typeof MINING_GRID_COLUMN_IDS)[number]

export interface MiningGridContributor {
  id: number
  name: string
  value: number
}

export interface MiningGridColumn {
  value: number | null
  previous: number | null
  change: number | null
  quantity: number
  daily: Record<string, number> | null
  contributors: MiningGridContributor[] | null
}

export interface MiningGrid {
  period: { from: string; to: string; days: number }
  columns: Record<MiningGridColumnId, MiningGridColumn>
  net: {
    value: number | null
    previous: number | null
    change: number | null
    daily: Record<string, number>
    contributors: MiningGridContributor[]
  }
  missingPriceTypeIds: number[]
  corpProjectCountedInPve: boolean
}

export interface MiningDailyStats {
  period: {
    from: string
    to: string
    days: number
  }
  daily: {
    date: string
    totalValue: number | null
    totalQuantity: number
  }[]
  missingPriceTypeIds: number[]
}

export interface MiningStatsByType {
  period: {
    from: string
    to: string
    days: number
  }
  byType: {
    typeId: number
    typeName: string | null
    totalValue: number | null
    totalQuantity: number
  }[]
  valuationSource?: ValuationSource | null
}

export interface LedgerSettings {
  corpProjectAccounting: 'pve' | 'mining'
  autoSyncEnabled: boolean
  lastMiningSyncAt: string | null
  excludedTypeIds: number[]
  defaultSoldTypeIds: number[]
  updatedAt: string
}

export interface MiningSyncResult {
  status: string
  message: string
  imported: {
    entries: number
    updated: number
    pricesUpdated: number
  }
  lastSyncAt: string | null
  errors: string[]
}

export const useLedgerStore = defineStore('ledger', () => {
  // State
  const dashboard = ref<LedgerDashboard | null>(null)
  const dailyStats = ref<LedgerDailyStats | null>(null)
  const industry = ref<LedgerIndustry | null>(null)
  const miningEntries = ref<MiningEntry[]>([])
  const miningStats = ref<MiningStats | null>(null)
  const miningGrid = ref<MiningGrid | null>(null)
  const miningDailyStats = ref<MiningDailyStats | null>(null)
  const miningStatsByType = ref<MiningStatsByType | null>(null)
  const settings = ref<LedgerSettings | null>(null)

  const isLoading = ref(false)
  const isSyncing = ref(false)
  const error = ref<string | null>(null)
  const selectedDays = ref(30)

  // Computed
  const hasData = computed(() => dashboard.value !== null)
  const hasMiningData = computed(() => miningEntries.value.length > 0 || miningStats.value !== null)

  // Actions
  async function fetchDashboard(days?: number) {
    isLoading.value = true
    error.value = null

    try {
      const d = days ?? selectedDays.value
      dashboard.value = await apiRequest<LedgerDashboard>(`/ledger/dashboard?days=${d}`)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch dashboard'
    } finally {
      isLoading.value = false
    }
  }

  let latestIndustryRequest = 0

  const keptIndustry = useKeptAnswer<LedgerIndustry>(
    answer => {
      industry.value = answer
    },
    () => {
      industry.value = null
    },
  )

  async function fetchIndustry(days?: number) {
    const request = ++latestIndustryRequest
    error.value = null
    const endpoint = ledgerIndustryEndpoint(days ?? selectedDays.value)

    try {
      const report = await apiRequest<LedgerIndustry>(endpoint)
      if (request === latestIndustryRequest) {
        keptIndustry.showFresh(endpoint, report)
      }
    } catch (e) {
      if (request === latestIndustryRequest) {
        keptIndustry.discard(endpoint)
        error.value = e instanceof Error ? e.message : 'Failed to fetch industry revenue'
      }
    }
  }

  async function fetchDailyStats(days?: number) {
    error.value = null

    try {
      const d = days ?? selectedDays.value
      dailyStats.value = await apiRequest<LedgerDailyStats>(`/ledger/stats/daily?days=${d}`)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch daily stats'
    }
  }

  const keptEntries = useKeptAnswer<MiningEntry[]>(
    answer => {
      miningEntries.value = answer
    },
    () => {
      miningEntries.value = []
    },
  )

  const keptStats = useKeptAnswer<MiningStats>(
    answer => {
      miningStats.value = answer
    },
    () => {
      miningStats.value = null
    },
  )

  const keptGrid = useKeptAnswer<MiningGrid>(
    answer => {
      miningGrid.value = answer
    },
    () => {
      miningGrid.value = null
    },
  )

  async function fetchMiningEntries(days?: number, typeId?: number, usage?: string) {
    isLoading.value = true
    error.value = null

    try {
      const d = days ?? selectedDays.value
      await keptEntries.reread(miningEntriesEndpoint(d, typeId, usage))
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch mining entries'
    } finally {
      isLoading.value = false
    }
  }

  async function fetchMiningStats(days?: number) {
    error.value = null

    try {
      const d = days ?? selectedDays.value
      await keptStats.reread(miningStatsEndpoint(d))
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch mining stats'
    }
  }

  async function fetchMiningGrid(days?: number) {
    error.value = null

    try {
      const d = days ?? selectedDays.value
      await keptGrid.reread(miningGridEndpoint(d))
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch mining revenue'
    }
  }

  async function fetchMiningDailyStats(days?: number) {
    error.value = null

    try {
      const d = days ?? selectedDays.value
      miningDailyStats.value = await apiRequest<MiningDailyStats>(`/ledger/mining/stats/daily?days=${d}`)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch mining daily stats'
    }
  }

  async function fetchMiningStatsByType(days?: number) {
    error.value = null

    try {
      const d = days ?? selectedDays.value
      miningStatsByType.value = await apiRequest<MiningStatsByType>(`/ledger/mining/stats/by-type?days=${d}`)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch mining stats by type'
    }
  }

  async function fetchSettings() {
    error.value = null

    try {
      settings.value = await apiRequest<LedgerSettings>('/ledger/settings')
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch settings'
    }
  }

  async function updateSettings(updates: Partial<LedgerSettings>) {
    error.value = null

    try {
      settings.value = await apiRequest<LedgerSettings>('/ledger/settings', {
        method: 'PATCH',
        body: JSON.stringify(updates),
      })
      // Refresh dashboard after settings change
      await fetchDashboard()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to update settings'
      throw e
    }
  }

  async function updateMiningEntryUsage(entryId: string, usage: MiningEntry['usage'], linkedProjectId?: string | null, linkedCorpProjectId?: number | null) {
    error.value = null

    try {
      const body: Record<string, unknown> = { usage }
      if (linkedProjectId !== undefined) body.linkedProjectId = linkedProjectId
      if (linkedCorpProjectId !== undefined) body.linkedCorpProjectId = linkedCorpProjectId

      const updated = await apiRequest<MiningEntry>(`/ledger/mining/entries/${entryId}`, {
        method: 'PATCH',
        body: JSON.stringify(body),
      })

      // Update local state - use splice to trigger Vue reactivity
      const index = miningEntries.value.findIndex(e => e.id === entryId)
      if (index !== -1) {
        miningEntries.value.splice(index, 1, updated)
      }

      return updated
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to update entry'
      throw e
    }
  }

  async function syncMining(days: number) {
    isSyncing.value = true
    error.value = null

    try {
      trackEvent('manual_sync_requested', { sync_type: 'mining' })
      const result = await apiRequest<MiningSyncResult>('/ledger/mining/sync', {
        method: 'POST',
        body: JSON.stringify({}),
      })

      // Refresh data after sync
      await Promise.all([
        fetchDashboard(days),
        fetchMiningStats(days),
        fetchMiningGrid(days),
        fetchMiningEntries(days),
      ])

      return result
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to sync mining data'
      throw e
    } finally {
      isSyncing.value = false
    }
  }

  function setSelectedDays(days: number) {
    selectedDays.value = days
  }

  const isShowingKeptMining = computed(() =>
    keptEntries.isShowingKept.value || keptStats.isShowingKept.value || keptGrid.isShowingKept.value
  )

  function showKeptMining(days: number): void {
    if (miningEntries.value.length === 0) keptEntries.showKept(miningEntriesEndpoint(days))
    if (miningStats.value === null) keptStats.showKept(miningStatsEndpoint(days))
    if (miningGrid.value === null) keptGrid.showKept(miningGridEndpoint(days))
  }

  function dropKeptMining(): void {
    if (keptEntries.isShowingKept.value) {
      miningEntries.value = []
      keptEntries.dismiss()
    }
    if (keptStats.isShowingKept.value) {
      miningStats.value = null
      keptStats.dismiss()
    }
    if (keptGrid.isShowingKept.value) {
      miningGrid.value = null
      keptGrid.dismiss()
    }
  }

  function showKeptIndustry(days: number): void {
    if (industry.value === null) keptIndustry.showKept(ledgerIndustryEndpoint(days), report => report.months.length > 0)
  }

  function dropKeptIndustry(): void {
    if (keptIndustry.isShowingKept.value) {
      industry.value = null
      keptIndustry.dismiss()
    }
  }

  function clearError() {
    error.value = null
  }

  return {
    // State
    dashboard,
    dailyStats,
    industry,
    miningEntries,
    miningStats,
    miningGrid,
    miningDailyStats,
    miningStatsByType,
    settings,
    isLoading,
    isSyncing,
    error,
    selectedDays,
    isShowingKeptMining,
    isShowingKeptIndustry: keptIndustry.isShowingKept,

    // Computed
    hasData,
    hasMiningData,

    // Actions
    fetchDashboard,
    fetchDailyStats,
    fetchIndustry,
    fetchMiningEntries,
    fetchMiningStats,
    fetchMiningGrid,
    fetchMiningDailyStats,
    fetchMiningStatsByType,
    fetchSettings,
    updateSettings,
    updateMiningEntryUsage,
    syncMining,
    setSelectedDays,
    clearError,
    showKeptMining,
    dropKeptMining,
    showKeptIndustry,
    dropKeptIndustry,
  }
})
