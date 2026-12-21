import { defineStore } from 'pinia'
import { computed, ref, watch, type WatchHandle } from 'vue'
import { apiRequest } from '@/services/api'
import { useSyncStore, type SyncProgress } from './sync'
import { useProjectPreloadStore } from './group-industry/projectPreload'
import { isProjectPreloadEnabled } from '@/utils/startupPreloadPreference'

export const STARTUP_REFRESH_ENDPOINT = '/me/startup-refresh'
export const STARTUP_REFRESH_TIMEOUT_MS = 120_000

export type StartupRefreshPolicy = 'never' | 'daily' | 'always'

export type StartupRefreshPhase = 'idle' | 'running' | 'done'

export type StartupRefreshRowState = 'waiting' | 'running' | 'completed' | 'failed' | 'upToDate' | 'unavailable' | 'timedOut'

export interface StartupRefreshRow {
  syncType: string
  state: StartupRefreshRowState
  progress: number | null
  lastReadAt: string | null
}

type StartupSyncStatus = 'started' | 'up_to_date' | 'unavailable'

interface StartupSyncAnswer {
  syncType: string
  status: StartupSyncStatus
  expected: number
  lastReadAt: string | null
}

interface StartupRefreshAnswer {
  applies: boolean
  syncs: StartupSyncAnswer[]
}

interface EventCounts {
  terminal: Record<string, number>
  errors: Record<string, number>
}

export const SETTLED_ROW_STATES: readonly StartupRefreshRowState[] = ['completed', 'failed', 'upToDate', 'unavailable', 'timedOut']
const PENDING_STATES: readonly StartupRefreshRowState[] = ['waiting', 'running']

const INITIAL_STATE_BY_STATUS: Record<StartupSyncStatus, StartupRefreshRowState> = {
  started: 'waiting',
  up_to_date: 'upToDate',
  unavailable: 'unavailable',
}

function isPending(row: StartupRefreshRow): boolean {
  return PENDING_STATES.includes(row.state)
}

export const useStartupRefreshStore = defineStore('startupRefresh', () => {
  const syncStore = useSyncStore()
  const phase = ref<StartupRefreshPhase>('idle')
  const rows = ref<StartupRefreshRow[]>([])
  const projectPreload = useProjectPreloadStore()
  const projectsRequested = ref(false)
  const projectsShown = computed(() => projectsRequested.value && projectPreload.listRead)
  const projectRows = computed(() => projectPreload.rows)
  const projectListFailed = computed(() => projectPreload.listFailed)

  let hasStarted = false
  let projectsSettled = true
  let expectedEvents: Record<string, number> = {}
  let baseline: EventCounts = { terminal: {}, errors: {} }
  let timeout: ReturnType<typeof setTimeout> | null = null
  let stopWatching: WatchHandle | null = null

  function snapshotCounts(): EventCounts {
    return { terminal: { ...syncStore.terminalEventCounts }, errors: { ...syncStore.errorEventCounts } }
  }

  function eventsSinceTheCall(current: Record<string, number>, before: Record<string, number>, syncType: string): number {
    return (current[syncType] ?? 0) - (before[syncType] ?? 0)
  }

  function settleRow(row: StartupRefreshRow): void {
    if (!isPending(row)) return
    const terminalEvents = eventsSinceTheCall(syncStore.terminalEventCounts, baseline.terminal, row.syncType)
    if (terminalEvents < expectedEvents[row.syncType]) return
    const errorEvents = eventsSinceTheCall(syncStore.errorEventCounts, baseline.errors, row.syncType)
    row.state = errorEvents > 0 ? 'failed' : 'completed'
    row.progress = null
  }

  function showProgress(row: StartupRefreshRow, event: SyncProgress): void {
    if (!isPending(row)) return
    if (event.status !== 'started' && event.status !== 'in_progress') return
    row.state = 'running'
    row.progress = event.progress
  }

  function closeWhenSettled(): boolean {
    const allSettled = projectsSettled && rows.value.every(row => SETTLED_ROW_STATES.includes(row.state))
    if (allSettled) finish()
    return allSettled
  }

  function finish(): void {
    if (timeout !== null) clearTimeout(timeout)
    timeout = null
    stopWatching?.()
    stopWatching = null
    phase.value = 'done'
  }

  function giveUpOnPendingRows(): void {
    rows.value.filter(isPending).forEach((row) => {
      row.state = 'timedOut'
      row.progress = null
    })
  }

  function preloadProjects(): void {
    projectsRequested.value = true
    projectsSettled = false
    void projectPreload.preloadActiveProjects().then(() => {
      projectsSettled = true
      if (phase.value === 'running') closeWhenSettled()
    })
  }

  function onSyncEvents(events: Record<string, SyncProgress>, previousEvents: Record<string, SyncProgress>): void {
    rows.value.forEach((row) => {
      const event = events[row.syncType]
      if (event === undefined || event === previousEvents[row.syncType]) return
      showProgress(row, event)
      settleRow(row)
    })
    closeWhenSettled()
  }

  async function start(): Promise<void> {
    if (hasStarted) return
    hasStarted = true

    const connected = await syncStore.connect()
    baseline = snapshotCounts()

    let answer: StartupRefreshAnswer
    try {
      answer = await apiRequest<StartupRefreshAnswer>(STARTUP_REFRESH_ENDPOINT, { method: 'POST' })
    } catch (error) {
      console.error('Startup refresh: the call failed, no screen shown', error)
      phase.value = 'done'
      return
    }

    if (!answer.applies) {
      phase.value = 'done'
      return
    }

    expectedEvents = Object.fromEntries(answer.syncs.map(({ syncType, expected }) => [syncType, expected]))
    rows.value = answer.syncs.map(({ syncType, status, lastReadAt }) => ({
      syncType,
      state: INITIAL_STATE_BY_STATUS[status],
      progress: null,
      lastReadAt,
    }))
    phase.value = 'running'
    if (isProjectPreloadEnabled()) preloadProjects()

    if (!connected) giveUpOnPendingRows()
    rows.value.forEach(settleRow)
    if (closeWhenSettled()) return

    stopWatching = watch(() => syncStore.syncStatus, onSyncEvents, { flush: 'sync' })
    timeout = setTimeout(() => {
      giveUpOnPendingRows()
      projectPreload.giveUpOnPendingProjects()
      finish()
    }, STARTUP_REFRESH_TIMEOUT_MS)
  }

  function skip(): void {
    finish()
  }

  return { phase, rows, projectsShown, projectRows, projectListFailed, start, skip }
})
