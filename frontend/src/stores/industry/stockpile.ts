import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_STOCKPILE_STATUS_ENDPOINT } from '@/services/keptEndpoints'
import type { StockpileTarget, StockpileStatus, StockpileImportPreview } from './types'

export const useStockpileStore = defineStore('industry-stockpile', () => {
  const targets = ref<StockpileTarget[]>([])
  const stockpileStatus = ref<StockpileStatus | null>(null)
  const importPreview = ref<StockpileImportPreview | null>(null)
  const loading = ref(false)
  const statusLoading = ref(false)
  const importLoading = ref(false)
  const error = ref<string | null>(null)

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
    if (stockpileStatus.value === null) keptStatus.showKept(INDUSTRY_STOCKPILE_STATUS_ENDPOINT)
  }

  async function fetchStockpileStatus(): Promise<void> {
    statusLoading.value = true
    error.value = null
    try {
      await keptStatus.reread(INDUSTRY_STOCKPILE_STATUS_ENDPOINT)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch stockpile status'
    } finally {
      statusLoading.value = false
    }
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
    loading,
    statusLoading,
    importLoading,
    error,
    deleteTarget,
    clearAllTargets,
    fetchStockpileStatus,
    previewImport,
    importFromBlueprint,
    clearPreview,
    clearError,
  }
})
