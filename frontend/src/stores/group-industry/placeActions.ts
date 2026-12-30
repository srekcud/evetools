import { defineStore } from 'pinia'
import { ref } from 'vue'
import { ApiError, apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_PLACE_ACTIONS_ENDPOINT } from '@/services/keptEndpoints'
import { recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { hasFreshKeptAnswer } from '@/services/keptFreshness'
import { openActionRowCount } from '@/utils/identicalActions'
import type { PlacedAction } from './types'

const ALL_PROJECTS_PATH = INDUSTRY_PLACE_ACTIONS_ENDPOINT
const COOLDOWN_STATUS = 429

export type AccessCheckState = 'idle' | 'sending' | 'queued' | 'failed'
export type AccessCheckFailure = 'cooldown' | 'failed'

function projectPath(projectId: string): string {
  return `/industry/projects/${projectId}/place-actions`
}

export const useGroupPlaceActionsStore = defineStore('group-place-actions', () => {
  const actions = ref<PlacedAction[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)
  const openActionCount = ref<number | null>(null)
  const openActionCountFailed = ref(false)
  const accessCheck = ref<AccessCheckState>('idle')
  const accessCheckFailure = ref<AccessCheckFailure | null>(null)
  let latestRequest = 0
  let latestCountRequest = 0
  let runningCountRead: Promise<void> | null = null
  let countChangedSinceRead = false
  let heldPath: string | null = null

  const kept = useKeptAnswer<PlacedAction[]>(
    answer => {
      actions.value = answer
    },
    () => {
      actions.value = []
    },
  )

  function showKeptAll(): void {
    if (actions.value.length > 0) return
    if (kept.showKept(ALL_PROJECTS_PATH)) heldPath = ALL_PROJECTS_PATH
  }

  function dropKept(): void {
    if (!kept.isShowingKept.value) return
    actions.value = []
    kept.dismiss()
  }

  async function readActions(path: string): Promise<PlacedAction[]> {
    const read = await apiRequest<PlacedAction[]>(path)
    if (!Array.isArray(read)) {
      throw new Error('Unexpected place actions response')
    }
    return read
  }

  function fetchOpenActionCount(): Promise<void> {
    runningCountRead ??= readOpenActionCountUntilCurrent().finally(() => {
      runningCountRead = null
    })
    return runningCountRead
  }

  function refreshOpenActionCount(): Promise<void> {
    countChangedSinceRead = runningCountRead !== null
    return fetchOpenActionCount()
  }

  async function readOpenActionCountUntilCurrent(): Promise<void> {
    do {
      countChangedSinceRead = false
      await readOpenActionCount()
    } while (countChangedSinceRead)
  }

  async function readOpenActionCount(): Promise<void> {
    const request = ++latestCountRequest
    try {
      const read = await readActions(ALL_PROJECTS_PATH)
      if (request === latestCountRequest) {
        rememberAnswer(ALL_PROJECTS_PATH, read)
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

  function loadOpenActionCount(): Promise<void> {
    if (hasFreshKeptAnswer(ALL_PROJECTS_PATH)) {
      const freshAnswer = recallAnswer<PlacedAction[]>(ALL_PROJECTS_PATH)
      if (freshAnswer !== undefined) {
        latestCountRequest++
        openActionCount.value = openActionRowCount(freshAnswer)
        openActionCountFailed.value = false
        return Promise.resolve()
      }
    }
    return fetchOpenActionCount()
  }

  async function load(path: string): Promise<void> {
    const request = ++latestRequest
    if (heldPath !== path) {
      actions.value = []
      kept.dismiss()
      heldPath = path
    }
    loading.value = true
    error.value = null
    try {
      const read = await readActions(path)
      if (request === latestRequest) {
        if (path === ALL_PROJECTS_PATH) {
          kept.showFresh(ALL_PROJECTS_PATH, read)
          latestCountRequest++
          openActionCount.value = openActionRowCount(read)
          openActionCountFailed.value = false
        } else {
          actions.value = read
        }
      }
    } catch (e) {
      if (request === latestRequest) {
        if (path === ALL_PROJECTS_PATH) kept.discard(ALL_PROJECTS_PATH)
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

  async function loadAll(): Promise<void> {
    if (heldPath !== ALL_PROJECTS_PATH) {
      actions.value = []
      kept.dismiss()
    }
    if (kept.showIfFresh(ALL_PROJECTS_PATH)) {
      heldPath = ALL_PROJECTS_PATH
      latestCountRequest++
      openActionCount.value = openActionRowCount(actions.value)
      openActionCountFailed.value = false
      return
    }
    await fetchAll()
  }

  async function fetchOfProject(projectId: string): Promise<void> {
    await load(projectPath(projectId))
  }

  async function requestAccessCheck(projectId: string): Promise<void> {
    accessCheck.value = 'sending'
    accessCheckFailure.value = null
    try {
      await apiRequest(`/industry/projects/${projectId}/structure-access/refresh`, { method: 'POST' })
      accessCheck.value = 'queued'
    } catch (e) {
      accessCheck.value = 'failed'
      accessCheckFailure.value = e instanceof ApiError && e.status === COOLDOWN_STATUS ? 'cooldown' : 'failed'
    }
  }

  function finishAccessCheck(): void {
    accessCheck.value = 'idle'
    accessCheckFailure.value = null
  }

  return {
    actions,
    loading,
    error,
    openActionCount,
    openActionCountFailed,
    isShowingKept: kept.isShowingKept,
    accessCheck,
    accessCheckFailure,
    showKeptAll,
    dropKept,
    loadAll,
    fetchAll,
    fetchOfProject,
    loadOpenActionCount,
    fetchOpenActionCount,
    refreshOpenActionCount,
    requestAccessCheck,
    finishAccessCheck,
  }
})
