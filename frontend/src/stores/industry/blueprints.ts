import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { blueprintsEndpoint, type BlueprintLibraryFilters } from '@/services/keptEndpoints'
import type { BlueprintLibrary, BlueprintLibraryEntry } from './types'

const PRODUCT_TYPE_IDS_PER_READ = 100

export const useBlueprintsStore = defineStore('industry-blueprints', () => {
  const library = ref<BlueprintLibrary | null>(null)
  const inUse = ref<BlueprintLibrary | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const requestingRefresh = ref(false)
  const refreshError = ref<string | null>(null)
  const filters = ref<BlueprintLibraryFilters>({})

  const kept = useKeptAnswer<BlueprintLibrary>(
    answer => {
      library.value = answer
    },
    () => {
      library.value = null
    },
  )

  const keptInUse = useKeptAnswer<BlueprintLibrary>(
    answer => {
      inUse.value = answer
    },
    () => {
      inUse.value = null
    },
  )

  function showKeptLibrary(): void {
    if (library.value === null) kept.showKept(blueprintsEndpoint(), answer => answer.blueprints.length > 0)
  }

  function dropKeptLibrary(): void {
    if (kept.isShowingKept.value) {
      library.value = null
      kept.dismiss()
    }
  }

  function showKeptInUse(): void {
    if (inUse.value === null) keptInUse.showKept(blueprintsEndpoint({ usedByRunningJob: true }), answer => answer.blueprints.length > 0)
  }

  function dropKeptInUse(): void {
    if (keptInUse.isShowingKept.value) {
      inUse.value = null
      keptInUse.dismiss()
    }
  }

  async function fetchLibrary(next?: BlueprintLibraryFilters): Promise<void> {
    if (next !== undefined) filters.value = next
    loading.value = true
    error.value = null
    try {
      await kept.reread(blueprintsEndpoint(filters.value))
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch the blueprint library'
    } finally {
      loading.value = false
    }
  }

  async function fetchAllPages(readFilters: BlueprintLibraryFilters): Promise<BlueprintLibrary> {
    const first = await apiRequest<BlueprintLibrary>(blueprintsEndpoint(readFilters))
    const blueprints = [...first.blueprints]
    for (let page = first.page + 1; page <= first.pageCount; page++) {
      blueprints.push(...(await apiRequest<BlueprintLibrary>(blueprintsEndpoint({ ...readFilters, page }))).blueprints)
    }
    return { ...first, blueprints }
  }

  async function fetchInUse(): Promise<void> {
    loading.value = true
    error.value = null
    const endpoint = blueprintsEndpoint({ usedByRunningJob: true })
    try {
      keptInUse.showFresh(endpoint, await fetchAllPages({ usedByRunningJob: true }))
    } catch (e) {
      keptInUse.discard(endpoint)
      error.value = e instanceof Error ? e.message : 'Failed to fetch the blueprint library'
    } finally {
      loading.value = false
    }
  }

  async function fetchOwnedFor(productTypeIds: number[]): Promise<BlueprintLibraryEntry[]> {
    const owned: BlueprintLibraryEntry[] = []
    for (let start = 0; start < productTypeIds.length; start += PRODUCT_TYPE_IDS_PER_READ) {
      const chunk = productTypeIds.slice(start, start + PRODUCT_TYPE_IDS_PER_READ)
      owned.push(...(await fetchAllPages({ productTypeIds: chunk })).blueprints)
    }
    return owned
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
    library, inUse, isShowingKept: kept.isShowingKept, isShowingKeptInUse: keptInUse.isShowingKept, loading, error, requestingRefresh, refreshError,
    showKeptLibrary, dropKeptLibrary, showKeptInUse, dropKeptInUse, fetchLibrary, fetchInUse, fetchOwnedFor, requestRefresh, clearErrors,
  }
})
