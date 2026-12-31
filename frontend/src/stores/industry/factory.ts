import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import {
  INDUSTRY_FACTORY_PROJECT_STOCK_ENDPOINT,
  INDUSTRY_FACTORY_STATIONS_ENDPOINT,
  INDUSTRY_PERSONAL_STOCK_CONTAINERS_ENDPOINT,
  INDUSTRY_PERSONAL_STOCK_STATIONS_ENDPOINT,
} from '@/services/keptEndpoints'
import type { FactoryProjectStockLine, FactoryStation, PersonalStockContainer, PersonalStockStations } from './types'

function hasRows(rows: unknown[]): boolean {
  return rows.length > 0
}

function messageOf(error: unknown, fallback: string): string {
  return error instanceof Error ? error.message : fallback
}

export const useFactoryStore = defineStore('industry-factory', () => {
  const stations = ref<FactoryStation[] | null>(null)
  const projectStock = ref<FactoryProjectStockLine[] | null>(null)
  const personalContainers = ref<PersonalStockContainer[] | null>(null)
  const personalStockStations = ref<PersonalStockStations | null>(null)
  const stationsError = ref<string | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const declareError = ref<string | null>(null)

  const keptStations = useKeptAnswer<FactoryStation[]>(
    answer => {
      stations.value = answer
    },
    () => {
      stations.value = null
    },
  )

  const keptProjectStock = useKeptAnswer<FactoryProjectStockLine[]>(
    answer => {
      projectStock.value = answer
    },
    () => {
      projectStock.value = null
    },
  )

  const keptPersonalContainers = useKeptAnswer<PersonalStockContainer[]>(
    answer => {
      personalContainers.value = answer
    },
    () => {
      personalContainers.value = null
    },
  )

  const isShowingKeptFactory = computed(() =>
    keptStations.isShowingKept.value || keptProjectStock.isShowingKept.value || keptPersonalContainers.isShowingKept.value
  )

  function showKeptFactory(): void {
    if (stations.value === null) keptStations.showKept(INDUSTRY_FACTORY_STATIONS_ENDPOINT, hasRows)
    if (projectStock.value === null) keptProjectStock.showKept(INDUSTRY_FACTORY_PROJECT_STOCK_ENDPOINT, hasRows)
    if (personalContainers.value === null) keptPersonalContainers.showKept(INDUSTRY_PERSONAL_STOCK_CONTAINERS_ENDPOINT, hasRows)
  }

  function dropKeptFactory(): void {
    if (keptStations.isShowingKept.value) {
      stations.value = null
      keptStations.dismiss()
    }
    if (keptProjectStock.isShowingKept.value) {
      projectStock.value = null
      keptProjectStock.dismiss()
    }
    if (keptPersonalContainers.isShowingKept.value) {
      personalContainers.value = null
      keptPersonalContainers.dismiss()
    }
  }

  async function fetchStations(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      await keptStations.reread(INDUSTRY_FACTORY_STATIONS_ENDPOINT)
    } catch (e) {
      error.value = messageOf(e, 'Failed to fetch the stations')
    } finally {
      loading.value = false
    }
  }

  async function fetchProjectStock(): Promise<void> {
    error.value = null
    try {
      await keptProjectStock.reread(INDUSTRY_FACTORY_PROJECT_STOCK_ENDPOINT)
    } catch (e) {
      error.value = messageOf(e, 'Failed to fetch the project stock')
    }
  }

  async function fetchPersonalContainers(): Promise<void> {
    error.value = null
    try {
      await keptPersonalContainers.reread(INDUSTRY_PERSONAL_STOCK_CONTAINERS_ENDPOINT)
    } catch (e) {
      error.value = messageOf(e, 'Failed to fetch the personal stock containers')
    }
  }

  async function declareContainer(itemId: number): Promise<boolean> {
    declareError.value = null
    try {
      await apiRequest(INDUSTRY_PERSONAL_STOCK_CONTAINERS_ENDPOINT, { method: 'POST', body: JSON.stringify({ itemId }) })
    } catch (e) {
      declareError.value = messageOf(e, 'Failed to declare the container')
      return false
    }
    await fetchPersonalContainers()
    return true
  }

  async function removeContainer(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`${INDUSTRY_PERSONAL_STOCK_CONTAINERS_ENDPOINT}/${id}`, { method: 'DELETE' })
    } catch (e) {
      error.value = messageOf(e, 'Failed to remove the container')
      return
    }
    await fetchPersonalContainers()
  }

  async function fetchPersonalStockStations(): Promise<void> {
    stationsError.value = null
    try {
      personalStockStations.value = await apiRequest<PersonalStockStations>(INDUSTRY_PERSONAL_STOCK_STATIONS_ENDPOINT)
    } catch (e) {
      stationsError.value = messageOf(e, 'Failed to fetch the personal stock stations')
    }
  }

  async function updatePersonalStockStations(locationIds: number[]): Promise<boolean> {
    stationsError.value = null
    try {
      personalStockStations.value = await apiRequest<PersonalStockStations>(INDUSTRY_PERSONAL_STOCK_STATIONS_ENDPOINT, {
        method: 'PATCH',
        body: JSON.stringify({ locationIds }),
      })
    } catch (e) {
      stationsError.value = messageOf(e, 'Failed to save the personal stock stations')
      return false
    }
    return true
  }

  return {
    personalStockStations, stationsError, fetchPersonalStockStations, updatePersonalStockStations,
    stations, projectStock, personalContainers, loading, error, declareError, isShowingKeptFactory,
    showKeptFactory, dropKeptFactory, fetchStations, fetchProjectStock, fetchPersonalContainers, declareContainer, removeContainer,
  }
})
