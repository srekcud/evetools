import { trackEvent } from '@/analytics/trackEvent'
import { computed, onUnmounted, ref, watch, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ApiError, apiRequest, carriesServerMessage } from '@/services/api'
import { SYNC_EVENT_TIMEOUT_MS } from '@/constants/syncConstants'
import { useFlash } from '@/composables/useUpdateFlash'
import { useSyncStore } from '@/stores/sync'
import { formatEveClock } from '@/views/MiningOperation/miningOperationTime'
import type { AssetViewMode } from '@/utils/assetFilterQuery'

const POLL_FIRST_DELAY_MS = 3000
const POLL_INTERVAL_MS = 5000
const POLL_MAX_ATTEMPTS = 12

interface AssetsRefreshSources {
  viewMode: Readonly<Ref<AssetViewMode>>
  selectedCharacterId: Readonly<Ref<string | null>>
  isCorpView: Readonly<Ref<boolean>>
  nextRefreshAt: Ref<string | null>
  hasNoAssets: Readonly<Ref<boolean>>
  error: Ref<string>
  fetchAssets: () => Promise<void>
  loadAssetChanges: () => Promise<void>
}

interface RefreshAnswer {
  status?: string
  error?: string
  nextRefreshAt?: string | null
}

export function useAssetsRefresh(sources: AssetsRefreshSources) {
  const { t } = useI18n()
  const syncStore = useSyncStore()

  const isRefreshing = ref(false)
  const refreshNotice = ref('')
  const { nextRefreshAt } = sources
  const now = ref(Date.now())
  const { isFlashing: assetsUpdated, flash: flashAssets } = useFlash()

  const refreshBlockedUntil = computed(() =>
    sources.isCorpView.value && nextRefreshAt.value !== null && Date.parse(nextRefreshAt.value) > now.value
      ? nextRefreshAt.value
      : null
  )

  const refreshBlockedLabel = computed(() =>
    refreshBlockedUntil.value === null
      ? undefined
      : t('assets.refreshAvailableAt', { time: formatEveClock(refreshBlockedUntil.value) }),
  )

  let cooldownTimeoutId: ReturnType<typeof setTimeout> | null = null

  function stopCooldownTimeout() {
    if (cooldownTimeoutId === null) return
    clearTimeout(cooldownTimeoutId)
    cooldownTimeoutId = null
  }

  function scheduleCooldownEnd() {
    stopCooldownTimeout()
    now.value = Date.now()
    if (nextRefreshAt.value === null) return
    const remainingMs = Date.parse(nextRefreshAt.value) - now.value
    if (remainingMs <= 0) return
    cooldownTimeoutId = setTimeout(scheduleCooldownEnd, remainingMs)
  }

  watch(nextRefreshAt, scheduleCooldownEnd)
  onUnmounted(stopCooldownTimeout)

  const currentSyncType = computed(() =>
    sources.viewMode.value === 'character' ? 'character-assets' : 'corporation-assets'
  )

  const currentSyncProgress = computed(() =>
    syncStore.getSyncProgress(currentSyncType.value)
  )

  let syncTimeoutId: ReturnType<typeof setTimeout> | null = null

  function stopSyncTimeout() {
    if (syncTimeoutId === null) return
    clearTimeout(syncTimeoutId)
    syncTimeoutId = null
  }

  function startSyncTimeout() {
    stopSyncTimeout()
    syncTimeoutId = setTimeout(giveUpWaitingForSync, SYNC_EVENT_TIMEOUT_MS)
  }

  async function giveUpWaitingForSync() {
    syncTimeoutId = null
    isRefreshing.value = false
    syncStore.clearSyncStatus(currentSyncType.value)
    await sources.fetchAssets()
    sources.error.value = t('assets.syncNoAnswer')
  }

  watch(isRefreshing, (refreshing) => {
    if (refreshing && syncStore.isConnected) {
      startSyncTimeout()
    } else {
      stopSyncTimeout()
    }
  })

  onUnmounted(stopSyncTimeout)

  watch(
    () => currentSyncProgress.value,
    (progress) => {
      if (!progress) return
      if (progress.status === 'completed') {
        stopSyncTimeout()
        sources.fetchAssets().then(flashAssets)
        void sources.loadAssetChanges()
        isRefreshing.value = false
        syncStore.clearSyncStatus(currentSyncType.value)
      } else if (progress.status === 'error') {
        stopSyncTimeout()
        sources.error.value = progress.message || t('common.errors.syncFailed')
        isRefreshing.value = false
        syncStore.clearSyncStatus(currentSyncType.value)
      } else if (progress.status === 'started' || progress.status === 'in_progress') {
        isRefreshing.value = true
        startSyncTimeout()
      }
    }
  )

  function pollUntilAssetsArrive() {
    let attempts = 0
    const poll = async () => {
      attempts++
      await sources.fetchAssets()
      const hasRecentData = !sources.hasNoAssets.value
      if (hasRecentData || attempts >= POLL_MAX_ATTEMPTS) {
        isRefreshing.value = false
      } else {
        setTimeout(poll, POLL_INTERVAL_MS)
      }
    }
    setTimeout(poll, POLL_FIRST_DELAY_MS)
  }

  async function refreshAssets() {
    if (sources.viewMode.value === 'character' && !sources.selectedCharacterId.value) return

    isRefreshing.value = true
    sources.error.value = ''
    refreshNotice.value = ''

    try {
      const endpoint = sources.viewMode.value === 'character'
        ? `/me/characters/${sources.selectedCharacterId.value}/assets/refresh`
        : '/me/corporation/assets/refresh'

      trackEvent('manual_sync_requested', { sync_type: sources.viewMode.value === 'character' ? 'character-assets' : 'corporation-assets' })
      const data = await apiRequest<RefreshAnswer>(endpoint, {
        method: 'POST',
        body: JSON.stringify({}),
      })

      if (data.status === 'error') {
        sources.error.value = data.error || t('assets.refreshFailed')
        isRefreshing.value = false
      } else if (data.status === 'up_to_date') {
        nextRefreshAt.value = data.nextRefreshAt ?? null
        isRefreshing.value = false
      } else if (data.status === 'in_progress') {
        refreshNotice.value = t('assets.syncAlreadyRunning')
        isRefreshing.value = false
      } else if (data.status === 'pending') {
        if (!syncStore.isConnected) {
          pollUntilAssetsArrive()
        }
      } else {
        await sources.fetchAssets()
        isRefreshing.value = false
      }
    } catch (e) {
      const hasReadableMessage = e instanceof Error && !(e instanceof ApiError && !carriesServerMessage(e))
      sources.error.value = hasReadableMessage ? e.message : t('assets.refreshFailed')
      isRefreshing.value = false
    }
  }

  return {
    isRefreshing,
    refreshNotice,
    refreshBlockedUntil,
    refreshBlockedLabel,
    currentSyncProgress,
    assetsUpdated,
    refreshAssets,
  }
}
