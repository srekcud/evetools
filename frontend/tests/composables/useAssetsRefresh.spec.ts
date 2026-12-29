import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useAssetsRefresh } from '@/composables/useAssetsRefresh'
import { SYNC_EVENT_TIMEOUT_MS } from '@/constants/syncConstants'
import { apiRequest } from '@/services/api'
import { useSyncStore, type SyncProgress, type SyncStatus } from '@/stores/sync'
import type { AssetViewMode } from '@/utils/assetFilterQuery'
import { mountComposable } from './mountComposable'

vi.mock('@/services/api', async importOriginal => ({
  ...(await importOriginal<typeof import('@/services/api')>()),
  apiRequest: vi.fn(),
}))

const CHARACTER_ID = 'char-1'
const NEXT_REFRESH = '2026-11-13T13:00:00+00:00'
const NOW = '2026-11-13T12:10:00+00:00'
const POLL_FIRST_DELAY_MS = 3000
const POLL_INTERVAL_MS = 5000
const POLL_MAX_ATTEMPTS = 12

function mountRefresh(options: { viewMode?: AssetViewMode; characterId?: string | null; hasNoAssets?: boolean; connected?: boolean } = {}) {
  const sources = {
    viewMode: ref<AssetViewMode>(options.viewMode ?? 'character'),
    selectedCharacterId: ref(options.characterId === undefined ? CHARACTER_ID : options.characterId),
    isCorpView: ref(options.viewMode === 'corporation'),
    hasNoAssets: ref(options.hasNoAssets ?? false),
    error: ref(''),
    nextRefreshAt: ref<string | null>(null),
    fetchAssets: vi.fn().mockResolvedValue(undefined),
    loadAssetChanges: vi.fn().mockResolvedValue(undefined),
  }
  const { result } = mountComposable(() => {
    useSyncStore().isConnected = options.connected ?? false
    return useAssetsRefresh(sources)
  })
  return { refresh: result, sources, syncStore: useSyncStore() }
}

function progressEvent(syncType: string, status: SyncStatus, message: string | null = null): SyncProgress {
  return { syncType, status, progress: null, message, data: null, timestamp: NOW }
}

describe('useAssetsRefresh', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] })
    vi.setSystemTime(Date.parse(NOW))
    vi.mocked(apiRequest).mockReset()
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('does nothing without a selected character in the character view', async () => {
    const { refresh } = mountRefresh({ characterId: null })

    await refresh.refreshAssets()

    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('posts the refresh to the endpoint of the selected character', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'pending' })
    const { refresh } = mountRefresh({ connected: true })

    await refresh.refreshAssets()

    expect(apiRequest).toHaveBeenCalledWith(`/me/characters/${CHARACTER_ID}/assets/refresh`, { method: 'POST', body: '{}' })
    expect(refresh.isRefreshing.value).toBe(true)
  })

  it('posts the refresh to the corporation endpoint in the corporation view', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'pending' })
    const { refresh } = mountRefresh({ viewMode: 'corporation', connected: true })

    await refresh.refreshAssets()

    expect(apiRequest).toHaveBeenCalledWith('/me/corporation/assets/refresh', { method: 'POST', body: '{}' })
  })

  it('shows the error sent by the server', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'error', error: 'ESI is down' })
    const { refresh, sources } = mountRefresh()

    await refresh.refreshAssets()

    expect(sources.error.value).toBe('ESI is down')
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('blocks the corporation refresh until the next allowed time and unblocks it afterwards', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'up_to_date', nextRefreshAt: NEXT_REFRESH })
    const { refresh } = mountRefresh({ viewMode: 'corporation' })

    await refresh.refreshAssets()

    expect(refresh.refreshBlockedUntil.value).toBe(NEXT_REFRESH)
    expect(refresh.refreshBlockedLabel.value).toBe('Refresh available at 13:00')

    await vi.advanceTimersByTimeAsync(Date.parse(NEXT_REFRESH) - Date.parse(NOW))

    expect(refresh.refreshBlockedUntil.value).toBeNull()
    expect(refresh.refreshBlockedLabel.value).toBeUndefined()
  })

  it('tells the user a sync is already running', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'in_progress' })
    const { refresh } = mountRefresh()

    await refresh.refreshAssets()

    expect(refresh.refreshNotice.value).toBe('A sync of the corporation assets is already running')
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('reloads the assets when the server answers with anything else', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'done' })
    const { refresh, sources } = mountRefresh()

    await refresh.refreshAssets()

    expect(sources.fetchAssets).toHaveBeenCalledTimes(1)
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('polls the assets until some arrive when Mercure is not connected', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'pending' })
    const { refresh, sources } = mountRefresh({ hasNoAssets: true })

    await refresh.refreshAssets()
    await vi.advanceTimersByTimeAsync(POLL_FIRST_DELAY_MS)
    expect(sources.fetchAssets).toHaveBeenCalledTimes(1)
    expect(refresh.isRefreshing.value).toBe(true)

    sources.hasNoAssets.value = false
    await vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS)

    expect(sources.fetchAssets).toHaveBeenCalledTimes(2)
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('gives up polling after the maximum number of attempts', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'pending' })
    const { refresh, sources } = mountRefresh({ hasNoAssets: true })

    await refresh.refreshAssets()
    await vi.advanceTimersByTimeAsync(POLL_FIRST_DELAY_MS + POLL_INTERVAL_MS * POLL_MAX_ATTEMPTS)

    expect(sources.fetchAssets).toHaveBeenCalledTimes(POLL_MAX_ATTEMPTS)
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('shows the message of a failed request', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Network down'))
    const { refresh, sources } = mountRefresh()

    await refresh.refreshAssets()

    expect(sources.error.value).toBe('Network down')
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('exposes the progress of the sync type of the current view', async () => {
    const { refresh, syncStore } = mountRefresh({ viewMode: 'corporation' })

    syncStore.syncStatus['character-assets'] = progressEvent('character-assets', 'in_progress')
    syncStore.syncStatus['corporation-assets'] = progressEvent('corporation-assets', 'in_progress', 'Reading')
    await flushPromises()

    expect(refresh.currentSyncProgress.value?.message).toBe('Reading')
    expect(refresh.isRefreshing.value).toBe(true)
  })

  it('reloads the assets and the changes when the sync completes', async () => {
    const { refresh, sources, syncStore } = mountRefresh()
    syncStore.syncStatus['character-assets'] = progressEvent('character-assets', 'started')
    await flushPromises()

    syncStore.syncStatus = { 'character-assets': progressEvent('character-assets', 'completed') }
    await flushPromises()

    expect(sources.fetchAssets).toHaveBeenCalledTimes(1)
    expect(sources.loadAssetChanges).toHaveBeenCalledTimes(1)
    expect(refresh.isRefreshing.value).toBe(false)
    expect(syncStore.getSyncProgress('character-assets')).toBeNull()
  })

  it('shows the error message of a failed sync', async () => {
    const { refresh, sources, syncStore } = mountRefresh()

    syncStore.syncStatus = { 'character-assets': progressEvent('character-assets', 'error', 'Token expired') }
    await flushPromises()

    expect(sources.error.value).toBe('Token expired')
    expect(refresh.isRefreshing.value).toBe(false)
  })

  it('stops waiting for a sync event after the delay and says the sync did not answer', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ status: 'pending' })
    const { refresh, sources } = mountRefresh({ connected: true })

    await refresh.refreshAssets()
    await vi.advanceTimersByTimeAsync(SYNC_EVENT_TIMEOUT_MS)

    expect(refresh.isRefreshing.value).toBe(false)
    expect(sources.fetchAssets).toHaveBeenCalledTimes(1)
    expect(sources.error.value).toBe('The sync did not answer.')
  })
})
