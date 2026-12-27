import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { openActionRowCount } from '@/utils/identicalActions'
import type { PlacedAction } from './types'

const ALL_PROJECTS_PATH = '/industry/place-actions'

function projectPath(projectId: string): string {
  return `/industry/projects/${projectId}/place-actions`
}

export const useGroupPlaceActionsStore = defineStore('group-place-actions', () => {
  const actions = ref<PlacedAction[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)
  const openActionCount = ref<number | null>(null)
  const openActionCountFailed = ref(false)
  let latestRequest = 0
  let latestCountRequest = 0
  let heldPath: string | null = null

  async function readActions(path: string): Promise<PlacedAction[]> {
    const read = await apiRequest<PlacedAction[]>(path)
    if (!Array.isArray(read)) {
      throw new Error('Unexpected place actions response')
    }
    return read
  }

  async function fetchOpenActionCount(): Promise<void> {
    const request = ++latestCountRequest
    try {
      const read = await readActions(ALL_PROJECTS_PATH)
      if (request === latestCountRequest) {
        openActionCount.value = openActionRowCount(read)
        openActionCountFailed.value = false
      }
    } catch {
      if (request === latestCountRequest) {
        openActionCount.value = null
        openActionCountFailed.value = true
      }
    }
  }

  async function load(path: string): Promise<void> {
    const request = ++latestRequest
    if (heldPath !== path) {
      actions.value = []
      heldPath = path
    }
    loading.value = true
    error.value = null
    try {
      const read = await readActions(path)
      if (request === latestRequest) {
        actions.value = read
        if (path === ALL_PROJECTS_PATH) {
          latestCountRequest++
          openActionCount.value = openActionRowCount(read)
          openActionCountFailed.value = false
        }
      }
    } catch (e) {
      if (request === latestRequest) {
        actions.value = []
        error.value = e instanceof Error ? e.message : 'Failed to fetch the actions'
        if (path === ALL_PROJECTS_PATH) {
          latestCountRequest++
          openActionCount.value = null
          openActionCountFailed.value = true
        }
      }
    } finally {
      if (request === latestRequest) {
        loading.value = false
      }
    }
  }

  async function fetchAll(): Promise<void> {
    await load(ALL_PROJECTS_PATH)
  }

  async function fetchOfProject(projectId: string): Promise<void> {
    await load(projectPath(projectId))
  }

  return { actions, loading, error, openActionCount, openActionCountFailed, fetchAll, fetchOfProject, fetchOpenActionCount }
})
