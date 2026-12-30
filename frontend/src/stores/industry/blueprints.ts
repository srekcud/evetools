import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_BLUEPRINTS_ENDPOINT } from '@/services/keptEndpoints'
import type { BlueprintLibrary } from './types'

export const useBlueprintsStore = defineStore('industry-blueprints', () => {
  const library = ref<BlueprintLibrary | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const requestingRefresh = ref(false)
  const refreshError = ref<string | null>(null)

  const kept = useKeptAnswer<BlueprintLibrary>(
    answer => {
      library.value = answer
    },
    () => {
      library.value = null
    },
  )

  function showKeptLibrary(): void {
    if (library.value === null) kept.showKept(INDUSTRY_BLUEPRINTS_ENDPOINT, answer => answer.blueprints.length > 0)
  }

  function dropKeptLibrary(): void {
    if (kept.isShowingKept.value) {
      library.value = null
      kept.dismiss()
    }
  }

  async function fetchLibrary(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      await kept.reread(INDUSTRY_BLUEPRINTS_ENDPOINT)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch the blueprint library'
    } finally {
      loading.value = false
    }
  }

  async function requestRefresh(): Promise<void> {
    requestingRefresh.value = true
    refreshError.value = null
    try {
      trackEvent('manual_sync_requested', { sync_type: 'blueprints' })
      await apiRequest('/industry/blueprints/refresh', { method: 'POST' })
    } catch (e) {
      refreshError.value = e instanceof Error ? e.message : 'Failed to queue the blueprints refresh'
    } finally {
      requestingRefresh.value = false
    }
  }

  function clearErrors(): void {
    error.value = null
    refreshError.value = null
  }

  return {
    library, isShowingKept: kept.isShowingKept, loading, error, requestingRefresh, refreshError,
    showKeptLibrary, dropKeptLibrary, fetchLibrary, requestRefresh, clearErrors,
  }
})
