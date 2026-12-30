import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { PLANETARY_COLONIES_ENDPOINT, PLANETARY_SLOTS_ENDPOINT, PLANETARY_STATS_ENDPOINT } from '@/services/keptEndpoints'
import type { ProjectSellOrder } from '@/stores/group-industry/types'

// ========== Types ==========

export interface PinContent {
  typeId: number
  typeName: string | null
  amount: number
  volume: number | null
}

export interface SchematicIO {
  typeId: number
  typeName: string | null
  quantity: number
}

export interface PlanetaryRevenueContributor {
  characterId: number
  characterName: string
  value: number
}

export interface PlanetaryRevenueDay {
  date: string
  amount: number
}

export interface PlanetaryRevenueTier {
  tier: string
  realisedIsk: number
  change: number | null
  daily: PlanetaryRevenueDay[]
  contributors: PlanetaryRevenueContributor[]
}

export interface PlanetaryRevenueToFix {
  characterId: number
  characterName: string
  planetId: number
  planetName: string | null
  solarSystemName: string | null
}

export type PlanetaryWalletStatus = 'never_read' | 'no_token' | 'missing_scope' | 'invalid_auth'

export interface PlanetaryRevenueUnsyncedWallet {
  characterId: number
  characterName: string
  status: PlanetaryWalletStatus
}

export interface PlanetarySellOrders {
  orders: ProjectSellOrder[]
  charactersToReconnect: string[]
  syncedAt: string | null
}

export interface PlanetaryRevenue {
  periodEnd: string
  days: number
  tiers: PlanetaryRevenueTier[]
  realisedIsk: number
  realisedChange: number | null
  realisedDaily: PlanetaryRevenueDay[]
  realisedContributors: PlanetaryRevenueContributor[]
  estimate: {
    dailyIsk: number
    periodIsk: number
    contributors: PlanetaryRevenueContributor[]
    source: string
    followedTemplateName: string | null
    feeRate: number | null
    unpricedTypeCount: number
  }
  toFix: PlanetaryRevenueToFix[]
  unsyncedWallets: PlanetaryRevenueUnsyncedWallet[]
  sellOrders: PlanetarySellOrders
}

export interface ExtractorYieldCurve {
  cycleSeconds: number
  yields: number[]
  totalQuantity: number
  averagePerHour: number
  suggestedDays: number | null
}

export interface ProductionProfitIfSold {
  salesIsk: number | null
  inputsIsk: number | null
  profitPerDay: number | null
  marginPercent: number | null
}

export interface ProductionProfitLine {
  typeId: number
  typeName: string | null
  tier: string
  dailyQuantity: number
  soldQuantity: number
  internal: boolean
  hubSellPrice: number | null
  salePrice: number | null
  salesIsk: number | null
  inputsIsk: number | null
  profitPerDay: number | null
  marginPercent: number | null
  valuesExtractedAtHubBuy: boolean
  jitaIsk: number | null
  ifSold: ProductionProfitIfSold | null
}

export interface PlanetaryProductionProfit {
  hub: { structureId: number; structureName: string; hasData: boolean }
  lines: ProductionProfitLine[]
  salesIsk: number
  inputsIsk: number
  profitPerDay: number
  unknownLineCount: number
  taxes: { days: number; perDay: number | null }
  netProfitPerDay: number
  unsyncedWallets: PlanetaryRevenueUnsyncedWallet[]
  sources: { purchase: string; sale: string; followedTemplateName: string | null }
}

export interface Pin {
  pinId: number
  typeId: number
  typeName: string | null
  pinCategory: string
  capacity: number | null
  schematicId: number | null
  schematicName: string | null
  schematicCycleTime: number | null
  schematicInputs: SchematicIO[]
  schematicOutput: SchematicIO | null
  installTime: string | null
  expiryTime: string | null
  extractorProductTypeId: number | null
  extractorProductName: string | null
  extractorCycleTime: number | null
  extractorQtyPerCycle: number | null
  extractorNumHeads: number | null
  contents: PinContent[]
  dailyOutput: number | null
  outputTier: string | null
  yieldCurve?: ExtractorYieldCurve | null
}

export interface Route {
  routeId: number
  sourcePinId: number
  destinationPinId: number
  contentTypeId: number
  contentTypeName: string | null
  contentVolume: number | null
  quantity: number
  waypoints: number[]
}

export interface FactoryProgress {
  finalProductTypeId: number
  finalProductName: string | null
  factoryCount: number
  stockedFinalProduct: number
  maxProducts: number
  remainingSeconds: number
  endsAt: string
}

export interface ExtractionBalanceAdvice {
  kind: 'deficit' | 'surplus' | 'balanced'
  heads: number | null
  factories: number | null
}

export interface ExtractionBalanceRow {
  typeId: number
  typeName: string | null
  extractedPerDay: number | null
  demandedPerDay: number
  balancePerDay: number | null
  runRate: number | null
  factoryCount: number
  headCount: number | null
  advice: ExtractionBalanceAdvice | null
}

export interface Colony {
  id: string
  characterId: number
  characterName: string
  planetId: number
  planetName: string | null
  planetType: string
  solarSystemId: number
  solarSystemName: string | null
  solarSystemSecurity: number | null
  upgradeLevel: number
  cpuUsed?: number | null
  cpuMax?: number | null
  powergridUsed?: number | null
  powergridMax?: number | null
  commandCenterSkillLevel?: number | null
  commandCenterUpgradable?: boolean | null
  tier: string | null
  storageFull: boolean | null
  numPins: number
  lastUpdate: string
  cachedAt: string
  extractorCount: number
  factoryCount: number
  activeExtractors: number
  nearestExpiry: string | null
  factoryProgress: FactoryProgress | null
  factoryAutonomyDays?: number | null
  factoryRefillBy?: string | null
  extractionBalance?: ExtractionBalanceRow[]
  status: 'active' | 'expiring' | 'expired' | 'idle' | 'factory'
  pins: Pin[]
  routes: Route[]
}

export interface PlanetaryInputNeedsFeed {
  typeId: number
  typeName: string | null
  emptyAt: string | null
}

export interface PlanetaryInputNeedsLaunchpad {
  colonyId: string
  pinId: number
  capacityM3?: number | null
  usedVolumeM3?: number | null
  dailyVolumeM3?: number | null
  lastViewAt?: string
  dataAgeSeconds?: number
  dataStale?: boolean
  feeds: PlanetaryInputNeedsFeed[]
}

export interface PlanetaryInputNeeds {
  launchpads: PlanetaryInputNeedsLaunchpad[]
  complete: boolean
}

export interface PlanetaryStats {
  totalColonies: number
  totalExtractors: number
  activeExtractors: number
  expiringExtractors: number
  expiredExtractors: number
  totalFactories: number
  estimatedDailyIsk: number
  nearestExpiry: string | null
  expiryThresholdMinutes?: number
}

export interface PlanetarySlotCharacter {
  characterId: number
  characterName: string
  isMain: boolean
  coloniesUsed: number
  consolidationLevel: number | null
  maxColonies: number | null
}

export interface PlanetarySlots {
  characters: PlanetarySlotCharacter[]
  totalUsed: number
  totalMax: number | null
}

export interface ProductionInput {
  typeId: number
  typeName: string | null
  dailyConsumed: number
  dailyProduced: number
  delta: number
}

export interface ProductionItem {
  typeId: number
  typeName: string | null
  dailyQuantity: number
  dailyConsumedInternally: number
  dailySellableQuantity: number
  unitPrice: number
  dailyIskValue: number
  inputs: ProductionInput[]
}

export interface ProductionTier {
  tier: string
  items: ProductionItem[]
  dailyIskValue: number
}

// ========== Store ==========

export const usePlanetaryStore = defineStore('planetary', () => {
  // State
  const colonies = ref<Colony[]>([])
  const stats = ref<PlanetaryStats | null>(null)
  const slots = ref<PlanetarySlots | null>(null)
  const production = ref<ProductionTier[]>([])
  const inputNeeds = ref<PlanetaryInputNeeds | null>(null)
  const revenue = ref<PlanetaryRevenue | null>(null)
  const productionProfit = ref<PlanetaryProductionProfit | null>(null)
  const isLoading = ref(false)
  const isSyncing = ref(false)
  const error = ref<string | null>(null)
  const lastSyncAt = ref<string | null>(null)

  // Computed
  const coloniesByCharacter = computed(() => {
    const grouped: Record<number, { characterName: string; characterId: number; colonies: Colony[] }> = {}
    for (const colony of colonies.value) {
      if (!grouped[colony.characterId]) {
        grouped[colony.characterId] = {
          characterName: colony.characterName,
          characterId: colony.characterId,
          colonies: [],
        }
      }
      grouped[colony.characterId].colonies.push(colony)
    }
    return Object.values(grouped)
  })

  const characterNameByColonyId = computed(() => new Map(colonies.value.map(colony => [colony.id, colony.characterName])))

  const expiredColonies = computed(() =>
    colonies.value.filter(c => c.status === 'expired')
  )

  const expiringColonies = computed(() =>
    colonies.value.filter(c => c.status === 'expiring')
  )

  const totalDailyIsk = computed(() =>
    production.value.reduce((sum, tier) => sum + tier.dailyIskValue, 0)
  )

  // Actions
  function showColonies(answer: Colony[]): void {
    colonies.value = answer
    if (answer.length > 0) {
      const mostRecent = answer.reduce((latest, c) =>
        c.cachedAt > latest ? c.cachedAt : latest, answer[0].cachedAt
      )
      // Only update if more recent (don't overwrite a manual sync timestamp)
      if (!lastSyncAt.value || mostRecent > lastSyncAt.value) {
        lastSyncAt.value = mostRecent
      }
    }
  }

  let lastSyncAtBeforeKept: string | null = null

  const keptColonies = useKeptAnswer<Colony[]>(showColonies, () => {
    colonies.value = []
    lastSyncAt.value = lastSyncAtBeforeKept
  })

  const keptStats = useKeptAnswer<PlanetaryStats>(
    answer => {
      stats.value = answer
    },
    () => {
      stats.value = null
    },
  )

  const keptSlots = useKeptAnswer<PlanetarySlots>(
    answer => {
      slots.value = answer
    },
    () => {
      slots.value = null
    },
  )

  const isShowingKept = computed(() =>
    keptColonies.isShowingKept.value || keptStats.isShowingKept.value || keptSlots.isShowingKept.value
  )

  function showKeptAnswer(): void {
    if (colonies.value.length === 0) {
      lastSyncAtBeforeKept = lastSyncAt.value
      keptColonies.showKept(PLANETARY_COLONIES_ENDPOINT)
    }
    if (stats.value === null) keptStats.showKept(PLANETARY_STATS_ENDPOINT)
    if (slots.value === null) keptSlots.showKept(PLANETARY_SLOTS_ENDPOINT)
  }

  async function fetchColonies(): Promise<void> {
    isLoading.value = true
    error.value = null

    try {
      await keptColonies.reread(PLANETARY_COLONIES_ENDPOINT)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement des colonies'
    } finally {
      isLoading.value = false
    }
  }

  async function fetchColonyDetail(id: string): Promise<Colony | null> {
    error.value = null

    try {
      const detail = await apiRequest<Colony>(`/planetary/${id}`)
      // Merge pins/routes into the existing colony in the list
      const idx = colonies.value.findIndex(c => c.id === id)
      if (idx !== -1) {
        colonies.value[idx] = { ...colonies.value[idx], pins: detail.pins, routes: detail.routes }
      }
      return detail
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement du detail'
      return null
    }
  }

  async function fetchStats(): Promise<void> {
    error.value = null

    try {
      await keptStats.reread(PLANETARY_STATS_ENDPOINT)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement des statistiques'
    }
  }

  async function fetchSlots(): Promise<void> {
    error.value = null

    try {
      await keptSlots.reread(PLANETARY_SLOTS_ENDPOINT)
    } catch (e) {
      slots.value = null
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement des emplacements'
    }
  }

  async function fetchInputNeeds(): Promise<void> {
    error.value = null

    try {
      const data = await apiRequest<PlanetaryInputNeeds>('/planetary/input-needs')
      inputNeeds.value = { launchpads: data.launchpads, complete: data.complete }
    } catch (e) {
      inputNeeds.value = null
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement des besoins en intrants'
    }
  }

  async function fetchRevenue(days: number): Promise<void> {
    error.value = null

    try {
      revenue.value = await apiRequest<PlanetaryRevenue>(`/planetary/revenue?days=${days}`)
    } catch (e) {
      revenue.value = null
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement des revenus'
    }
  }

  async function fetchProductionProfit(): Promise<void> {
    error.value = null

    try {
      productionProfit.value = await apiRequest<PlanetaryProductionProfit>('/planetary/production-profit')
    } catch (e) {
      productionProfit.value = null
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement du bénéfice de production'
    }
  }

  async function fetchProduction(): Promise<void> {
    error.value = null

    try {
      const data = await apiRequest<{ tiers: ProductionTier[] }>('/planetary/production')
      production.value = data.tiers
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Erreur lors du chargement de la production'
    }
  }

  async function syncColonies(): Promise<void> {
    isSyncing.value = true
    error.value = null

    try {
      trackEvent('manual_sync_requested', { sync_type: 'planetary' })
      await apiRequest('/planetary/sync', { method: 'POST', body: JSON.stringify({}) })
      // POST is async (204) - Mercure will notify when sync completes
      // isSyncing stays true until finishSync() is called by the view
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Erreur lors de la synchronisation'
      isSyncing.value = false
    }
  }

  async function finishSync(): Promise<void> {
    isSyncing.value = false
    lastSyncAt.value = new Date().toISOString()
    await Promise.all([fetchColonies(), fetchStats(), fetchSlots(), fetchProduction(), fetchInputNeeds()])
  }

  function failSync(message?: string): void {
    isSyncing.value = false
    error.value = message || 'Erreur lors de la synchronisation'
  }

  function clearError(): void {
    error.value = null
  }

  return {
    // State
    colonies,
    stats,
    slots,
    production,
    inputNeeds,
    revenue,
    productionProfit,
    isLoading,
    isSyncing,
    error,
    lastSyncAt,
    isShowingKept,

    // Computed
    coloniesByCharacter,
    characterNameByColonyId,
    expiredColonies,
    expiringColonies,
    totalDailyIsk,

    // Actions
    showKeptAnswer,
    fetchColonies,
    fetchColonyDetail,
    fetchStats,
    fetchSlots,
    fetchProduction,
    fetchInputNeeds,
    fetchRevenue,
    fetchProductionProfit,
    syncColonies,
    finishSync,
    failSync,
    clearError,
  }
})
