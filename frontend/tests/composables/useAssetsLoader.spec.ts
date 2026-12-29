import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useAssetsLoader } from '@/composables/useAssetsLoader'
import { ASSET_SEARCH_MIN_LENGTH } from '@/constants/assetsConstants'
import type { AssetViewMode } from '@/utils/assetFilterQuery'
import type { AssetSummary } from '@/types'
import { deferred } from '../deferred'
import { locationRow } from './assetFixtures'
import { mountComposable } from './mountComposable'

const NEXT_REFRESH = '2026-11-13T13:00:00+00:00'
const SUMMARY: AssetSummary = {
  itemCount: 10, typeCount: 1, systemCount: 1, locationCount: 1, lastSyncedAt: null, nextRefreshAt: NEXT_REFRESH, locations: [locationRow()],
}

interface LoaderOptions {
  viewMode?: AssetViewMode
  characterId?: string | null
  searchQuery?: string
  solarSystem?: string
  location?: string
  division?: string
  keptSummary?: boolean
}

function mountLoader(options: LoaderOptions = {}) {
  const sources = {
    viewMode: ref<AssetViewMode>(options.viewMode ?? 'character'),
    selectedCharacterId: ref(options.characterId === undefined ? 'char-1' : options.characterId),
    searchQuery: ref(options.searchQuery ?? ''),
    selectedSolarSystem: ref(options.solarSystem ?? ''),
    selectedLocation: ref(options.location ?? ''),
    selectedDivision: ref(options.division ?? ''),
    solarSystems: ref(['Jita']),
    locations: ref([{ name: 'Jita IV' }]),
    divisions: ref([{ name: 'Hangar 1' }]),
    fullSummary: ref<AssetSummary | null>(SUMMARY),
    nextRefreshAt: ref<string | null>(null),
    error: ref('stale'),
    showKeptSummary: vi.fn().mockReturnValue(options.keptSummary ?? false),
    loadSummary: vi.fn().mockResolvedValue(undefined),
    reloadLoaded: vi.fn().mockResolvedValue(undefined),
    fetchPinned: vi.fn().mockResolvedValue(undefined),
    applyDefaultOpenState: vi.fn(),
    loadExpandedLocations: vi.fn().mockResolvedValue(undefined),
    searchOnServer: vi.fn().mockResolvedValue(undefined),
    reportLoadFailure: vi.fn(),
  }
  return { loader: mountComposable(() => useAssetsLoader(sources)).result, sources }
}

describe('useAssetsLoader', () => {
  it('does nothing in the character view without a selected character', async () => {
    const { loader, sources } = mountLoader({ characterId: null })

    await loader.fetchAssets()

    expect(sources.loadSummary).not.toHaveBeenCalled()
  })

  it('loads the summary, opens the default state and the expanded locations, and clears the error', async () => {
    const { loader, sources } = mountLoader()

    await loader.fetchAssets()

    expect(sources.loadSummary).toHaveBeenCalledWith('')
    expect(sources.applyDefaultOpenState).toHaveBeenCalledWith(new Set())
    expect(sources.loadExpandedLocations).toHaveBeenCalledTimes(1)
    expect(sources.error.value).toBe('')
    expect(sources.fetchPinned).not.toHaveBeenCalled()
    expect(sources.nextRefreshAt.value).toBeNull()
  })

  it('loads the pinned containers and keeps the next refresh time in the corporation view', async () => {
    const { loader, sources } = mountLoader({ viewMode: 'corporation' })

    await loader.fetchAssets()

    expect(sources.fetchPinned).toHaveBeenCalledTimes(1)
    expect(sources.nextRefreshAt.value).toBe(NEXT_REFRESH)
  })

  it('shows the loading state on the first load and the reloading state on the next ones', async () => {
    const { loader, sources } = mountLoader()
    const pending = deferred<void>()
    sources.loadSummary.mockReturnValueOnce(pending.promise)

    const first = loader.fetchAssets()
    expect([loader.isLoading.value, loader.isReloading.value]).toEqual([true, false])
    pending.resolve()
    await first

    const second = loader.fetchAssets()
    expect([loader.isLoading.value, loader.isReloading.value]).toEqual([false, true])
    await second
    expect(sources.reloadLoaded).toHaveBeenCalledTimes(1)
    expect([loader.isLoading.value, loader.isReloading.value]).toEqual([false, false])
  })

  it('reloads without a spinner while a kept summary is shown', async () => {
    const { loader, sources } = mountLoader({ keptSummary: true })
    const pending = deferred<void>()
    sources.loadSummary.mockReturnValueOnce(pending.promise)

    const loading = loader.fetchAssets()

    expect([loader.isLoading.value, loader.isReloading.value]).toEqual([false, true])
    pending.resolve()
    await loading
    expect(sources.applyDefaultOpenState).toHaveBeenCalledWith(new Set(['Jita IV']))
  })

  it('drops the filters that the loaded summary does not know', async () => {
    const { loader, sources } = mountLoader({ solarSystem: 'Amarr', location: 'Amarr VIII', division: 'Hangar 9' })

    await loader.fetchAssets()

    expect([sources.selectedSolarSystem.value, sources.selectedLocation.value, sources.selectedDivision.value]).toEqual(['', '', ''])
  })

  it('keeps the filters that the loaded summary knows', async () => {
    const { loader, sources } = mountLoader({ solarSystem: 'Jita', location: 'Jita IV', division: 'Hangar 1' })

    await loader.fetchAssets()

    expect([sources.selectedSolarSystem.value, sources.selectedLocation.value, sources.selectedDivision.value]).toEqual(['Jita', 'Jita IV', 'Hangar 1'])
  })

  it('searches on the server only when the query is long enough', async () => {
    const short = mountLoader({ searchQuery: 'x'.repeat(ASSET_SEARCH_MIN_LENGTH - 1) })
    await short.loader.fetchAssets()
    const long = mountLoader({ searchQuery: 'x'.repeat(ASSET_SEARCH_MIN_LENGTH) })
    await long.loader.fetchAssets()

    expect(short.sources.searchOnServer).not.toHaveBeenCalled()
    expect(long.sources.searchOnServer).toHaveBeenCalledWith('x'.repeat(ASSET_SEARCH_MIN_LENGTH))
  })

  it('reports a failed load and stops loading', async () => {
    const { loader, sources } = mountLoader()
    const failure = new Error('boom')
    sources.loadSummary.mockRejectedValueOnce(failure)

    await loader.fetchAssets()

    expect(sources.reportLoadFailure).toHaveBeenCalledWith(failure)
    expect(loader.isLoading.value).toBe(false)
  })

  it('ignores the answer of a load that a reset made obsolete', async () => {
    const { loader, sources } = mountLoader()
    const pending = deferred<void>()
    sources.loadSummary.mockReturnValueOnce(pending.promise)

    const stale = loader.fetchAssets()
    loader.resetLoading()
    pending.resolve()
    await stale

    expect(sources.loadExpandedLocations).not.toHaveBeenCalled()
    expect(sources.nextRefreshAt.value).toBeNull()
  })

  it('loads the summary of a new division once the owner is loaded', async () => {
    const { loader, sources } = mountLoader()
    await loader.fetchAssets()
    sources.loadSummary.mockClear()

    sources.selectedDivision.value = 'Hangar 1'
    await flushPromises()

    expect(sources.loadSummary).toHaveBeenCalledWith('Hangar 1')
  })

  it('does not load a division before the owner is loaded', async () => {
    const { sources } = mountLoader()

    sources.selectedDivision.value = 'Hangar 1'
    await flushPromises()

    expect(sources.loadSummary).not.toHaveBeenCalled()
  })
})
