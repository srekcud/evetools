import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { stockpileStatusEndpoint } from '@/services/keptEndpoints'
import type {
  StockpileTarget,
  StockpileStatus,
  StockpileImportPreview,
  StockpileImportMode,
  StockpileItemsImportResult,
  StockpileItemsRequest,
} from './types'

const COUNT_RUNNING_JOBS_STORAGE_KEY = 'evetools_stockpile_count_running_jobs'
const COUNT_SELL_ORDERS_STORAGE_KEY = 'evetools_stockpile_count_sell_orders'

function readStoredFlag(key: string): boolean {
  return localStorage.getItem(key) === '1'
}

function writeStoredFlag(key: string, value: boolean): void {
  localStorage.setItem(key, value ? '1' : '0')
}

export const useStockpileStore = defineStore('industry-stockpile', () => {
  const targets = ref<StockpileTarget[]>([])
  const stockpileStatus = ref<StockpileStatus | null>(null)
  const importPreview = ref<StockpileImportPreview | null>(null)
  const itemsImportPreview = ref<StockpileImportPreview | null>(null)
  const itemsImportUnresolvedNames = ref<string[] | null>(null)
  const loading = ref(false)
  const statusLoading = ref(false)
  const importLoading = ref(false)
  const error = ref<string | null>(null)
  const countRunningJobs = ref(readStoredFlag(COUNT_RUNNING_JOBS_STORAGE_KEY))
  const countSellOrders = ref(readStoredFlag(COUNT_SELL_ORDERS_STORAGE_KEY))

  function statusEndpoint(): string {
    return stockpileStatusEndpoint({ runningJobs: countRunningJobs.value, sellOrders: countSellOrders.value })
  }

  async function fetchTargets(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const data = await apiRequest<StockpileTarget[]>('/industry/stockpile-targets')
      targets.value = data
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch targets'
    } finally {
      loading.value = false
    }
  }

  async function deleteTarget(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/industry/stockpile-targets/${id}`, {
        method: 'DELETE',
      })
      await fetchTargets()
      await fetchStockpileStatus()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to delete target'
    }
  }

  const keptStatus = useKeptAnswer<StockpileStatus>(
    answer => {
      stockpileStatus.value = answer
    },
    () => {
      stockpileStatus.value = null
    },
  )

  function showKeptAnswer(): void {
    if (stockpileStatus.value === null) keptStatus.showKept(statusEndpoint())
  }

  async function fetchStockpileStatus(): Promise<void> {
    statusLoading.value = true
    error.value = null
    try {
      await keptStatus.reread(statusEndpoint())
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch stockpile status'
    } finally {
      statusLoading.value = false
    }
  }

  async function setIncomingSources(runningJobs: boolean, sellOrders: boolean): Promise<void> {
    countRunningJobs.value = runningJobs
    countSellOrders.value = sellOrders
    writeStoredFlag(COUNT_RUNNING_JOBS_STORAGE_KEY, runningJobs)
    writeStoredFlag(COUNT_SELL_ORDERS_STORAGE_KEY, sellOrders)
    await fetchStockpileStatus()
  }

  async function previewImport(
    typeId: number,
    runs: number,
    me: number,
  ): Promise<void> {
    importLoading.value = true
    error.value = null
    try {
      const data = await apiRequest<StockpileImportPreview>(
        '/industry/stockpile-targets/preview',
        {
          method: 'POST',
          body: JSON.stringify({ typeId, runs, me }),
        },
      )
      importPreview.value = data
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to preview import'
    } finally {
      importLoading.value = false
    }
  }

  async function importFromBlueprint(
    typeId: number,
    runs: number,
    me: number,
    mode: 'replace' | 'merge',
  ): Promise<void> {
    importLoading.value = true
    error.value = null
    try {
      await apiRequest<null>('/industry/stockpile-targets/import', {
        method: 'POST',
        body: JSON.stringify({ typeId, runs, me, mode }),
      })
      importPreview.value = null
      await fetchTargets()
      await fetchStockpileStatus()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to import targets'
    } finally {
      importLoading.value = false
    }
  }

  async function previewItems(request: StockpileItemsRequest): Promise<void> {
    importLoading.value = true
    error.value = null
    itemsImportUnresolvedNames.value = null
    try {
      itemsImportPreview.value = await apiRequest<StockpileImportPreview>(
        '/industry/stockpile-targets/items/preview',
        { method: 'POST', body: JSON.stringify(request) },
      )
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to preview import'
    } finally {
      importLoading.value = false
    }
  }

  async function importItems(request: StockpileItemsRequest, mode: StockpileImportMode): Promise<void> {
    importLoading.value = true
    error.value = null
    try {
      const result = await apiRequest<StockpileItemsImportResult>(
        '/industry/stockpile-targets/items/import',
        { method: 'POST', body: JSON.stringify({ ...request, mode }) },
      )
      itemsImportPreview.value = null
      itemsImportUnresolvedNames.value = result.unresolvedNames
      await fetchTargets()
      await fetchStockpileStatus()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to import targets'
    } finally {
      importLoading.value = false
    }
  }

  function clearItemsImport(): void {
    itemsImportPreview.value = null
    itemsImportUnresolvedNames.value = null
  }

  async function clearAllTargets(): Promise<void> {
    error.value = null
    try {
      if (targets.value.length === 0) {
        await fetchTargets()
      }
      for (const target of targets.value) {
        await apiRequest<null>(`/industry/stockpile-targets/${target.id}`, {
          method: 'DELETE',
        })
      }
      targets.value = []
      await fetchStockpileStatus()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to clear targets'
    }
  }

  function clearPreview(): void {
    importPreview.value = null
  }

  function clearError(): void {
    error.value = null
  }

  return {
    targets,
    stockpileStatus,
    isShowingKept: keptStatus.isShowingKept,
    showKeptAnswer,
    importPreview,
    itemsImportPreview,
    itemsImportUnresolvedNames,
    loading,
    statusLoading,
    importLoading,
    error,
    countRunningJobs,
    countSellOrders,
    setIncomingSources,
    deleteTarget,
    clearAllTargets,
    fetchStockpileStatus,
    previewImport,
    importFromBlueprint,
    previewItems,
    importItems,
    clearItemsImport,
    clearPreview,
    clearError,
  }
})
