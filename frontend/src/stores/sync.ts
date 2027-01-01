import { defineStore } from 'pinia'
import { ref, computed, watch } from 'vue'
import { useAuthStore } from './auth'
import { useIntelRelayStore } from './intelRelay'
import { safeJsonParse } from '@/services/api'
import { forgetPendingReads } from '@/services/pendingReads'
import { markAllAnswersStale } from '@/services/keptAnswers'
import { markKeptAnswersStaleBySync } from '@/services/keptFreshness'
import { i18n } from '@/i18n'
import { SILENT_SYNC_TYPES, SYNC_TITLE_KEYS } from '@/constants/syncTitles'
import { useAnnouncer } from '@/composables/useAnnouncer'

export type SyncStatus = 'idle' | 'started' | 'in_progress' | 'completed' | 'error' | 'unknown'

export interface SyncProgress {
  syncType: string
  status: SyncStatus
  progress: number | null
  message: string | null
  data: Record<string, unknown> | null
  timestamp: string
}

export interface GroupProjectEvent {
  action: string
  data: Record<string, unknown> | null
  timestamp: string
}

export interface MiningOperationEvent {
  action: string
  data: Record<string, unknown> | null
  timestamp: string
}

export interface AlertMessage {
  alertType: string
  data: Record<string, unknown> | null
  timestamp: string
}

export interface MercureToken {
  token: string
  topics: string[]
  hubUrl: string
}

function groupProjectTopic(projectId: string): string {
  return `/group-project/${projectId}/events`
}

export const useSyncStore = defineStore('sync', () => {
  const authStore = useAuthStore()

  // State
  const eventSource = ref<EventSource | null>(null)
  const isConnected = ref(false)
  const connectionError = ref<string | null>(null)
  const syncStatus = ref<Record<string, SyncProgress>>({})
  const groupProjectEvents = ref<Record<string, GroupProjectEvent>>({})
  const miningOperationEvents = ref<Record<string, MiningOperationEvent>>({})
  const alertMessages = ref<Record<string, AlertMessage>>({})
  const adminHealthSignals = ref<Record<string, string>>({})
  const structureTimersSignal = ref(0)
  const terminalEventCounts = ref<Record<string, number>>({})
  const errorEventCounts = ref<Record<string, number>>({})
  const reconnectAttempts = ref(0)
  const reconnectedAt = ref<number | null>(null)
  let connectionDropped = false
  let subscribedTopics: string[] = []
  let subscriptionQueue: Promise<unknown> = Promise.resolve()
  let pendingConnection: Promise<boolean> | null = null

  // Config
  const maxReconnectAttempts = 5
  const reconnectDelay = 3000
  let reconnectTimeout: ReturnType<typeof setTimeout> | null = null

  // Computed
  const isAnyLoading = computed(() => {
    return Object.values(syncStatus.value).some(
      (s: SyncProgress) => s.status === 'started' || s.status === 'in_progress'
    )
  })

  const characterAssetsProgress = computed(() => syncStatus.value['character-assets'] ?? null)
  const corporationAssetsProgress = computed(() => syncStatus.value['corporation-assets'] ?? null)
  const ansiblexProgress = computed(() => syncStatus.value['ansiblex'] ?? null)
  const industryJobsProgress = computed(() => syncStatus.value['industry-jobs'] ?? null)
  const pveProgress = computed(() => syncStatus.value['pve'] ?? null)
  const marketStructureProgress = computed(() => syncStatus.value['market-structure'] ?? null)
  const industryProjectProgress = computed(() => syncStatus.value['industry-project'] ?? null)
  const industryJobCompletedProgress = computed(() => syncStatus.value['industry-job-completed'] ?? null)
  const miningProgress = computed(() => getSyncProgress('mining'))
  const corporationMiningExtractionsProgress = computed(() => getSyncProgress('corporation-mining-extractions'))
  const walletTransactionsProgress = computed(() => getSyncProgress('wallet-transactions'))
  const moonTaxProgress = computed(() => getSyncProgress('moon-tax'))
  const planetaryProgress = computed(() => getSyncProgress('planetary'))
  const adminSyncProgress = computed(() => getSyncProgress('admin-sync'))
  const notificationsProgress = computed(() => getSyncProgress('notifications'))

  // Actions
  async function fetchToken(reportFailure = true): Promise<MercureToken | null> {
    try {
      const response = await fetch('/api/mercure/token', {
        headers: {
          Authorization: `Bearer ${authStore.token}`,
        },
      })

      if (!response.ok) {
        throw new Error('Failed to fetch Mercure token')
      }

      return await safeJsonParse(response)
    } catch (error) {
      console.error('Failed to fetch Mercure token:', error)
      if (reportFailure) connectionError.value = 'Failed to get subscription token'
      return null
    }
  }

  function connect(): Promise<boolean> {
    // Already connected
    if (eventSource.value && eventSource.value.readyState !== EventSource.CLOSED) {
      return Promise.resolve(true)
    }

    // Not authenticated
    if (!authStore.isAuthenticated) {
      return Promise.resolve(false)
    }

    pendingConnection ??= openConnection().finally(() => {
      pendingConnection = null
    })
    return pendingConnection
  }

  async function openConnection(): Promise<boolean> {
    // Disconnect any existing connection first
    disconnect()

    const tokenData = await fetchToken()
    if (!tokenData) {
      return false
    }

    return openEventSource(tokenData)
  }

  function announceTerminalEvent(event: SyncProgress) {
    if (SILENT_SYNC_TYPES.has(event.syncType)) return

    const { t, te } = i18n.global
    const titleKey = SYNC_TITLE_KEYS[event.syncType]
    const sync = titleKey !== undefined && te(titleKey) ? t(titleKey) : event.syncType
    const { announce } = useAnnouncer()

    if (event.status === 'error') {
      announce(t('common.announcements.syncError', { sync }), 'assertive')
      return
    }
    announce(t('common.announcements.syncCompleted', { sync }))
  }

  function isSyncProgressOnly(message: { syncType?: string; status?: string }): boolean {
    return Boolean(message.syncType) && message.status !== 'completed' && message.status !== 'error'
  }

  function countTerminalEvent(event: SyncProgress) {
    if (event.status !== 'completed' && event.status !== 'error') return

    announceTerminalEvent(event)

    terminalEventCounts.value = {
      ...terminalEventCounts.value,
      [event.syncType]: (terminalEventCounts.value[event.syncType] ?? 0) + 1,
    }
    if (event.status === 'error') {
      errorEventCounts.value = {
        ...errorEventCounts.value,
        [event.syncType]: (errorEventCounts.value[event.syncType] ?? 0) + 1,
      }
    }
  }

  function openEventSource(tokenData: MercureToken): boolean {
    try {
      subscribedTopics = tokenData.topics
      const url = new URL(tokenData.hubUrl, window.location.origin)

      tokenData.topics.forEach((topic) => {
        url.searchParams.append('match', topic)
      })

      eventSource.value = new EventSource(url.toString(), { withCredentials: true })

      eventSource.value.onopen = () => {
        isConnected.value = true
        connectionError.value = null
        reconnectAttempts.value = 0
        if (connectionDropped) {
          connectionDropped = false
          forgetPendingReads()
          markAllAnswersStale()
          markRunningSyncsUnknown()
          reconnectedAt.value = Date.now()
        }
        console.debug('Mercure: Connected')
      }

      eventSource.value.onmessage = (event: MessageEvent) => {
        try {
          const data = JSON.parse(event.data)
          if (!isSyncProgressOnly(data)) forgetPendingReads()

          // Dispatch notification messages to the notifications store
          // Notification messages have category, title, and id fields
          if (data.category && data.title && data.id && !data.syncType) {
            import('./notifications').then(({ useNotificationsStore }) => {
              const notificationsStore = useNotificationsStore()
              notificationsStore.addNotification(data)
            })
            console.debug('Mercure: Received notification', data)
            return
          }

          if (data.action && data.projectId && !data.syncType) {
            groupProjectEvents.value = {
              ...groupProjectEvents.value,
              [data.projectId]: { action: data.action, data: data.data, timestamp: data.timestamp },
            }
            return
          }

          if (data.action && data.operationId && !data.syncType && !data.projectId) {
            miningOperationEvents.value = {
              ...miningOperationEvents.value,
              [data.operationId]: { action: data.action, data: data.data, timestamp: data.timestamp },
            }
            return
          }

          if (data.intelRelay && !data.syncType) {
            useIntelRelayStore().receive(data.reports)
            return
          }

          if (data.structureTimers && !data.syncType) {
            structureTimersSignal.value += 1
            return
          }

          if (data.adminHealth && !data.syncType) {
            adminHealthSignals.value = {
              ...adminHealthSignals.value,
              [data.adminHealth]: data.timestamp,
            }
            return
          }

          if (data.alertType && !data.syncType) {
            alertMessages.value = {
              ...alertMessages.value,
              [data.alertType]: { alertType: data.alertType, data: data.data, timestamp: data.timestamp },
            }
            return
          }

          // Default: sync progress message
          const syncData = data as SyncProgress
          countTerminalEvent(syncData)
          markKeptAnswersStaleBySync(syncData.syncType)
          syncStatus.value = {
            ...syncStatus.value,
            [syncData.syncType]: syncData,
          }
          console.debug('Mercure: Received update', syncData)
        } catch (error) {
          forgetPendingReads()
          console.error('Mercure: Failed to parse message', error)
        }
      }

      eventSource.value.onerror = (_event: Event) => {
        console.error('Mercure: Connection error')
        isConnected.value = false
        connectionDropped = true

        // Only attempt reconnect if not intentionally closed
        if (eventSource.value?.readyState === EventSource.CLOSED) {
          attemptReconnect()
        }
      }

      return true
    } catch (error) {
      console.error('Mercure: Failed to connect', error)
      connectionError.value = 'Failed to establish real-time connection'
      return false
    }
  }

  function disconnect() {
    if (reconnectTimeout) {
      clearTimeout(reconnectTimeout)
      reconnectTimeout = null
    }

    if (eventSource.value) {
      eventSource.value.close()
      eventSource.value = null
    }

    subscribedTopics = []
    isConnected.value = false
  }

  async function subscribeToGroupProject(projectId: string): Promise<boolean> {
    const topic = groupProjectTopic(projectId)
    if (pendingConnection !== null) await pendingConnection
    if (subscribedTopics.includes(topic)) return true
    if (!authStore.isAuthenticated) return false

    const tokenData = await fetchToken(false)
    if (tokenData === null || !tokenData.topics.includes(topic)) return false

    disconnect()
    return openEventSource(tokenData)
  }

  function ensureGroupProjectSubscribed(projectId: string): Promise<boolean> {
    const subscription = subscriptionQueue.then(() => subscribeToGroupProject(projectId))
    subscriptionQueue = subscription
    return subscription
  }

  function attemptReconnect() {
    if (reconnectAttempts.value >= maxReconnectAttempts) {
      connectionError.value = 'Real-time connection lost. Refresh the page to reconnect.'
      console.error('Mercure: Max reconnect attempts reached')
      return
    }

    reconnectAttempts.value++
    const delay = reconnectDelay * Math.pow(2, reconnectAttempts.value - 1) // Exponential backoff

    console.debug(`Mercure: Attempting reconnect ${reconnectAttempts.value}/${maxReconnectAttempts} in ${delay}ms`)

    reconnectTimeout = setTimeout(() => {
      connect()
    }, delay)
  }

  function markRunningSyncsUnknown() {
    syncStatus.value = Object.fromEntries(
      Object.entries(syncStatus.value).map(([syncType, progress]) => [
        syncType,
        progress.status === 'started' || progress.status === 'in_progress'
          ? { ...progress, status: 'unknown' as const, progress: null }
          : progress,
      ])
    )
  }

  function getSyncProgress(syncType: string): SyncProgress | null {
    return syncStatus.value[syncType] ?? null
  }

  function getGroupProjectEvent(projectId: string): GroupProjectEvent | null {
    return groupProjectEvents.value[projectId] ?? null
  }

  function getMiningOperationEvent(operationId: string): MiningOperationEvent | null {
    return miningOperationEvents.value[operationId] ?? null
  }

  function miningOperationIdsWithAction(action: string): string[] {
    return Object.entries(miningOperationEvents.value)
      .filter(([, event]) => event.action === action)
      .map(([operationId]) => operationId)
  }

  function isLoading(syncType: string): boolean {
    const status = syncStatus.value[syncType]
    return status?.status === 'started' || status?.status === 'in_progress'
  }

  function clearSyncStatus(syncType: string) {
    const newStatus = { ...syncStatus.value }
    delete newStatus[syncType]
    syncStatus.value = newStatus
  }

  function clearAllSyncStatus() {
    syncStatus.value = {}
    alertMessages.value = {}
  }

  // Auto-connect when authenticated, disconnect on logout
  watch(
    () => authStore.isAuthenticated,
    (isAuth: boolean) => {
      if (isAuth) {
        connect()
      } else {
        disconnect()
        clearAllSyncStatus()
        connectionDropped = false
        reconnectedAt.value = null
      }
    },
    { immediate: true }
  )

  return {
    // State
    isConnected,
    connectionError,
    syncStatus,
    alertMessages,
    adminHealthSignals,
    structureTimersSignal,
    terminalEventCounts,
    errorEventCounts,
    reconnectAttempts,
    reconnectedAt,

    // Computed
    isAnyLoading,
    characterAssetsProgress,
    corporationAssetsProgress,
    ansiblexProgress,
    industryJobsProgress,
    pveProgress,
    marketStructureProgress,
    industryProjectProgress,
    industryJobCompletedProgress,
    miningProgress,
    corporationMiningExtractionsProgress,
    walletTransactionsProgress,
    moonTaxProgress,
    planetaryProgress,
    adminSyncProgress,
    notificationsProgress,

    // Actions
    connect,
    disconnect,
    ensureGroupProjectSubscribed,
    getSyncProgress,
    getGroupProjectEvent,
    getMiningOperationEvent,
    miningOperationIdsWithAction,
    isLoading,
    clearSyncStatus,
    clearAllSyncStatus,
  }
})
