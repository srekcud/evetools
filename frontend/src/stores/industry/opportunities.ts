import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { apiRequest } from '@/services/api'
import { industryOpportunitiesEndpoint } from '@/services/keptEndpoints'
import type { OpportunityMarket, OpportunitySort, ProductionOpportunitiesResponse } from './types'

export const useOpportunitiesStore = defineStore('industry-opportunities', () => {
  const result = ref<ProductionOpportunitiesResponse | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  let latestRequest = 0

  const kept = useKeptAnswer<ProductionOpportunitiesResponse>(
    answer => {
      result.value = answer
    },
    () => {
      result.value = null
    },
  )

  async function fetchOpportunities(market: OpportunityMarket, sort: OpportunitySort, capital: number | null): Promise<void> {
    const request = ++latestRequest
    const endpoint = industryOpportunitiesEndpoint(market, sort, capital)
    error.value = null
    if (kept.showIfFresh(endpoint)) {
      loading.value = false
      return
    }
    loading.value = true
    try {
      const response = await apiRequest<ProductionOpportunitiesResponse>(endpoint)
      if (request !== latestRequest) return
      kept.showFresh(endpoint, response)
    } catch (e) {
      if (request !== latestRequest) return
      kept.discard(endpoint)
      result.value = null
      error.value = e instanceof Error ? e.message : String(e)
    } finally {
      if (request === latestRequest) loading.value = false
    }
  }

  return { result, loading, error, fetchOpportunities }
})
