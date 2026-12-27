import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { MineralPlanChoice, ProjectMineralPlan } from './types'

export const useGroupMineralPlanStore = defineStore('group-mineral-plan', () => {
  const plan = ref<ProjectMineralPlan | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  let latestRequest = 0

  function planPath(projectId: string): string {
    return `/industry/projects/${projectId}/mineral-plan`
  }

  async function fetchMineralPlan(projectId: string, refineryTaxPercent?: number): Promise<void> {
    if (plan.value !== null && plan.value.id !== projectId) {
      plan.value = null
    }
    const request = ++latestRequest
    loading.value = true
    error.value = null
    const query = refineryTaxPercent === undefined ? '' : `?refineryTaxPercent=${refineryTaxPercent}`
    try {
      const fetched = await apiRequest<ProjectMineralPlan>(`${planPath(projectId)}${query}`)
      if (request === latestRequest) {
        plan.value = fetched
      }
    } catch (e) {
      if (request === latestRequest) {
        plan.value = null
        error.value = e instanceof Error ? e.message : 'Failed to fetch mineral plan'
      }
    } finally {
      if (request === latestRequest) {
        loading.value = false
      }
    }
  }

  async function choosePlan(projectId: string, chosen: MineralPlanChoice): Promise<boolean> {
    error.value = null
    try {
      await apiRequest(planPath(projectId), { method: 'POST', body: JSON.stringify({ plan: chosen }) })
      return true
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to choose mineral plan'
      return false
    }
  }

  return { plan, loading, error, fetchMineralPlan, choosePlan }
})
