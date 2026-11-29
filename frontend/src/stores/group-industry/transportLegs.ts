import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { ProjectTransportLegs } from './types'

export const useGroupTransportLegsStore = defineStore('group-transport-legs', () => {
  const legs = ref<ProjectTransportLegs | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const openedProjectId = ref<string | null>(null)
  let latestRequest = 0

  async function fetchForProject(projectId: string): Promise<void> {
    if (openedProjectId.value !== projectId) {
      openedProjectId.value = projectId
      legs.value = null
    }
    const request = ++latestRequest
    loading.value = true
    error.value = null
    try {
      const read = await apiRequest<ProjectTransportLegs>(`/industry/projects/${projectId}/transport-legs`)
      if (request === latestRequest) legs.value = read
    } catch (failure) {
      if (request === latestRequest) {
        legs.value = null
        error.value = failure instanceof Error ? failure.message : 'Failed to fetch the transport legs'
      }
    } finally {
      if (request === latestRequest) loading.value = false
    }
  }

  return { legs, loading, error, fetchForProject }
})
