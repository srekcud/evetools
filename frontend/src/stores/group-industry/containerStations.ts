import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { components } from '@/types/api.generated'

export type ProjectContainerStation = components['schemas']['ProjectContainerStation']

export const useGroupContainerStationsStore = defineStore('group-container-stations', () => {
  const stations = ref<ProjectContainerStation[]>([])
  const openedProjectId = ref<string | null>(null)
  const placingLocationId = ref<number | null>(null)
  const error = ref<string | null>(null)
  let latestRequest = 0

  async function fetchStations(projectId: string): Promise<void> {
    if (openedProjectId.value !== projectId) {
      openedProjectId.value = projectId
      stations.value = []
    }
    const request = ++latestRequest
    try {
      const read = await apiRequest<ProjectContainerStation[]>(`/industry/projects/${projectId}/container-stations`)
      if (!Array.isArray(read)) throw new Error('Unexpected answer for the container stations')
      if (request === latestRequest) {
        stations.value = read
        error.value = null
      }
    } catch (e) {
      if (request === latestRequest) {
        stations.value = []
        error.value = e instanceof Error ? e.message : 'Failed to fetch the container stations'
      }
    }
  }

  async function placeContainer(projectId: string, locationId: number, failure: string): Promise<boolean> {
    placingLocationId.value = locationId
    error.value = null
    try {
      await apiRequest<ProjectContainerStation>(`/industry/projects/${projectId}/containers`, {
        method: 'POST',
        body: JSON.stringify({ locationId }),
      })
    } catch (e) {
      error.value = e instanceof Error ? e.message : failure
      return false
    } finally {
      placingLocationId.value = null
    }
    await fetchStations(projectId)
    return true
  }

  return { stations, placingLocationId, error, fetchStations, placeContainer }
})
